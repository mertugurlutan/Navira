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
use App\Support\LoginIpGuard;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyUserController extends Controller
{
    private function adminOnly(Request $request): void
    {
        if ($request->user()->role !== 'company_admin') {
            abort(response()->json(['code' => 'forbidden', 'message' => 'Kullanıcı yönetimini yalnız firma yöneticisi yapabilir.'], 403));
        }
    }

    public function index(Request $request)
    {
        $this->adminOnly($request);
        $page = User::query()->with('driver:id,user_id,current_vehicle_id')->orderBy('name')->paginate(min(max((int) $request->query('per_page', 100), 1), 200), [
            'id', 'username', 'name', 'phone', 'role', 'is_active',
        ]);
        return response()->json(['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function store(Request $request)
    {
        $this->adminOnly($request);
        AccountRules::normalizeRequest($request, 'username');
        $data = $request->validate([
            'username' => ['required', ...AccountRules::username(), Rule::unique('users', 'username')],
            'name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:40',
            'password' => ['required', 'string', AccountRules::password()],
            'role' => 'required|in:operator,driver,greeter',
            'vehicle_id' => 'nullable|integer|exists:vehicles,id',
        ]);
        if ($data['role'] === 'driver') {
            if (!empty($data['vehicle_id']) && !Vehicle::whereKey($data['vehicle_id'])->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['vehicle_id' => 'Aktif bir araç seçin.']);
            }
        } elseif (!empty($data['vehicle_id'])) {
            throw ValidationException::withMessages(['vehicle_id' => 'Operasyon kullanıcısına araç atanamaz.']);
        }

        $user = DB::transaction(function () use ($data) {
            $this->lockQuotaRow();
            if ($data['role'] === 'driver' && !empty($data['vehicle_id'])) {
                $vehicle = Vehicle::query()->whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
                if (!$vehicle->is_active) throw ValidationException::withMessages(['vehicle_id' => 'Aktif bir araç seçin.']);
            }
            $this->enforceUserLimit();
            if ($data['role'] === 'driver') $this->enforceDriverLimit();
            $user = User::create([
                'username' => mb_strtolower(trim($data['username'])),
                'name' => trim($data['name']),
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => $data['role'],
                'is_active' => true,
            ]);
            if ($data['role'] === 'driver') {
                Driver::create(['user_id' => $user->id, 'current_vehicle_id' => $data['vehicle_id'], 'status' => 'off_shift']);
            }
            return $user->load('driver:id,user_id,current_vehicle_id');
        });

        return response()->json(['data' => $user], 201);
    }

    public function update(Request $request, int $id)
    {
        $this->adminOnly($request);
        $user = User::with('driver')->findOrFail($id);
        if (!in_array($user->role, ['operator', 'driver', 'greeter'], true)) {
            abort(response()->json(['code' => 'protected_user', 'message' => 'Firma yöneticisi hesabı bu ekrandan değiştirilemez.'], 409));
        }
        AccountRules::normalizeRequest($request, 'username');
        $data = $request->validate([
            'username' => ['sometimes', 'required', ...AccountRules::username(), Rule::unique('users', 'username')->ignore($user->id)],
            'name' => 'sometimes|required|string|max:120',
            'phone' => 'sometimes|nullable|string|max:40',
            'password' => ['sometimes', 'nullable', 'string', AccountRules::password()],
            'is_active' => 'sometimes|boolean',
        ]);
        if ($user->is($request->user()) && array_key_exists('is_active', $data) && !$data['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'Kendi yönetici hesabınızı devre dışı bırakamazsınız.']);
        }

        DB::transaction(function () use ($user, $data) {
            // Driver deactivation follows the same driver -> user lock order as assignment.
            $lockedDriver = $user->role === 'driver'
                ? Driver::query()->where('user_id', $user->id)->lockForUpdate()->first()
                : null;
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('is_active', $data) && !$data['is_active'] && $lockedDriver
                && Job::where('driver_id', $lockedDriver->id)
                    ->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])
                    ->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Açık işi olan şoför devre dışı bırakılamaz.']);
            }

            if (($data['is_active'] ?? false) && !$lockedUser->is_active) {
                $this->lockQuotaRow();
                $this->enforceUserLimit();
                if ($lockedDriver) $this->enforceDriverLimit();
            }
            if (($data['password'] ?? null) === null) {
                unset($data['password']);
            }
            if (isset($data['username'])) {
                $data['username'] = mb_strtolower(trim($data['username']));
            }
            $lockedUser->update($data);
            if (isset($data['password']) || (array_key_exists('is_active', $data) && !$data['is_active'])) {
                $lockedUser->tokens()->delete();
            }
            if (array_key_exists('is_active', $data) && !$data['is_active']) {
                DB::table('device_tokens')->where('user_id', $lockedUser->id)->delete();
            }
            if (array_key_exists('is_active', $data) && !$data['is_active'] && $lockedDriver) {
                $lockedDriver->update(['status' => 'off_shift', 'current_vehicle_id' => null, 'last_lat' => null, 'last_lng' => null, 'last_seen_at' => null]);
            }
        });

        return response()->json(['data' => $user->fresh('driver:id,user_id,current_vehicle_id')]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->adminOnly($request);
        $user = User::with('driver')->findOrFail($id);
        if (!in_array($user->role, ['operator', 'driver', 'greeter'], true)) {
            abort(response()->json(['code' => 'protected_user', 'message' => 'Bu kullanıcı hesabı bu ekrandan devre dışı bırakılamaz.'], 409));
        }
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'Kendi hesabınızı devre dışı bırakamazsınız.']);
        }
        DB::transaction(function () use ($user) {
            // Driver deactivation follows the same driver -> user lock order as assignment.
            $lockedDriver = $user->role === 'driver'
                ? Driver::query()->where('user_id', $user->id)->lockForUpdate()->first()
                : null;
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($lockedDriver && Job::where('driver_id', $lockedDriver->id)->whereIn('status', ['assigned', 'accepted', 'on_the_way', 'arrived', 'picked_up'])->exists()) {
                throw ValidationException::withMessages(['user' => 'Açık işi olan şoför devre dışı bırakılamaz.']);
            }
            $lockedUser->update(['is_active' => false]);
            $lockedUser->tokens()->delete();
            DB::table('device_tokens')->where('user_id', $lockedUser->id)->delete();
            if ($lockedDriver) {
                $lockedDriver->update(['status' => 'off_shift', 'current_vehicle_id' => null, 'last_lat' => null, 'last_lng' => null, 'last_seen_at' => null]);
            }
        });
        return response()->json(['ok' => true]);
    }

    public function loginIps(Request $request, int $id)
    {
        $this->adminOnly($request);
        return response()->json(['data' => LoginIpGuard::list(User::findOrFail($id)), 'max' => LoginIpGuard::MAX_IPS]);
    }

    // Admins may reset their own list too; the current web session then ends and they sign in again.
    public function resetLoginIps(Request $request, int $id)
    {
        $this->adminOnly($request);
        LoginIpGuard::reset(User::findOrFail($id));
        return response()->json(['ok' => true]);
    }

    private function enforceDriverLimit(): void
    {
        $limit = tenant('max_drivers') === null ? 10 : (int) tenant('max_drivers');
        if (Driver::whereHas('user', fn ($users) => $users->where('is_active', true))->count() >= $limit) {
            throw ValidationException::withMessages(['limit' => 'Firmanın etkin şoför sınırına ulaşıldı.']);
        }
    }

    /** Serialize user and driver creation against the same tenant-local row. */
    private function lockQuotaRow(): void
    {
        User::query()->where('role', 'company_admin')->orderBy('id')->lockForUpdate()->first();
    }

    private function enforceUserLimit(): void
    {
        $limit = tenant('max_users') === null ? 20 : (int) tenant('max_users');
        if (User::where('is_active', true)->count() >= $limit) {
            throw ValidationException::withMessages(['limit' => 'Firmanın etkin kullanıcı terminal sınırına ulaşıldı.']);
        }
    }
}
