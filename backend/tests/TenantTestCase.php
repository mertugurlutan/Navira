<?php

namespace Tests;

use App\Models\Driver;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Base class for API tests that need a real tenant database.
 * Central DB: SQLite in-memory (phpunit.xml). Tenant DB: a temporary SQLite file
 * created by the normal TenantCreated pipeline and removed in tearDown().
 */
abstract class TenantTestCase extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected string $staffTotpSecret;

    /** @var Tenant[] */
    private array $createdTenants = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->staffTotpSecret = Totp::generateSecret();
        $this->staffTotpSecret = Totp::generateSecret();
        // Never call real external services from tests.
        Http::preventStrayRequests();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]])]);
        $this->tenant = $this->createTenant();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        foreach ($this->createdTenants as $tenant) {
            try {
                $tenant->delete();
            } catch (\Throwable) {
                // The DB file may already be gone; nothing else to clean.
            }
        }
        parent::tearDown();
    }

    protected function createTenant(array $attributes = []): Tenant
    {
        $tenant = Tenant::create($attributes + [
            'id' => 't'.Str::lower(Str::random(10)),
            'name' => 'Test Firma',
            'status' => 'active',
            'max_drivers' => 10,
            'max_users' => 20,
            'timezone' => 'Europe/Istanbul',
        ]);

        return $this->createdTenants[] = $tenant;
    }

    /** Run a callback inside the tenant database and return its result. */
    protected function inTenant(callable $callback, ?Tenant $tenant = null): mixed
    {
        return ($tenant ?? $this->tenant)->run($callback);
    }

    protected function makeUser(string $role = 'operator', array $attributes = [], ?Tenant $tenant = null): User
    {
        return $this->inTenant(function () use ($role, $attributes) {
            $user = User::create($attributes + [
                'username' => $role.Str::lower(Str::random(6)),
                'name' => ucfirst($role).' Test',
                'password' => 'secret-pass-1',
                'role' => $role,
                'is_active' => true,
            ]);
            if (in_array($role, ['operator', 'company_admin'], true)) {
                $user->forceFill([
                    'totp_secret' => Crypt::encryptString(self::STAFF_TOTP_SECRET),
                    'totp_enabled_at' => now(),
                    'totp_last_used_step' => null,
                    'totp_recovery_codes' => [],
                ])->save();
            }
            if (in_array($role, ['operator', 'company_admin'], true)) {
                $user->forceFill([
                    'totp_secret' => Crypt::encryptString($this->staffTotpSecret),
                    'totp_enabled_at' => now(),
                    'totp_last_used_step' => null,
                    'totp_recovery_codes' => [],
                ])->save();
            }
            if ($role === 'driver') {
                Driver::create(['user_id' => $user->id, 'status' => 'off_shift']);
            }
            return $user;
        }, $tenant);
    }

    protected function makeVehicle(array $attributes = []): Vehicle
    {
        return $this->inTenant(fn () => Vehicle::create($attributes + [
            'plate' => '07 T '.random_int(1000, 9999),
            'capacity' => 4,
            'is_active' => true,
        ]));
    }

    /** Driver with an assigned vehicle and a registered push token (required for assignment). */
    protected function makeReadyDriver(array $vehicleAttributes = []): array
    {
        $user = $this->makeUser('driver');
        $vehicle = $this->makeVehicle($vehicleAttributes);
        $driver = $this->inTenant(function () use ($user, $vehicle) {
            $driver = Driver::where('user_id', $user->id)->firstOrFail();
            $driver->update(['current_vehicle_id' => $vehicle->id]);
            DB::table('device_tokens')->insert([
                'user_id' => $user->id, 'platform' => 'android',
                'token' => 'ExponentPushToken['.Str::random(12).']',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return $driver;
        });

        return [$user, $driver, $vehicle];
    }

    /** Issue a Sanctum token in the API's "tenant~token" format. */
    protected function tokenFor(User $user, string $client = 'web', ?Tenant $tenant = null): string
    {
        $tenant ??= $this->tenant;
        return $tenant->id.'~'.$this->inTenant(function () use ($user, $client) {
            // Web staff tokens are only valid from a bound IP; tests call from 127.0.0.1.
            if (\App\Support\LoginIpGuard::applies($user, $client)) {
                \App\Support\LoginIpGuard::allowAndRecord($user, '127.0.0.1');
            }
            return $user->createToken($client)->plainTextToken;
        }, $tenant);
    }

    protected function actingAsTenantUser(User $user, string $client = 'web', ?Tenant $tenant = null): static
    {
        // The auth guard caches the resolved user between requests in one test.
        $this->app['auth']->forgetGuards();
        return $this->withToken($this->tokenFor($user, $client, $tenant));
    }

    protected function jobPayload(array $overrides = []): array
    {
        $pickup = now('UTC')->addDay()->setTime(9, 0);
        return $overrides + [
            'pickup_address' => 'Antalya Havalimanı',
            'pickup_lat' => 36.8987, 'pickup_lng' => 30.8005,
            'dropoff_address' => 'Kaleiçi',
            'dropoff_lat' => 36.8848, 'dropoff_lng' => 30.7056,
            'pickup_at' => $pickup->toIso8601String(),
            'deadline_at' => $pickup->copy()->addHour()->toIso8601String(),
            'customer_name' => 'Test Müşteri',
            'pax_count' => 2,
        ];
    }
}
