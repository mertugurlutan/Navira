<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\Job;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\AccountRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class DriverController extends Controller
{
    private function staffOnly(Request $request): void
    {
        if (!$request->user()->isStaff()) {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Bu işlem için yetkiniz yok.'], 403));
        }
    }

    public function index(Request $request)
    {
        $query = Driver::with(['user:id,name,username,phone,is_active', 'vehicle:id,plate,brand,model,capacity,is_active'])
            ->orderBy('id');

        if ($request->user()->role === 'driver') {
            $query->where('user_id', $request->user()->id)->whereHas('user', fn ($users) => $users->where('is_active', true));
        } elseif (!$request->user()->isStaff()) {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Bu işlem için yetkiniz yok.'], 403));
        }

        $page = $query->paginate(min(max((int) $request->query('per_page', 100), 1), 200));
        $drivers = $page->getCollection();
        if ($request->user()->isStaff() && $drivers->isNotEmpty()) {
            $readyUsers = DB::table('device_tokens')
                ->whereIn('user_id', $drivers->pluck('user_id'))
                ->distinct()
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $drivers->each(fn ($driver) => $driver->setAttribute(
                'notifications_ready',
                in_array((int) $driver->user_id, $readyUsers, true)
            ));
        }
        return response()->json(['data' => $drivers, 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function location(Request $request)
    {
        if ($request->user()->role !== 'driver') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Konum yalnız şoför hesabından gönderilebilir.'], 403));
        }
        $data = $request->validate(['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        $driver = Driver::where('user_id', $request->user()->id)->firstOrFail();
        $driver->update(['last_lat' => $data['lat'], 'last_lng' => $data['lng'], 'last_seen_at' => now('UTC')]);
        return response()->json(['ok' => true, 'last_seen_at' => Carbon::now('UTC')->toIso8601String()]);
    }

    public function store(Request $request)
    {
        $this->staffOnly($request);
        AccountRules::normalizeRequest($request, 'username');
        $data = $request->validate([
            'username' => ['required', ...AccountRules::username(), Rule::unique('users', 'username')],
            'name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:40',
            'password' => ['required', 'string', AccountRules::password()],
            'vehicle_id' => 'nullable|integer|exists:vehicles,id',
        ]);
        if (!empty($data['vehicle_id']) && !\App\Models\Vehicle::whereKey($data['vehicle_id'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['vehicle_id' => 'Aktif bir araç seçin.']);
        }

        $driver = DB::transaction(function () use ($data) {
            $this->lockQuotaRow();
            if (!empty($data['vehicle_id'])) {
                $vehicle = Vehicle::query()->whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
                if (!$vehicle->is_active) throw ValidationException::withMessages(['vehicle_id' => 'Aktif bir araç seçin.']);
            }
            $this->enforceDriverLimit();
            $this->enforceUserLimit();
            $user = User::create([
                'username' => mb_strtolower(trim($data['username'])),
                'name' => trim($data['name']),
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => 'driver',
                'is_active' => true,
            ]);
            return Driver::create([
                'user_id' => $user->id,
                'current_vehicle_id' => $data['vehicle_id'] ?? null,
                'status' => 'off_shift',
            ])->load(['user:id,name,username,phone,is_active', 'vehicle:id,plate,brand,model,capacity,is_active']);
        });

        return response()->json(['data' => $driver], 201);
    }

    public function update(Request $request, int $id)
    {
        $this->staffOnly($request);
        $driver = Driver::with('user')->findOrFail($id);
        AccountRules::normalizeRequest($request, 'username');
        $data = $request->validate([
            'username' => ['sometimes', 'required', ...AccountRules::username(), Rule::unique('users', 'username')->ignore($driver->user_id)],
            'name' => 'sometimes|required|string|max:120',
            'phone' => 'sometimes|nullable|string|max:40',
            'password' => ['sometimes', 'nullable', 'string', AccountRules::password()],
            'is_active' => 'sometimes|boolean',
            'vehicle_id' => 'sometimes|nullable|integer|exists:vehicles,id',
        ]);
        if (array_key_exists('vehicle_id', $data) && $data['vehicle_id'] && !\App\Models\Vehicle::whereKey($data['vehicle_id'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['vehicle_id' => 'Aktif bir araç seçin.']);
        }
        DB::transaction(function () use ($driver, $data) {
            // Assignment and deactivation always lock driver first, then user.
            $lockedDriver = Driver::query()->whereKey($driver->id)->lockForUpdate()->firstOrFail();
            $lockedUser = User::query()->whereKey($lockedDriver->user_id)->lockForUpdate()->firstOrFail();
            if (!empty($data['vehicle_id'])) {
                $vehicle = Vehicle::query()->whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
                if (!$vehicle->is_active) throw ValidationException::withMessages(['vehicle_id' => 'Aktif bir araç seçin.']);
            }

            // An open transfer retains its assigned vehicle; changing the driver's
            // current vehicle would make that assignment inconsistent.
            if (($data['is_active'] ?? true)
                && array_key_exists('vehicle_id', $data)
                && (int) ($data['vehicle_id'] ?? 0) !== (int) ($lockedDriver->current_vehicle_id ?? 0)
                && Job::where('driver_id', $lockedDriver->id)
                    ->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])
                    ->exists()) {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'Açık işi olan şoförün aracı değiştirilemez.',
                ]);
            }

            if (array_key_exists('is_active', $data) && !$data['is_active']
                && Job::where('driver_id', $lockedDriver->id)
                    ->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])
                    ->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Açık işi olan şoför devre dışı bırakılamaz.']);
            }

            if (($data['is_active'] ?? false) && !$lockedUser->is_active) {
                $this->lockQuotaRow();
                $this->enforceDriverLimit();
                $this->enforceUserLimit();
            }
            $userData = [];
            foreach (['username', 'name', 'phone', 'password', 'is_active'] as $key) {
                if (array_key_exists($key, $data) && $data[$key] !== null) {
                    $userData[$key] = $key === 'username' ? mb_strtolower(trim($data[$key])) : $data[$key];
                }
            }
            if ($userData) {
                $lockedUser->update($userData);
            }
            // Password reset or deactivation ends every session of that user.
            if (isset($userData['password']) || ($userData['is_active'] ?? true) === false) {
                $lockedUser->tokens()->delete();
            }
            if (($userData['is_active'] ?? true) === false) {
                DB::table('device_tokens')->where('user_id', $lockedUser->id)->delete();
            }
            if (($userData['is_active'] ?? true) === false) {
                $lockedDriver->update(['status' => 'off_shift', 'current_vehicle_id' => null, 'last_lat' => null, 'last_lng' => null, 'last_seen_at' => null]);
            } elseif (array_key_exists('vehicle_id', $data)) {
                $lockedDriver->update(['current_vehicle_id' => $data['vehicle_id'], 'last_lat' => null, 'last_lng' => null, 'last_seen_at' => null]);
            }
        });

        return response()->json(['data' => $driver->fresh(['user:id,name,username,phone,is_active', 'vehicle:id,plate,brand,model,capacity,is_active'])]);
    }

    private function lockQuotaRow(): void
    {
        User::query()->where('role', 'company_admin')->orderBy('id')->lockForUpdate()->first();
    }

    private function enforceDriverLimit(): void
    {
        $limit = tenant('max_drivers') === null ? 10 : (int) tenant('max_drivers');
        if (Driver::whereHas('user', fn ($users) => $users->where('is_active', true))->count() >= $limit) {
            throw ValidationException::withMessages(['limit' => 'Firmanın etkin şoför sınırına ulaşıldı.']);
        }
    }

    private function enforceUserLimit(): void
    {
        $limit = tenant('max_users') === null ? 20 : (int) tenant('max_users');
        if (User::where('is_active', true)->count() >= $limit) {
            throw ValidationException::withMessages(['limit' => 'Firmanın etkin kullanıcı terminal sınırına ulaşıldı.']);
        }
    }

    // Deactivate instead of deleting; historical jobs keep their driver reference.
    public function destroy(Request $request, int $id)
    {
        $this->staffOnly($request);
        $driver = Driver::findOrFail($id);
        DB::transaction(function () use ($driver) {
            // Match the lock order used by assignment: driver, then user.
            $lockedDriver = Driver::query()->whereKey($driver->id)->lockForUpdate()->firstOrFail();
            $lockedUser = User::query()->whereKey($lockedDriver->user_id)->lockForUpdate()->firstOrFail();
            if (Job::where('driver_id', $lockedDriver->id)->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])->exists()) {
                abort(response()->json(['code' => 'driver_has_open_jobs', 'message' => 'Açık işi olan şoför devre dışı bırakılamaz.'], 409));
            }
            $lockedUser->update(['is_active' => false]);
            $lockedUser->tokens()->delete();
            DB::table('device_tokens')->where('user_id', $lockedUser->id)->delete();
            $lockedDriver->update(['status' => 'off_shift', 'current_vehicle_id' => null, 'last_lat' => null, 'last_lng' => null, 'last_seen_at' => null]);
        });
        return response()->json(['ok' => true]);
    }
}
