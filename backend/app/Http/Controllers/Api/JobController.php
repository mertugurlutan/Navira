<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\Job;
use App\Models\Vehicle;
use App\Models\User;
use App\Jobs\SendCustomerStatusNotification;
use App\Services\ExpoPushService;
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

    private function assertNotAnonymized(Job $job): void
    {
        abort_if($job->anonymized_at, 409, 'Saklama süresi nedeniyle anonimleştirilmiş transfer değiştirilemez.');
    }

    private function requireMobileDriverPush(Request $request): void
    {
        $user = $request->user();
        if ($user?->role !== 'driver' || $user->currentAccessToken()?->name !== 'mobile') return;
        if (!DB::table('device_tokens')->where('user_id', $user->id)->exists()) {
            abort(response()->json([
                'code' => 'push_setup_required',
                'message' => 'İşleri görüntüleyip durum güncellemek için bu telefonda bildirimleri kurun.',
            ], 428));
        }
    }

    private function requireDriverNotificationReady(?int $driverId): void
    {
        if (!$driverId) return;
        $driver = Driver::find($driverId);
        if (!$driver || !DB::table('device_tokens')->where('user_id', $driver->user_id)->exists()) {
            throw ValidationException::withMessages([
                'driver_id' => 'Bu şoför telefonda bildirim kurulumunu tamamlamadan iş atanamaz.',
            ]);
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

    /** Reject overlapping work for either assigned resource. Caller must hold a transaction. */
    private function assertNoAssignmentConflict(?int $driverId, ?int $vehicleId, Carbon $pickupAt, Carbon $deadlineAt, ?int $exceptJobId = null, int $passengers = 1): void
    {
        if ($driverId) {
            // Lock order is shared with every driver-deactivation endpoint.
            $driver = Driver::query()->whereKey($driverId)->lockForUpdate()->first();
            $user = $driver ? User::query()->whereKey($driver->user_id)->lockForUpdate()->first() : null;
            if (!$driver || !$user || !$user->is_active) {
                throw ValidationException::withMessages(['driver_id' => 'Aktif bir şoför seçin.']);
            }
            if ($vehicleId && (int) $driver->current_vehicle_id !== $vehicleId) {
                throw ValidationException::withMessages(['vehicle_id' => 'Araç seçilen şoföre atanmış değil.']);
            }
        }
        $vehicle = $vehicleId ? Vehicle::query()->whereKey($vehicleId)->lockForUpdate()->first() : null;
        if ($vehicleId && (!$vehicle || !$vehicle->is_active)) {
            throw ValidationException::withMessages(['vehicle_id' => 'Aktif bir araç seçin.']);
        }
        if ($vehicleId && (int) $vehicle->capacity < $passengers) {
            throw ValidationException::withMessages(['vehicle_id' => 'Araç kapasitesi yolcu sayısı için yetersiz.']);
        }

        $overlap = Job::query()
            ->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])
            ->where('pickup_at', '<', $deadlineAt)
            ->where('deadline_at', '>', $pickupAt)
            ->when($exceptJobId, fn ($query) => $query->whereKeyNot($exceptJobId));

        if ($driverId && (clone $overlap)->where('driver_id', $driverId)->exists()) {
            throw ValidationException::withMessages(['driver_id' => 'Şoförün bu saat aralığında başka bir işi var.']);
        }
        if ($vehicleId && (clone $overlap)->where('vehicle_id', $vehicleId)->exists()) {
            throw ValidationException::withMessages(['vehicle_id' => 'Aracın bu saat aralığında başka bir işi var.']);
        }
    }

    // GET /jobs?date=2026-10-01&status=assigned,accepted&driver_id=3&page=1
    public function index(Request $request)
    {
        $this->requireMobileDriverPush($request);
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
            $query->where('driver_id', $user->driver?->id ?? 0)->where('request_pending', false);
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
        if ($user->isStaff()) {
            $now = now('UTC');
            $page->getCollection()->transform(function (Job $job) use ($now) {
                $needsCheck = in_array($job->status, ['assigned', 'accepted'], true)
                    && $job->pickup_at->lte($now->copy()->addMinutes(15));
                $job->setAttribute('needs_driver_check', $needsCheck);
                $job->setAttribute('departure_overdue', $needsCheck && $job->pickup_at->lt($now));
                return $job;
            });
        }
        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    // POST /jobs  (ISO 8601 timestamps; stored in UTC)
    public function store(Request $request)
    {
        $this->staffOnly($request);
        $rules = [
            'request_pending' => 'sometimes|boolean',
            'operation_group' => 'nullable|string|max:80',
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
            'customer_notice_channel' => 'nullable|in:sms,whatsapp',
            'customer_notice_consent' => 'nullable|boolean',
            'pax_count' => 'nullable|integer|min:1|max:60',
            'luggage_count' => 'nullable|integer|min:0|max:60',
            'flight_no' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:1000',
            'driver_id' => 'nullable|integer|exists:drivers,id',
            'vehicle_id' => 'nullable|integer|exists:vehicles,id',
            'return_trip' => 'nullable|boolean',
            'return_pickup_at' => 'nullable|required_if:return_trip,1|date|after:deadline_at',
            'return_deadline_at' => 'nullable|required_if:return_trip,1|date|after:return_pickup_at',
            'repeat_frequency' => 'nullable|in:none,daily,weekly',
            'repeat_count' => 'nullable|required_if:repeat_frequency,daily,weekly|integer|min:2|max:30',
        ];
        if ($request->user()->role === 'company_admin') {
            $rules['price'] = 'nullable|numeric|min:0|max:99999999.99';
            $rules += CommercialController::rules();
        }
        $data = $request->validate($rules);
        $this->applyCustomerNoticeConsent($data, $request, true);
        $returnTrip = (bool) ($data['return_trip'] ?? false);
        $frequency = $data['repeat_frequency'] ?? 'none';
        $repeatCount = $frequency === 'none' ? 1 : (int) $data['repeat_count'];
        if ($frequency === 'none' && (int) ($data['repeat_count'] ?? 1) > 1) {
            throw ValidationException::withMessages(['repeat_frequency' => 'Tekrarlı transfer için sıklık seçin.']);
        }
        $this->requireDriverNotificationReady(isset($data['driver_id']) ? (int) $data['driver_id'] : null);

        $data['pickup_at'] = Carbon::parse($data['pickup_at'])->utc();
        $data['deadline_at'] = Carbon::parse($data['deadline_at'])->utc();
        $returnPickupAt = $returnTrip ? Carbon::parse($data['return_pickup_at'])->utc() : null;
        $returnDeadlineAt = $returnTrip ? Carbon::parse($data['return_deadline_at'])->utc() : null;
        unset($data['return_trip'], $data['return_pickup_at'], $data['return_deadline_at'], $data['repeat_frequency'], $data['repeat_count']);
        $data['vehicle_id'] = $this->assignmentVehicle(
            isset($data['driver_id']) ? (int) $data['driver_id'] : null,
            isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null,
            (int) ($data['pax_count'] ?? 1),
        );

        $seriesId = ($repeatCount > 1 || $returnTrip) ? (string) Str::uuid() : null;
        $jobs = DB::transaction(function () use ($data, $request, $repeatCount, $frequency, $returnTrip, $returnPickupAt, $returnDeadlineAt, $seriesId) {
            $created = [];
            for ($occurrence = 0; $occurrence < $repeatCount; $occurrence++) {
                $days = $occurrence * ($frequency === 'weekly' ? 7 : 1);
                $outbound = $data;
                $outbound['pickup_at'] = $data['pickup_at']->copy()->addDays($days);
                $outbound['deadline_at'] = $data['deadline_at']->copy()->addDays($days);
                $outbound['series_id'] = $seriesId;
                $outbound['series_occurrence'] = $seriesId ? $occurrence + 1 : null;
                $outbound['series_leg'] = $returnTrip ? 'outbound' : 'single';
                $outbound['series_frequency'] = $frequency;
                $created[] = $this->createJobRecord($outbound, $request);

                if ($returnTrip) {
                    $return = $outbound;
                    $return['pickup_region_id'] = $data['dropoff_region_id'] ?? null;
                    $return['dropoff_region_id'] = $data['pickup_region_id'] ?? null;
                    $return['pickup_address'] = $data['dropoff_address'];
                    $return['pickup_lat'] = $data['dropoff_lat'];
                    $return['pickup_lng'] = $data['dropoff_lng'];
                    $return['dropoff_address'] = $data['pickup_address'];
                    $return['dropoff_lat'] = $data['pickup_lat'];
                    $return['dropoff_lng'] = $data['pickup_lng'];
                    $return['pickup_at'] = $returnPickupAt->copy()->addDays($days);
                    $return['deadline_at'] = $returnDeadlineAt->copy()->addDays($days);
                    $return['series_leg'] = 'return';
                    $created[] = $this->createJobRecord($return, $request);
                }
            }
            return $created;
        });

        foreach ($jobs as $job) {
            if ($job->driver_id) app(ExpoPushService::class)->jobAssigned($job);
            if ($job->status === 'assigned') $this->notifyCustomerStatus($job, 'assigned');
        }

        return response()->json(['data' => $jobs[0], 'created_jobs' => $jobs, 'series_id' => $seriesId], 201);
    }

    private function createJobRecord(array $data, Request $request): Job
    {
        if (!empty($data['request_pending']) && !empty($data['driver_id'])) throw ValidationException::withMessages(['driver_id'=>'Bekleyen talebe şoför atanamaz.']);
        $this->assertNoAssignmentConflict(
            isset($data['driver_id']) ? (int) $data['driver_id'] : null,
            $data['vehicle_id'] ? (int) $data['vehicle_id'] : null,
            $data['pickup_at'],
            $data['deadline_at'],
            passengers: (int) ($data['pax_count'] ?? 1),
        );
        $data = \App\Services\CommercialMoney::normalize($data);
        $job = Job::create($data + [
            'created_by' => $request->user()->id,
            'code' => 'T-'.Str::upper(Str::random(8)),
            'status' => 'created',
        ]);
        $job->events()->create(['status' => 'created', 'actor_id' => $request->user()->id]);
        if (array_key_exists('price', $data) && $data['price'] !== null) {
            DB::table('job_finance_events')->insert([
                'job_id' => $job->id, 'actor_id' => $request->user()->id,
                'changes' => json_encode(['price' => ['from' => null, 'to' => $data['price']]], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if (!empty($data['driver_id'])) $job->moveTo('assigned', $request->user());
        return $job->fresh(['driver.user', 'events']);
    }

    private function applyCustomerNoticeConsent(array &$data, Request $request, bool $creating = false): void
    {
        if (!$creating && !$request->exists('customer_notice_consent') && !$request->exists('customer_notice_channel')) return;
        $consented = filter_var($request->input('customer_notice_consent', false), FILTER_VALIDATE_BOOLEAN);
        $channel = $consented ? ($data['customer_notice_channel'] ?? null) : null;
        if ($consented && !$channel) {
            throw ValidationException::withMessages(['customer_notice_channel' => 'Müşteri bilgilendirmesi için SMS veya WhatsApp seçin.']);
        }
        if ($channel && empty($data['customer_phone'])) {
            throw ValidationException::withMessages(['customer_phone' => 'Müşteri bildirimi için telefon numarası gerekli.']);
        }
        $data['customer_notice_channel'] = $channel;
        $data['customer_notice_consent_at'] = $consented ? now() : null;
        unset($data['customer_notice_consent']);
    }

    private function notifyCustomerStatus(Job $job, string $status): void
    {
        if (tenant('id') && $job->customer_notice_consent_at && $job->customer_notice_channel && $job->customer_phone) {
            SendCustomerStatusNotification::dispatch((string) tenant('id'), (int) $job->id, $status);
        }
    }

    // PUT /jobs/{id}; only operations may edit before a driver starts the transfer.
    public function update(Request $request, int $id)
    {
        $this->staffOnly($request);
        $rules = [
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
            'customer_notice_channel' => 'nullable|in:sms,whatsapp',
            'customer_notice_consent' => 'nullable|boolean',
            'pax_count' => 'required|integer|min:1|max:60',
            'luggage_count' => 'required|integer|min:0|max:60',
            'flight_no' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:1000',
        ];
        $data = $request->validate($rules);
        $this->applyCustomerNoticeConsent($data, $request);

        $data['pickup_at'] = Carbon::parse($data['pickup_at'])->utc();
        $data['deadline_at'] = Carbon::parse($data['deadline_at'])->utc();

        $job = DB::transaction(function () use ($request, $id, $data) {
            $job = Job::query()->lockForUpdate()->findOrFail($id);
            $this->assertNotAnonymized($job);
            if (!in_array($job->status, ['created', 'assigned', 'rejected'], true)) {
                $this->fail('job_conflict', 'Şoför işi kabul ettikten sonra transfer bilgileri düzenlenemez.', 409);
            }

            // Keep the current driver and vehicle; recheck that the updated passenger count still fits.
            $data['vehicle_id'] = $this->assignmentVehicle(
                $job->driver_id ? (int) $job->driver_id : null,
                $job->vehicle_id ? (int) $job->vehicle_id : null,
                (int) $data['pax_count'],
            );
            $this->assertNoAssignmentConflict(
                $job->driver_id ? (int) $job->driver_id : null,
                $data['vehicle_id'] ? (int) $data['vehicle_id'] : null,
                $data['pickup_at'],
                $data['deadline_at'],
                $job->id,
                (int) $data['pax_count'],
            );
            $changes = $this->changedFields($job, $data);
            $job->update($data);
            if ($changes) $this->recordEdit($job, $request->user(), $changes);

            return $job->fresh(['driver.user', 'events']);
        });

        if ($job->driver_id) {
            app(ExpoPushService::class)->jobAssigned($job);
        }

        return response()->json(['data' => $job]);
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
            $this->assertNotAnonymized($job);
            if (!in_array($job->status, ['created', 'assigned', 'rejected', 'accepted'], true)) {
                $this->fail('job_conflict', 'Bu iş artık yeniden atanamaz.', 409);
            }

            $driverId = isset($data['driver_id']) ? (int) $data['driver_id'] : null;
            if ($driverId && $job->request_pending) throw ValidationException::withMessages(['driver_id'=>'Önce bekleyen talebi onaylayın.']);
            $this->requireDriverNotificationReady($driverId);
            $vehicleId = $this->assignmentVehicle(
                $driverId,
                isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null,
                (int) $job->pax_count,
            );
            $this->assertNoAssignmentConflict($driverId, $vehicleId, $job->pickup_at, $job->deadline_at, $job->id, (int) $job->pax_count);
            $job->update(['driver_id' => $driverId, 'vehicle_id' => $vehicleId]);
            $job->moveTo($driverId ? 'assigned' : 'created', $request->user());
            return $job->fresh(['driver.user', 'events']);
        });

        if ($job->driver_id) {
            DB::afterCommit(function () use ($job) { app(ExpoPushService::class)->jobAssigned($job); $this->notifyCustomerStatus($job, 'assigned'); });
        }

        return response()->json(['data' => $job]);
    }

    private function changedFields(Job $job, array $data): array
    {
        $changes = [];
        foreach ($data as $field => $newValue) {
            $oldValue = $job->getAttribute($field);
            if ($oldValue instanceof Carbon) $oldValue = $oldValue->toIso8601String();
            if ($newValue instanceof Carbon) $newValue = $newValue->toIso8601String();
            $oldComparable = is_numeric($oldValue) ? (float) $oldValue : $oldValue;
            $newComparable = is_numeric($newValue) ? (float) $newValue : $newValue;
            if ($oldComparable !== $newComparable) $changes[$field] = ['from' => $oldValue, 'to' => $newValue];
        }
        return $changes;
    }

    private function recordEdit(Job $job, $actor, array $changes): void
    {
        DB::table('job_edit_events')->insert([
            'job_id' => $job->id,
            'actor_id' => $actor->id,
            'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    public function history(Request $request, int $id)
    {
        $this->staffOnly($request);
        Job::findOrFail($id);
        $events = DB::table('job_edit_events')->leftJoin('users', 'users.id', '=', 'job_edit_events.actor_id')
            ->where('job_edit_events.job_id', $id)->orderByDesc('job_edit_events.created_at')->limit(50)
            ->get(['job_edit_events.id', 'job_edit_events.changes', 'job_edit_events.created_at', 'users.name as actor_name']);
        $events->each(fn ($event) => $event->created_at = Carbon::parse($event->created_at, 'UTC')->toIso8601String());
        return response()->json(['data' => $events]);
    }

    public function remindDriver(Request $request, int $id, ExpoPushService $push)
    {
        $this->staffOnly($request);
        $job = Job::with('driver')->findOrFail($id);
        if (!$job->driver_id || !in_array($job->status, ['assigned', 'accepted'], true)) {
            throw ValidationException::withMessages(['job' => 'Hatırlatma yalnız ataması yapılmış ve yola çıkmamış işlere gönderilebilir.']);
        }
        $lastReminder = DB::table('job_reminders')->where('job_id', $job->id)
            ->where('reminder_type', 'like', 'manual%')
            ->where('attempted_at', '>=', now()->subMinutes(5))->exists();
        if ($lastReminder) {
            throw ValidationException::withMessages(['reminder' => 'Bu şoföre kısa süre önce hatırlatma gönderildi. Birkaç dakika sonra tekrar deneyin.']);
        }

        $now = now();
        $type = 'manual_driver_'.$now->format('YmdHi');
        $delivered = $push->remindDriver($job);
        DB::table('job_reminders')->insert([
            'job_id' => $job->id,
            'target_user_id' => $job->driver?->user_id,
            'created_by' => $request->user()->id,
            'reminder_type' => $type,
            'delivered' => $delivered,
            'attempted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if (!$delivered) {
            abort(response()->json(['code' => 'push_not_delivered', 'message' => 'Hatırlatma gönderilemedi. Şoförün bildirim kurulumunu ve internet bağlantısını kontrol edin.'], 503));
        }

        return response()->json(['ok' => true, 'message' => 'Şoföre yola çıkış hatırlatması gönderildi.']);
    }

    // POST /jobs/{id}/status  {status, lat?, lng?}
    public function status(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|string|in:' . implode(',', self::STATUSES),
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ]);
        $this->requireMobileDriverPush($request);

        $job = DB::transaction(function () use ($request, $id, $data) {
            $job = Job::query()->lockForUpdate()->findOrFail($id);
            $user = $request->user();

            if ($user->role === 'driver') {
                $driverId = (int) ($user->driver?->id ?? 0);
                if (!$driverId || (int) $job->driver_id !== $driverId) {
                    $this->fail('forbidden', 'Bu iş size atanmadı.', 403);
                }
                $this->assertNotAnonymized($job);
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
                $this->assertNotAnonymized($job);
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

        app(ExpoPushService::class)->jobStatusChanged(
            $job,
            $data['status'],
            $request->user()->role === 'driver',
        );
        $this->notifyCustomerStatus($job, $data['status']);

        return response()->json(['data' => $job]);
    }

    /** Restore the immediately preceding recorded status; only staff can correct a transition. */
    public function revertStatus(Request $request, int $id)
    {
        $this->staffOnly($request);
        $job = DB::transaction(function () use ($request, $id) {
            $job = Job::query()->lockForUpdate()->findOrFail($id);
            $this->assertNotAnonymized($job);
            $events = $job->events()->reorder('id', 'desc')->limit(2)->get();
            if ($events->count() < 2 || $events[0]->status !== $job->status) {
                abort(response()->json(['code' => 'nothing_to_revert', 'message' => 'Bu iş için geri alınabilecek bir durum değişikliği yok.'], 409));
            }
            $target = $events[1]->status;
            if ($job->status === 'completed' && $target !== 'completed' && $job->driver_id && CommercialController::driverBalances($job->driver_id,$job->driver_currency)['balance'] < (float)$job->driver_fee) throw ValidationException::withMessages(['status'=>'Önce bu işin hakediş ödemesini geri alın.']);
            if ($target === 'assigned' && !$job->driver_id) $target = 'created';
            if (in_array($target, ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'], true)) {
                $this->assertNoAssignmentConflict(
                    $job->driver_id ? (int) $job->driver_id : null,
                    $job->vehicle_id ? (int) $job->vehicle_id : null,
                    $job->pickup_at,
                    $job->deadline_at,
                    $job->id,
                    (int) $job->pax_count,
                );
            }
            $job->moveTo($target, $request->user(), source: 'reverted');
            return $job->fresh(['driver.user', 'events']);
        });

        app(ExpoPushService::class)->jobStatusChanged($job, $job->status, false);

        return response()->json(['data' => $job]);
    }

    /** Update the local U-ETDS tracking record; this does not submit to the U-ETDS service. */
    public function updateUetds(Request $request, int $id)
    {
        $this->staffOnly($request);
        $data = $request->validate([
            'status' => 'required|in:not_reported,pending,reported,failed,not_required',
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:2000',
        ]);
        if ($data['status'] === 'reported' && empty($data['reference'])) {
            throw ValidationException::withMessages(['reference' => 'Bildirildi durumu için U-ETDS referans numarası girin.']);
        }
        $job = DB::transaction(function () use ($request, $id, $data) {
            $job = Job::query()->lockForUpdate()->findOrFail($id);
            $this->assertNotAnonymized($job);
            $job->update([
                'uetds_status' => $data['status'], 'uetds_reference' => $data['reference'] ?? null,
                'uetds_note' => $data['note'] ?? null,
                'uetds_reported_at' => $data['status'] === 'reported' ? ($job->uetds_reported_at ?? now()) : null,
                'uetds_updated_by' => $request->user()->id,
            ]);

            return $job->fresh();
        });

        return response()->json(['data' => $job]);
    }
}
