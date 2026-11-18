<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use App\Support\AccountRules;
use App\Support\AdminDatabase;
use App\Support\LoginIpGuard;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PlatformTenantController extends Controller
{
    public function index()
    {
        return response()->json(['data' => Tenant::query()->orderBy('name')->get([
            'id', 'name', 'status', 'plan', 'trial_ends_at', 'max_drivers', 'max_users', 'timezone', 'data_retention_months',
        ])]);
    }

    public function store(Request $request)
    {
        AccountRules::normalizeRequest($request, 'code', 'admin_username');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9][a-z0-9-]{0,48}[a-z0-9]$/', Rule::unique('tenants', 'id')],
            'name' => 'required|string|max:255',
            'admin_username' => ['required', ...AccountRules::username()],
            'admin_name' => 'required|string|max:120',
            'admin_password' => ['required', 'string', AccountRules::password()],
            'max_users' => 'required|integer|min:1|max:10000',
            'max_drivers' => 'required|integer|min:1|max:10000',
            'timezone' => 'required|timezone',
        ]);
        $code = mb_strtolower(trim($data['code']));
        $username = mb_strtolower(trim($data['admin_username']));
        $tenant = null;
        try {
            $tenant = AdminDatabase::run(fn () => Tenant::create([
                'id' => $code,
                'name' => trim($data['name']),
                'status' => 'active',
                'plan' => 'basic',
                'max_drivers' => $data['max_drivers'],
                'max_users' => $data['max_users'],
                'timezone' => $data['timezone'],
            ]));
            $tenant->run(function () use ($username, $data): void {
                User::create([
                    'username' => $username,
                    'name' => trim($data['admin_name']),
                    'password' => $data['admin_password'],
                    'role' => 'company_admin',
                    'is_active' => true,
                ]);
            });
        } catch (Throwable $exception) {
            try { AdminDatabase::run(fn () => $tenant?->delete()); } catch (Throwable $cleanupException) { report($cleanupException); }
            report($exception);
            abort(response()->json(['code' => 'tenant_creation_failed', 'message' => 'Firma oluşturulamadı; uygulama logunu kontrol edin.'], 500));
        }

        return response()->json(['data' => $tenant->only(['id', 'name', 'status', 'plan', 'max_drivers', 'max_users', 'timezone'])], 201);
    }

    public function update(Request $request, string $id)
    {
        $tenant = Tenant::findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'status' => 'sometimes|required|in:trial,active,suspended',
            'plan' => 'sometimes|required|string|max:60',
            'trial_ends_at' => 'sometimes|nullable|date',
            'max_users' => 'sometimes|required|integer|min:1|max:10000',
            'max_drivers' => 'sometimes|required|integer|min:1|max:10000',
            'timezone' => 'sometimes|required|timezone',
            'data_retention_months' => 'sometimes|nullable|integer|min:1|max:240',
        ]);

        if (isset($data['max_users']) || isset($data['max_drivers'])) {
            $active = $tenant->run(function () {
                return [
                    'users' => User::where('is_active', true)->count(),
                    'drivers' => \App\Models\Driver::whereHas('user', fn ($users) => $users->where('is_active', true))->count(),
                ];
            });
            if (isset($data['max_users']) && $data['max_users'] < $active['users']) {
                throw ValidationException::withMessages(['max_users' => 'Limit, mevcut etkin kullanıcı sayısından düşük olamaz.']);
            }
            if (isset($data['max_drivers']) && $data['max_drivers'] < $active['drivers']) {
                throw ValidationException::withMessages(['max_drivers' => 'Limit, mevcut etkin şoför sayısından düşük olamaz.']);
            }
        }

        $tenant->update($data);
        return response()->json(['data' => $tenant->fresh()->only(['id', 'name', 'status', 'plan', 'trial_ends_at', 'max_drivers', 'max_users', 'timezone', 'data_retention_months'])]);
    }

    // Company admins locked out by the IP rule are unlocked here (they cannot reach their own panel).
    public function admins(string $id)
    {
        $tenant = Tenant::findOrFail($id);
        $admins = $tenant->run(fn () => User::where('role', 'company_admin')->orderBy('id')->get(['id', 'username', 'name', 'is_active'])
            ->map(fn (User $user) => $user->only(['id', 'username', 'name', 'is_active']) + ['login_ips' => LoginIpGuard::list($user)])->all());
        return response()->json(['data' => $admins]);
    }

    public function resetLoginIps(string $id, int $userId)
    {
        $tenant = Tenant::findOrFail($id);
        $tenant->run(fn () => LoginIpGuard::reset(User::findOrFail($userId)));
        return response()->json(['ok' => true]);
    }
}