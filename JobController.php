<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\Job;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JobController extends Controller
{
    private const STATUSES = [
        'created', 'assigned', 'accepted', 'rejected', 'on_the_way', 'arrived',
        'picked_up', 'completed', 'cancelled', 'no_show',
    ];

    private function fail(string $code, string $message, int $status): never
    {
        abort(response()->json(['code' => $code, 'message' => $message], $status));
    }

    private function staffOnly(Request $request): void
    {
        if (!$request->user()->isStaff()) {
            $this->fail('forbidden', 'Bu işlem için yetkiniz yok.', 403);
        }
    }

    /** Ensure the selected vehicle belongs to the driver and can carry the party. */
    private function assignmentVehicle(?int $driverId, ?int $vehicleId, int $passengers): ?int
    {
        if (!$driverId) {
            if ($vehicleId) {
                throw ValidationException::withMessages(['vehicle_id' => 'Şoför seçilmeden araç atanamaz.']);
            }
            return null;
        }

        $driver = Driver::with('user')->find($driverId);
        if (!$driver || !$driver->user || !$driver->user->is_active) {
            throw ValidationException::withMessages(['driver_id' => 'Aktif bir şoför seçin.']);
        }

        $vehicleId ??= $driver->current_vehicle_id;
        if (!$vehicleId) {
            return null;
        }
        if ((int) $driver->current_vehicle_id !== $vehicleId) {
            throw ValidationException::withMessages(['vehicle_id' => 'Araç seçilen şoföre atanmış değil.']);
        }

        $vehicle = Vehicle::find($vehicleId);
        if (!$vehicle || !$vehicle->is_active) {
            throw ValidationException::withMessages(['vehicle_id' => 'Aktif bir araç seçin.']);
        }
        if ((int) $vehicle->capacity < $passengers) {
            throw ValidationException::withMessages(['vehicle_id' => 'Araç kapasitesi yolcu sayısı için yetersiz.']);
        }

        return (int) $vehicle->id;
    }

    // GET /jobs?date=2026-10-01&status=assigned,accepted&driver_id=3&page=1
    public function index(Request $request)
    {
        $filters = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'status' => 'nullable|string|max:100',
            'driver_id' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:200',
            'page' => 'nullable|integer|min:1',
        ]);

        $user = $request->user();
        $query = Job::with(['driver.user:id,name', 'events'])->orderBy('pickup_at');
        if ($user->role === 'driver') {
            $query->where('driver_id', $user->driver?->id ?? 0);
        } elseif ($user->isStaff()) {
            if (!empty($filters['driver_id'])) {
                $query->where('driver_id', $filters['driver_id']);
            }
        } else {
            $this->fail('forbidden', 'Bu işlem için yetkiniz yok.', 403);
        }

        if (!empty($filters['status'])) {
            $statuses = array_values(array_filter(array_map('trim', explode(',', $filters['status']))));
            if (!$statuses || array_diff($statuses, self::STATUSES)) {
                $this->fail('invalid_status', 'Durum filtresi geçersiz.', 422);
            }
            $query->whereIn('status', $statuses);
        }

        $timezone = tenant('timezone') ?: 'Europe/Istanbul';
        $date = $filters['date'] ?? now($timezone)->toDateString();
        $day = Carbon::createFromFormat('!Y-m-d', $date, $timezone);
        $query->whereBetween('pickup_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()]);

        $page = $query->paginate($filters['per_page'] ?? 100);
        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    // POST /jobs  (ISO 8601 timestamps; stored in UTC)
    public function store(Request $request)
    {
        $this->staffOnly($request);
        $data = $request->validate([
            'pickup_address' => 'required|string|max:255',
            'pickup_lat' => 'required|numeric|between:-90,90',
            'pickup_lng' => 'required|numeric|between:-180,180',
            'dropoff_address' => 'required|string|max:255',
            'dropoff_lat' => 'required|numeric|between:-90,90',
            'dropoff_lng' => 'required|numeric|between:-180,180',
            'pickup_at' => 'required|date',
            'deadline_at' => 'required|date|after:pickup_at',
            'customer_name' => 'required|string|max:120',
            'customer_phone' => 'nullable|string|max:40',
            'pax_count' => 'nullable|integer|min:1|max:60',
            'luggage_count' => 'nullable|integer|min:0|max:60',
            'flight_no' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:1000',
            'driver_id' => 'nullable|integer|exists:drivers,id',
            'vehicle_id' => 'nullable|integer|exists:vehicles,id',
        ]);

        $data['pickup_at'] = Carbon::parse($data['pickup_at'])->utc();
        $data['deadline_at'] = Carbon::parse($data['deadline_at'])->utc();
        $data['vehicle_id'] = $this->assignmentVehicle(
            isset($data['driver_id']) ? (int) $data['driver_id'] : null,
            isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null,
            (int) ($data['pax_count'] ?? 1),
        );

        $job = DB::transaction(function () use ($data, $request) {
            $job = Job::create($data + [
                'created_by' => $request->user()->id,
                'code' => 'T-' . Str::upper(Str::random(8)),
                'status' => 'created',
            ]);
            $job->events()->create(['status' => 'created', 'actor_id' => $request->user()->id]);
            if (!empty($data['driver_id'])) {
                $job->moveTo('assigned', $request->user());
            }
            return $job->fresh(['driver.user', 'events']);
        });

        return response()->json(['data' => $job], 201);
    }

    // POST /jobs/{id}/assign  {driver_id?, vehicle_id?}; null driver unassigns.
    public function assign(Request $request, int $id)
    {
        $this->staffOnly($request);
        $data = $request->validate([
            'driver_id' => 'nullable|integer|exists:drivers,id',
            'vehicle_id' => 'nullable|integer|exists:vehicles,id',
        ]);

        $job = DB::transaction(function () use ($request, $id, $data) {
            $job = Job::query()->lockForUpdate()->findOrFail($id);
            if (!in_array($job->status, ['created', 'assigned', 'rejected', 'accepted'], true)) {
                $this->fail('job_conflict', 'Bu iş artık yeniden atanamaz.', 409);
            }

            $driverId = isset($data['driver_id']) ? (int) $data['driver_id'] : null;
            $vehicleId = $this->assignmentVehicle(
                $driverId,
                isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null,
                (int) $job->pax_count,
            );
            $job->update(['driver_id' => $driverId, 'vehicle_id' => $vehicleId]);
            $job->moveTo($driverId ? 'assigned' : 'created', $request->user());
            return $job->fresh(['driver.user', 'events']);
        });

        return response()->json(['data' => $job]);
    }

    // POST /jobs/{id}/status  {status, lat?, lng?}
    public function status(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|string|in:' . implode(',', self::STATUSES),
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ]);

        $job = DB::transaction(function () use ($request, $id, $data) {
            $job = Job::query()->lockForUpdate()->findOrFail($id);
            $user = $request->user();

            if ($user->role === 'driver') {
                $driverId = (int) ($user->driver?->id ?? 0);
                if (!$driverId || (int) $job->driver_id !== $driverId) {
                    $this->fail('forbidden', 'Bu iş size atanmadı.', 403);
                }
                if (!$job->canDriverMoveTo($data['status'])) {
                    $this->fail('invalid_transition', 'Bu durum geçişi yapılamaz.', 422);
                }
                if ($data['status'] === 'rejected') {
                    $job->update(['driver_id' => null, 'vehicle_id' => null]);
                }
            } else {
                if (!$user->isStaff()) {
                    $this->fail('forbidden', 'Bu işlem için yetkiniz yok.', 403);
                }
                if ($data['status'] !== 'cancelled') {
                    $this->fail('invalid_transition', 'Operasyon yalnızca işi iptal edebilir.', 422);
                }
                if (in_array($job->status, ['completed', 'cancelled', 'no_show'], true)) {
                    $this->fail('job_conflict', 'Tamamlanmış veya kapatılmış iş değiştirilemez.', 409);
                }
            }

            $job->moveTo($data['status'], $user, $data['lat'] ?? null, $data['lng'] ?? null);
            return $job->fresh(['driver.user', 'events']);
        });

        return response()->json(['data' => $job]);
    }
}
