<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Support\PersonalDataLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class VehicleExpenseController extends Controller
{
    private function adminOnly(Request $request): void
    {
        if ($request->user()->role !== 'company_admin') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Araç giderlerini yalnız firma yöneticisi görebilir.'], 403));
        }
    }

    public function index(Request $request)
    {
        $this->adminOnly($request);
        $filters = $request->validate([
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'vehicle_id' => 'nullable|integer|exists:vehicles,id',
        ]);
        $timezone = tenant('timezone') ?: 'Europe/Istanbul';
        $query = DB::table('vehicle_expenses')
            ->join('vehicles', 'vehicles.id', '=', 'vehicle_expenses.vehicle_id')
            ->leftJoin('users', 'users.id', '=', 'vehicle_expenses.created_by')
            ->orderByDesc('vehicle_expenses.occurred_at');
        if (!empty($filters['date_from'])) {
            $from = Carbon::createFromFormat('!Y-m-d', $filters['date_from'], $timezone)->startOfDay()->utc();
            $query->where('vehicle_expenses.occurred_at', '>=', $from);
        }
        if (!empty($filters['date_to'])) {
            $to = Carbon::createFromFormat('!Y-m-d', $filters['date_to'], $timezone)->endOfDay()->utc();
            $query->where('vehicle_expenses.occurred_at', '<=', $to);
        }
        if (!empty($filters['vehicle_id'])) $query->where('vehicle_id', $filters['vehicle_id']);

        $page = $query->paginate(min(max((int) $request->query('per_page', 100), 1), 200), [
            'vehicle_expenses.id', 'vehicle_expenses.vehicle_id', 'vehicles.plate', 'vehicle_expenses.type',
            'vehicle_expenses.category', 'vehicle_expenses.description', 'vehicle_expenses.amount',
            'vehicle_expenses.liters', 'vehicle_expenses.odometer_km', 'vehicle_expenses.distance_since_previous_km',
            'vehicle_expenses.consumption_l_per_100km', 'vehicle_expenses.occurred_at', 'vehicle_expenses.receipt_name',
            'users.name as created_by_name',
        ]);
        $entries = collect($page->items())->map(function ($entry) {
            $entry->occurred_at = Carbon::parse($entry->occurred_at, 'UTC')->toIso8601String();
            return $entry;
        });
        PersonalDataLog::record($request, 'vehicle_expense_list', (int) $page->total(), 'scope:vehicle_expenses');\n        PersonalDataLog::record($request, 'vehicle_expense_list', (int) $page->total(), 'scope:vehicle_expenses');
        return response()->json(['data' => $entries, 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function store(Request $request)
    {
        $this->adminOnly($request);
        $data = $request->validate([
            'vehicle_id' => 'required|integer|exists:vehicles,id',
            'type' => 'required|in:fuel,maintenance,insurance,toll,wash,repair,other',
            'category' => 'required|string|max:60',
            'description' => 'nullable|string|max:255',
            'amount' => 'required|numeric|min:0.01|max:99999999.99',
            'liters' => 'required_if:type,fuel|nullable|numeric|gt:0|max:500',
            'odometer_km' => 'required_if:type,fuel|nullable|numeric|min:0|max:99999999.9',
            'occurred_at' => 'required|date',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192',
        ]);
        $vehicle = Vehicle::findOrFail($data['vehicle_id']);
        $path = null;
        $receiptName = null;
        if ($request->hasFile('receipt')) {
            $tenantId = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) (tenant('id') ?? 'tenant'));
            $path = $request->file('receipt')->store("tenant/{$tenantId}/vehicle-expenses", 'local');
            abort_unless($path, 500, 'Fiş dosyası güvenli depolamaya kaydedilemedi.');
            $receiptName = preg_replace('/[^A-Za-z0-9._ -]/u', '_', basename($request->file('receipt')->getClientOriginalName()));
        }

        try {
            $entryId = DB::transaction(function () use ($data, $request, $path, $receiptName, $vehicle) {
                $entryId = DB::table('vehicle_expenses')->insertGetId([
                    'vehicle_id' => $vehicle->id,
                    'created_by' => $request->user()->id,
                    'type' => $data['type'],
                    'category' => $data['category'],
                    'description' => $data['description'] ?? null,
                    'amount' => $data['amount'],
                    'liters' => $data['type'] === 'fuel' ? $data['liters'] : null,
                    'odometer_km' => $data['type'] === 'fuel' ? $data['odometer_km'] : null,
                    'occurred_at' => Carbon::parse($data['occurred_at'])->utc(),
                    'receipt_path' => $path,
                    'receipt_name' => $receiptName,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($data['type'] === 'fuel') $this->recalculateFuelMetrics((int) $vehicle->id);
                return $entryId;
            });
        } catch (\Throwable $exception) {
            if ($path) Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json(['data' => ['id' => $entryId]], 201);
    }

    public function update(Request $request, int $id)
    {
        $this->adminOnly($request);
        $entry = DB::table('vehicle_expenses')->where('id', $id)->first();
        abort_unless($entry, 404);
        $data = $request->validate([
            'vehicle_id' => 'required|integer|exists:vehicles,id',
            'type' => 'required|in:fuel,maintenance,insurance,toll,wash,repair,other',
            'category' => 'required|string|max:60', 'description' => 'nullable|string|max:255',
            'amount' => 'required|numeric|min:0.01|max:99999999.99',
            'liters' => 'required_if:type,fuel|nullable|numeric|gt:0|max:500',
            'odometer_km' => 'required_if:type,fuel|nullable|numeric|min:0|max:99999999.9',
            'occurred_at' => 'required|date', 'receipt' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192',
        ]);
        $newPath = null;
        $newName = null;
        if ($request->hasFile('receipt')) {
            $tenantId = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) (tenant('id') ?? 'tenant'));
            $newPath = $request->file('receipt')->store("tenant/{$tenantId}/vehicle-expenses", 'local');
            abort_unless($newPath, 500, 'Fiş dosyası güvenli depolamaya kaydedilemedi.');
            $newName = preg_replace('/[^A-Za-z0-9._ -]/u', '_', basename($request->file('receipt')->getClientOriginalName()));
        }
        $oldPath = $entry->receipt_path;
        $oldVehicleId = (int) $entry->vehicle_id;
        try {
            DB::transaction(function () use ($entry, $data, $request, $newPath, $newName, $oldVehicleId) {
                DB::table('vehicle_expenses')->where('id', $entry->id)->update([
                    'vehicle_id' => $data['vehicle_id'], 'type' => $data['type'], 'category' => $data['category'],
                    'description' => $data['description'] ?? null, 'amount' => $data['amount'],
                    'liters' => $data['type'] === 'fuel' ? $data['liters'] : null,
                    'odometer_km' => $data['type'] === 'fuel' ? $data['odometer_km'] : null,
                    'occurred_at' => Carbon::parse($data['occurred_at'])->utc(),
                    'receipt_path' => $newPath ?: $entry->receipt_path,
                    'receipt_name' => $newPath ? $newName : $entry->receipt_name,
                    'updated_at' => now(),
                ]);
                if ($entry->type === 'fuel' || $data['type'] === 'fuel') {
                    $this->recalculateFuelMetrics($oldVehicleId);
                    if ((int) $data['vehicle_id'] !== $oldVehicleId) $this->recalculateFuelMetrics((int) $data['vehicle_id']);
                }
            });
        } catch (\Throwable $exception) {
            if ($newPath) Storage::disk('local')->delete($newPath);
            throw $exception;
        }
        if ($newPath && $oldPath) Storage::disk('local')->delete($oldPath);
        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->adminOnly($request);
        $entry = DB::table('vehicle_expenses')->where('id', $id)->first();
        abort_unless($entry, 404);
        DB::transaction(function () use ($entry) {
            DB::table('vehicle_expenses')->where('id', $entry->id)->delete();
            if ($entry->type === 'fuel') $this->recalculateFuelMetrics((int) $entry->vehicle_id);
        });
        if ($entry->receipt_path) Storage::disk('local')->delete($entry->receipt_path);
        return response()->json(['ok' => true]);
    }

    public function receipt(Request $request, int $id)
    {
        $this->adminOnly($request);
        $entry = DB::table('vehicle_expenses')->where('id', $id)->first(['receipt_path', 'receipt_name']);
        abort_unless($entry && $entry->receipt_path && Storage::disk('local')->exists($entry->receipt_path), 404);
        PersonalDataLog::record($request, 'vehicle_expense_receipt_download', 1, 'expense_id:'.$id);\n        PersonalDataLog::record($request, 'vehicle_expense_receipt_download', 1, 'expense_id:'.$id);
        return Storage::disk('local')->download($entry->receipt_path, $entry->receipt_name ?: 'fis', [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
        ]);
    }

    private function recalculateFuelMetrics(int $vehicleId): void
    {
        $records = DB::table('vehicle_expenses')->where('vehicle_id', $vehicleId)->where('type', 'fuel')
            ->orderBy('odometer_km')->orderBy('id')->get();
        $previousOdometer = null;
        $totalLiters = 0.0;
        $totalDistance = 0.0;
        $totalIntervalCost = 0.0;
        foreach ($records as $record) {
            $distance = $previousOdometer === null ? null : round((float) $record->odometer_km - $previousOdometer, 1);
            $validDistance = $distance !== null && $distance >= 1;
            $consumption = $validDistance ? round(((float) $record->liters / $distance) * 100, 2) : null;
            DB::table('vehicle_expenses')->where('id', $record->id)->update([
                'distance_since_previous_km' => $validDistance ? $distance : null,
                'consumption_l_per_100km' => $consumption,
            ]);
            if ($validDistance) {
                $totalLiters += (float) $record->liters;
                $totalDistance += $distance;
                $totalIntervalCost += (float) $record->amount;
            }
            $previousOdometer = max((float) $record->odometer_km, $previousOdometer ?? 0);
        }
        Vehicle::whereKey($vehicleId)->update([
            'current_odometer_km' => $previousOdometer,
            'average_fuel_consumption' => $totalDistance > 0 ? round($totalLiters / $totalDistance * 100, 2) : null,
            'average_fuel_cost_per_km' => $totalDistance > 0 ? round($totalIntervalCost / $totalDistance, 2) : null,
        ]);
    }
}
