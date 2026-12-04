<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Job;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceController extends Controller
{
    private function adminOnly(Request $request): void
    {
        if ($request->user()->role !== 'company_admin') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Finans kayıtlarını yalnız firma yöneticisi görebilir.'], 403));
        }
    }

    public function index(Request $request)
    {
        $this->adminOnly($request);
        $input = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $timezone = tenant('timezone') ?: 'Europe/Istanbul';
        $date = $input['date'] ?? now($timezone)->toDateString();
        $day = Carbon::createFromFormat('!Y-m-d', $date, $timezone);
        $jobs = Job::query()
            ->whereBetween('pickup_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->orderBy('pickup_at');
        $allJobs = (clone $jobs)->get(['id', 'code', 'pickup_at', 'pickup_address', 'dropoff_address', 'customer_name', 'status', 'price', 'paid_amount', 'payment_method', 'payment_note', 'route_distance_km', 'fuel_liters', 'fuel_unit_price', 'other_expenses', 'expense_note']);
        $page = $jobs->paginate(min(max((int) $request->query('per_page', 100), 1), 200), ['id', 'code', 'pickup_at', 'pickup_address', 'dropoff_address', 'customer_name', 'status', 'price', 'paid_amount', 'payment_method', 'payment_note', 'route_distance_km', 'fuel_liters', 'fuel_unit_price', 'other_expenses', 'expense_note']);
        $jobs = collect($page->items());
        $jobs->each(fn (Job $job) => $job->makeVisible(['price', 'paid_amount', 'payment_method', 'payment_note', 'route_distance_km', 'fuel_liters', 'fuel_unit_price', 'other_expenses', 'expense_note']));
        $vehicleExpenses = DB::table('vehicle_expenses')
            ->whereBetween('occurred_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->get(['type', 'category', 'amount']);

        return response()->json(['data' => [
            'date' => $date,
            'jobs' => $jobs,
            'jobs_meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'revenue' => (float) $allJobs->sum(fn (Job $job) => (float) ($job->price ?? 0)),
            'received' => (float) $allJobs->sum(fn (Job $job) => (float) ($job->paid_amount ?? 0)),
            'outstanding' => (float) $allJobs->sum(fn (Job $job) => max(0, (float) ($job->price ?? 0) - (float) ($job->paid_amount ?? 0))),
            'fuel_cost' => (float) $allJobs->sum(fn (Job $job) => (float) ($job->fuel_liters ?? 0) * (float) ($job->fuel_unit_price ?? 0)),
            'other_expenses' => (float) $allJobs->sum(fn (Job $job) => (float) ($job->other_expenses ?? 0)),
            'vehicle_expenses_total' => (float) $vehicleExpenses->sum(fn ($expense) => (float) $expense->amount),
            'vehicle_fuel_expenses' => (float) $vehicleExpenses->where('type', 'fuel')->sum(fn ($expense) => (float) $expense->amount),
            'distance_km' => (float) $allJobs->sum(fn (Job $job) => (float) ($job->route_distance_km ?? 0)),
            'fuel_liters' => (float) $allJobs->sum(fn (Job $job) => (float) ($job->fuel_liters ?? 0)),
        ]]);
    }

    public function update(Request $request, int $id)
    {
        $this->adminOnly($request);
        $data = $request->validate([
            'price' => 'sometimes|nullable|numeric|min:0|max:99999999.99',
            'route_distance_km' => 'sometimes|nullable|numeric|min:0|max:999999.99',
            'fuel_liters' => 'sometimes|nullable|numeric|min:0|max:999999.99',
            'fuel_unit_price' => 'sometimes|nullable|numeric|min:0|max:999999.99',
            'other_expenses' => 'sometimes|required|numeric|min:0|max:99999999.99',
            'expense_note' => 'sometimes|nullable|string|max:500',
            'paid_amount' => 'sometimes|required|numeric|min:0|max:99999999.99',
            'payment_method' => 'sometimes|nullable|in:cash,card,bank,online,other',
            'payment_note' => 'sometimes|nullable|string|max:500',
        ]);
        $job = DB::transaction(function () use ($request, $id, $data) {
            $job = Job::query()->lockForUpdate()->findOrFail($id);
            if (array_key_exists('paid_amount', $data) && (float)$data['paid_amount'] !== (float)$job->paid_amount && DB::table('crm_ledger')->where('job_id',$id)->whereNull('reversed_at')->exists()) throw ValidationException::withMessages(['paid_amount'=>'Bu transferin tahsilatını kasa hareketleri ekranından yönetin.']);
            if ($job->sale_currency !== 'TRY' && ((isset($data['price']) && (float)$data['price']!==(float)$job->price) || (isset($data['paid_amount']) && (float)$data['paid_amount']!==(float)$job->paid_amount))) throw ValidationException::withMessages(['price'=>'Dövizli işin fiyat ve tahsilatını cari ekranından düzenleyin.']);
            if ($job->sale_currency === 'TRY' && array_key_exists('price',$data)) $data['sale_amount']=$data['price'];
            $effectivePrice = array_key_exists('price', $data) ? $data['price'] : $job->price;
            $effectivePaid = array_key_exists('paid_amount', $data) ? $data['paid_amount'] : $job->paid_amount;
            if ($effectivePrice === null && (float) $effectivePaid > 0) {
                throw ValidationException::withMessages(['paid_amount' => 'Tahsilat girmeden önce transfer gelirini kaydedin.']);
            }
            if ($effectivePrice !== null && (float) $effectivePaid > (float) $effectivePrice) {
                throw ValidationException::withMessages(['paid_amount' => 'Tahsil edilen tutar transfer gelirini aşamaz.']);
            }
            $changes = [];
            foreach ($data as $field => $newValue) {
                $oldValue = $job->getAttribute($field);
                $oldComparable = is_numeric($oldValue) ? (float) $oldValue : $oldValue;
                $newComparable = is_numeric($newValue) ? (float) $newValue : $newValue;
                if ($oldComparable !== $newComparable) {
                    $changes[$field] = ['from' => $oldValue, 'to' => $newValue];
                }
            }
            if ($changes) {
                $job->update($data);
                DB::table('job_finance_events')->insert([
                    'job_id' => $job->id,
                    'actor_id' => $request->user()->id,
                    'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            return $job->fresh();
        });

        return response()->json(['data' => $job->only([
            'id', 'price', 'paid_amount', 'payment_method', 'payment_note', 'route_distance_km', 'fuel_liters', 'fuel_unit_price', 'other_expenses', 'expense_note',
        ])]);
    }

    public function history(Request $request, int $id)
    {
        $this->adminOnly($request);
        Job::findOrFail($id);
        $events = DB::table('job_finance_events')
            ->leftJoin('users', 'users.id', '=', 'job_finance_events.actor_id')
            ->where('job_id', $id)
            ->orderByDesc('job_finance_events.created_at')
            ->limit(30)
            ->get(['job_finance_events.id', 'job_finance_events.changes', 'job_finance_events.created_at', 'users.name as actor_name']);
        $events->each(fn ($event) => $event->created_at = Carbon::parse($event->created_at, 'UTC')->toIso8601String());
        return response()->json(['data' => $events]);
    }

    public function routeEstimate(Request $request, int $id)
    {
        $this->adminOnly($request);
        $job = Job::findOrFail($id);
        $key = config('services.google_routes.key');
        if (!$key) {
            abort(response()->json(['code' => 'routes_not_configured', 'message' => 'Google Routes API anahtarı yapılandırılmamış.'], 503));
        }

        $response = Http::acceptJson()
            ->withHeaders([
                'X-Goog-Api-Key' => $key,
                'X-Goog-FieldMask' => 'routes.distanceMeters',
            ])
            ->timeout(8)
            ->post('https://routes.googleapis.com/directions/v2:computeRoutes', [
                'origin' => ['location' => ['latLng' => ['latitude' => $job->pickup_lat, 'longitude' => $job->pickup_lng]]],
                'destination' => ['location' => ['latLng' => ['latitude' => $job->dropoff_lat, 'longitude' => $job->dropoff_lng]]],
                'travelMode' => 'DRIVE',
                'routingPreference' => 'TRAFFIC_UNAWARE',
            ]);

        if (!$response->successful()) {
            report(new \RuntimeException('Google Routes API request failed: '.$response->status()));
            abort(response()->json(['code' => 'route_estimate_failed', 'message' => 'Google Maps rota mesafesi alınamadı. Adresleri ve API ayarını kontrol edin.'], 502));
        }

        $meters = $response->json('routes.0.distanceMeters');
        if (!is_numeric($meters)) {
            throw ValidationException::withMessages(['route' => 'Bu adresler için sürüş rotası bulunamadı.']);
        }

        return response()->json(['data' => ['distance_km' => round(((float) $meters) / 1000, 2)]]);
    }
}
