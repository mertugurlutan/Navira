<?php

namespace Tests\Feature;

use App\Models\Driver;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Illuminate\Http\UploadedFile;
use Tests\TenantTestCase;

class BusinessRulesPhaseTwoTest extends TenantTestCase
{
    public function test_overlapping_driver_assignment_is_rejected(): void
    {
        $operator = $this->makeUser('operator');
        [, $driver, $vehicle] = $this->makeReadyDriver();
        $this->actingAsTenantUser($operator);
        $this->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $driver->id, 'vehicle_id' => $vehicle->id]))->assertCreated();
        $this->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $driver->id, 'vehicle_id' => $vehicle->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('driver_id');
    }

    public function test_cancelled_job_status_can_be_reverted_and_edit_history_is_recorded(): void
    {
        $operator = $this->makeUser('operator');
        $this->actingAsTenantUser($operator);
        $job = $this->postJson('/api/v1/jobs', $this->jobPayload())->assertCreated()->json('data');
        $payload = $this->jobPayload(['customer_name' => 'Güncellenmiş Müşteri', 'luggage_count' => 0]);
        $this->putJson("/api/v1/jobs/{$job['id']}", $payload)->assertOk();
        $this->getJson("/api/v1/jobs/{$job['id']}/history")->assertOk()->assertJsonPath('data.0.actor_name', $operator->name);
        $this->postJson("/api/v1/jobs/{$job['id']}/status", ['status' => 'cancelled'])->assertOk();
        $this->postJson("/api/v1/jobs/{$job['id']}/revert-status", [])->assertOk()->assertJsonPath('data.status', 'created');
    }

    public function test_only_company_admin_can_set_job_price_at_creation_and_it_is_audited(): void
    {
        $operator = $this->makeUser('operator');
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($operator);
        $job = $this->postJson('/api/v1/jobs', $this->jobPayload(['price' => 1250]))->assertCreated()->json('data');
        $this->assertNull($this->inTenant(fn () => DB::table('jobs')->where('id', $job['id'])->value('price')));

        $this->actingAsTenantUser($admin);
        $priced = $this->postJson('/api/v1/jobs', $this->jobPayload(['price' => 1250]))->assertCreated()->json('data');
        $this->assertEquals(1250, $this->inTenant(fn () => DB::table('jobs')->where('id', $priced['id'])->value('price')));
        $this->inTenant(fn () => $this->assertDatabaseHas('job_finance_events', ['job_id' => $priced['id'], 'actor_id' => $admin->id]));
        $date = now('UTC')->addDay()->setTime(9, 0)->timezone('Europe/Istanbul')->toDateString();
        $this->getJson("/api/v1/finance/jobs?date={$date}&per_page=1")
            ->assertOk()->assertJsonPath('data.jobs_meta.total', 2)->assertJsonPath('data.revenue', 1250);
    }

    public function test_driver_can_send_location_and_staff_lists_are_paginated(): void
    {
        [$driverUser, $driver] = $this->makeReadyDriver();
        $this->actingAsTenantUser($driverUser, 'mobile')->postJson('/api/v1/driver/location', ['lat' => 36.89, 'lng' => 30.70])->assertOk();
        $this->assertEquals(36.89, (float) $this->inTenant(fn () => $driver->fresh()->last_lat));

        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin)->getJson('/api/v1/company/users?per_page=1')->assertOk()->assertJsonPath('meta.per_page', 1)->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/drivers?per_page=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/vehicles?per_page=1')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_weekly_report_starts_on_monday_and_supports_csv(): void
    {
        $admin = $this->makeUser('company_admin');
        $monday = now('Europe/Istanbul')->addWeeks(2)->startOfWeek()->setTime(9, 0);
        $this->inTenant(fn () => DB::table('jobs')->insert([
            'code' => 'T-REPORT', 'created_by' => $admin->id, 'pickup_at' => $monday->utc(), 'deadline_at' => $monday->copy()->addHour()->utc(),
            'pickup_address' => 'A', 'pickup_lat' => 36, 'pickup_lng' => 30, 'dropoff_address' => 'B', 'dropoff_lat' => 36, 'dropoff_lng' => 30,
            'customer_name' => 'Rapor', 'pax_count' => 1, 'luggage_count' => 0, 'status' => 'completed', 'price' => 900,
            'created_at' => now(), 'updated_at' => now(),
        ]));
        $this->actingAsTenantUser($admin)->getJson('/api/v1/reports/period?period=weekly&date='.$monday->toDateString())
            ->assertOk()->assertJsonPath('data.start_date', $monday->toDateString())->assertJsonPath('data.total_jobs', 1)->assertJsonPath('data.revenue_completed', 900);
        $this->get('/api/v1/reports/period?period=weekly&date='.$monday->toDateString().'&format=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }


    public function test_mariadb_driver_row_lock_blocks_a_second_connection_until_release(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This row-lock integration test runs only on MySQL/MariaDB.');
        }

        $this->inTenant(function () {
            [, $driver] = $this->makeReadyDriver();
            $config = DB::connection()->getConfig();
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $config['host'] ?? '127.0.0.1',
                $config['port'] ?? 3306,
                $config['database'],
                $config['charset'] ?? 'utf8mb4',
            );
            $secondConnection = new PDO(
                $dsn,
                $config['username'],
                $config['password'] ?? '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );

            DB::beginTransaction();
            try {
                $this->assertNotNull(
                    Driver::query()->whereKey($driver->id)->lockForUpdate()->first()
                );

                $secondConnection->exec('SET SESSION innodb_lock_wait_timeout = 1');
                $secondConnection->beginTransaction();
                $blockedByLock = false;

                try {
                    $statement = $secondConnection->prepare('SELECT id FROM drivers WHERE id = ? FOR UPDATE');
                    $statement->execute([$driver->id]);
                } catch (PDOException $exception) {
                    $blockedByLock = isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1205;
                } finally {
                    if ($secondConnection->inTransaction()) {
                        $secondConnection->rollBack();
                    }
                }

                $this->assertTrue($blockedByLock, 'A second connection should time out while the driver row is locked.');
            } finally {
                if (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                $secondConnection = null;
            }
        });
    }

    public function test_driver_cannot_be_deactivated_while_an_open_job_exists_through_either_endpoint(): void
    {
        $admin = $this->makeUser('company_admin');
        [$driverUser, $driver, $vehicle] = $this->makeReadyDriver();
        $this->actingAsTenantUser($admin);
        $this->postJson('/api/v1/jobs', $this->jobPayload([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
        ]))->assertCreated();

        $this->putJson("/api/v1/drivers/{$driver->id}", ['is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->putJson("/api/v1/company/users/{$driverUser->id}", ['is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->assertTrue((bool) $this->inTenant(fn () => $driverUser->fresh()->is_active));
    }

    public function test_deactivating_idle_driver_revokes_tokens_clears_vehicle_and_prevents_assignment(): void
    {
        $admin = $this->makeUser('company_admin');
        [$driverUser, $driver, $vehicle] = $this->makeReadyDriver();
        $this->actingAsTenantUser($driverUser, 'mobile');
        $this->postJson('/api/v1/driver/location', ['lat' => 36.89, 'lng' => 30.70])->assertOk();
        $this->postJson('/api/v1/device-tokens', ['token' => 'ExpoPushToken[company-user-deactivate-1]', 'platform' => 'ios'])->assertOk();
        $this->assertGreaterThan(0, $this->inTenant(fn () => $driverUser->tokens()->count()));

        $this->actingAsTenantUser($admin)->putJson("/api/v1/company/users/{$driverUser->id}", ['is_active' => false])->assertOk();

        $this->assertFalse((bool) $this->inTenant(fn () => $driverUser->fresh()->is_active));
        $this->assertNull($this->inTenant(fn () => $driver->fresh()->current_vehicle_id));
        $this->assertNull($this->inTenant(fn () => $driver->fresh()->last_lat));
        $this->assertNull($this->inTenant(fn () => $driver->fresh()->last_lng));
        $this->assertNull($this->inTenant(fn () => $driver->fresh()->last_seen_at));
        $this->assertSame(0, $this->inTenant(fn () => $driverUser->tokens()->count()));
        $this->assertSame(0, $this->inTenant(fn () => DB::table('device_tokens')->where('user_id', $driverUser->id)->count()));

        $job = $this->postJson('/api/v1/jobs', $this->jobPayload())->assertCreated()->json('data');
        $this->postJson("/api/v1/jobs/{$job['id']}/assign", ['driver_id' => $driver->id, 'vehicle_id' => $vehicle->id])
            ->assertUnprocessable()->assertJsonValidationErrors('driver_id');
    }

    public function test_driver_controller_deactivation_clears_vehicle_and_revokes_sessions(): void
    {
        $admin = $this->makeUser('company_admin');
        [$driverUser, $driver] = $this->makeReadyDriver();
        $this->actingAsTenantUser($driverUser, 'mobile');
        $this->postJson('/api/v1/driver/location', ['lat' => 36.89, 'lng' => 30.70])->assertOk();
        $this->postJson('/api/v1/device-tokens', ['token' => 'ExpoPushToken[driver-controller-deactivate-1]', 'platform' => 'android'])->assertOk();
        $this->assertGreaterThan(0, $this->inTenant(fn () => $driverUser->tokens()->count()));

        $this->actingAsTenantUser($admin)->putJson("/api/v1/drivers/{$driver->id}", ['is_active' => false])->assertOk();

        $this->assertFalse((bool) $this->inTenant(fn () => $driverUser->fresh()->is_active));
        $this->assertNull($this->inTenant(fn () => $driver->fresh()->current_vehicle_id));
        $this->assertSame('off_shift', $this->inTenant(fn () => $driver->fresh()->status));
        $this->assertNull($this->inTenant(fn () => $driver->fresh()->last_lat));
        $this->assertNull($this->inTenant(fn () => $driver->fresh()->last_lng));
        $this->assertNull($this->inTenant(fn () => $driver->fresh()->last_seen_at));
        $this->assertSame(0, $this->inTenant(fn () => $driverUser->tokens()->count()));
        $this->assertSame(0, $this->inTenant(fn () => DB::table('device_tokens')->where('user_id', $driverUser->id)->count()));
    }

    public function test_vehicle_expense_edit_delete_removes_receipt_and_recalculates_fuel_data(): void
    {
        $admin = $this->makeUser('company_admin');
        $vehicle = $this->makeVehicle();
        $this->actingAsTenantUser($admin);
        $created = $this->post('/api/v1/vehicle-expenses', [
            'vehicle_id' => $vehicle->id, 'type' => 'fuel', 'category' => 'Yakıt', 'amount' => 1000,
            'liters' => 40, 'odometer_km' => 10000, 'occurred_at' => now()->toIso8601String(),
            'receipt' => UploadedFile::fake()->create('fis.pdf', 12, 'application/pdf'),
        ])->assertCreated()->json('data.id');
        $path = $this->inTenant(fn () => DB::table('vehicle_expenses')->where('id', $created)->value('receipt_path'));
        $receiptPath = base_path('storage/tenant'.$this->tenant->id.'/app/'.$path);
        $this->assertFileExists($receiptPath);
        $this->get('/api/v1/vehicle-expenses/'.$created.'/receipt')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->putJson("/api/v1/vehicle-expenses/{$created}", [
            'vehicle_id' => $vehicle->id, 'type' => 'maintenance', 'category' => 'Bakım', 'amount' => 500,
            'occurred_at' => now()->toIso8601String(),
        ])->assertOk();
        $this->assertNull($this->inTenant(fn () => $vehicle->fresh()->current_odometer_km));
        $this->getJson('/api/v1/vehicle-expenses?per_page=1')->assertOk()->assertJsonPath('meta.total', 1);

        $this->deleteJson("/api/v1/vehicle-expenses/{$created}")->assertOk();
        $this->assertFileDoesNotExist($receiptPath);
        \Illuminate\Support\Facades\File::deleteDirectory(base_path('storage/tenant'.$this->tenant->id));
        $this->inTenant(fn () => $this->assertDatabaseMissing('vehicle_expenses', ['id' => $created]));
    }

    public function test_vehicle_cannot_be_deactivated_or_reduced_below_capacity_while_open_jobs_use_it(): void
    {
        $admin = $this->makeUser('company_admin');
        [$driverUser, $driver, $vehicle] = $this->makeReadyDriver();
        $this->actingAsTenantUser($admin);
        $this->postJson('/api/v1/jobs', $this->jobPayload([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'pax_count' => 3,
        ]))->assertCreated();

        $this->putJson("/api/v1/vehicles/{$vehicle->id}", ['is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")
            ->assertStatus(409);
        $this->putJson("/api/v1/vehicles/{$vehicle->id}", ['capacity' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('capacity');
        $this->assertTrue((bool) $this->inTenant(fn () => $vehicle->fresh()->is_active));
        $this->assertSame(4, (int) $this->inTenant(fn () => $vehicle->fresh()->capacity));
    }

    public function test_driver_vehicle_cannot_change_while_an_open_job_exists(): void
    {
        $admin = $this->makeUser('company_admin');
        [, $driver, $vehicle] = $this->makeReadyDriver();
        $replacement = $this->makeVehicle();

        $this->actingAsTenantUser($admin);
        $job = $this->postJson('/api/v1/jobs', $this->jobPayload([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
        ]))->assertCreated()->json('data');

        $this->putJson("/api/v1/drivers/{$driver->id}", ['vehicle_id' => $replacement->id])
            ->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
        $this->putJson("/api/v1/drivers/{$driver->id}", ['vehicle_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');

        $this->assertSame(
            $vehicle->id,
            (int) $this->inTenant(fn () => $driver->fresh()->current_vehicle_id)
        );
        $this->assertSame(
            $vehicle->id,
            (int) $this->inTenant(fn () => DB::table('jobs')->where('id', $job['id'])->value('vehicle_id'))
        );
    }
    public function test_changing_idle_driver_vehicle_clears_previous_location(): void
    {
        $admin = $this->makeUser('company_admin');
        [$driverUser, $driver] = $this->makeReadyDriver();
        $replacement = $this->makeVehicle();

        $this->actingAsTenantUser($driverUser, 'mobile')
            ->postJson('/api/v1/driver/location', ['lat' => 36.89, 'lng' => 30.70])->assertOk();

        $this->actingAsTenantUser($admin)
            ->putJson("/api/v1/drivers/{$driver->id}", ['vehicle_id' => $replacement->id])->assertOk();

        $fresh = $this->inTenant(fn () => $driver->fresh());
        $this->assertSame($replacement->id, (int) $fresh->current_vehicle_id);
        $this->assertNull($fresh->last_lat);
        $this->assertNull($fresh->last_lng);
        $this->assertNull($fresh->last_seen_at);
    }

    public function test_deactivating_vehicle_clears_assigned_driver_location(): void
    {
        $admin = $this->makeUser('company_admin');
        [$driverUser, $driver, $vehicle] = $this->makeReadyDriver();

        $this->actingAsTenantUser($driverUser, 'mobile')
            ->postJson('/api/v1/driver/location', ['lat' => 36.89, 'lng' => 30.70])->assertOk();

        $this->actingAsTenantUser($admin)
            ->putJson("/api/v1/vehicles/{$vehicle->id}", ['is_active' => false])->assertOk();

        $fresh = $this->inTenant(fn () => $driver->fresh());
        $this->assertNull($fresh->current_vehicle_id);
        $this->assertSame('off_shift', $fresh->status);
        $this->assertNull($fresh->last_lat);
        $this->assertNull($fresh->last_lng);
        $this->assertNull($fresh->last_seen_at);
    }

    public function test_assignment_and_deactivation_endpoints_preserve_driver_then_user_lock_order(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Endpoint row-lock ordering is verified on MySQL/MariaDB.');
        }

        $admin = $this->makeUser('company_admin');
        [$assignmentUser, $assignmentDriver, $assignmentVehicle] = $this->makeReadyDriver();
        [, $driverEndpoint] = $this->makeReadyDriver();
        [$companyUserEndpoint] = $this->makeReadyDriver();

        $this->actingAsTenantUser($assignmentUser, 'mobile')
            ->postJson('/api/v1/device-tokens', [
                'token' => 'ExpoPushToken[endpoint-lock-order-assignment]',
                'platform' => 'android',
            ])->assertOk();

        $this->actingAsTenantUser($admin);
        $job = $this->postJson('/api/v1/jobs', $this->jobPayload())->assertCreated()->json('data');

        $this->assertEndpointUsesDriverThenUserLocks(
            fn () => $this->postJson("/api/v1/jobs/{$job['id']}/assign", [
                'driver_id' => $assignmentDriver->id,
                'vehicle_id' => $assignmentVehicle->id,
            ])->assertOk(),
            'job assignment',
        );

        $this->assertEndpointUsesDriverThenUserLocks(
            fn () => $this->putJson("/api/v1/drivers/{$driverEndpoint->id}", ['is_active' => false])->assertOk(),
            'driver endpoint deactivation',
        );

        $this->assertEndpointUsesDriverThenUserLocks(
            fn () => $this->putJson("/api/v1/company/users/{$companyUserEndpoint->id}", ['is_active' => false])->assertOk(),
            'company user endpoint deactivation',
        );
    }

    private function assertEndpointUsesDriverThenUserLocks(callable $request, string $operation): void
    {
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $request();

        $queries = collect($connection->getQueryLog())
            ->pluck('query')
            ->map(fn (string $query): string => strtolower($query))
            ->values();

        $driverLockIndex = $queries->search(
            fn (string $query): bool => str_contains($query, 'from `drivers`') && str_contains($query, 'for update')
        );
        $userLockIndex = $queries->search(
            fn (string $query): bool => str_contains($query, 'from `users`') && str_contains($query, 'for update')
        );

        $this->assertNotFalse($driverLockIndex, "{$operation} must lock the driver row.");
        $this->assertNotFalse($userLockIndex, "{$operation} must lock the user row.");
        $this->assertTrue(
            $driverLockIndex < $userLockIndex,
            "{$operation} must acquire the driver lock before the user lock. Queries: ".json_encode($queries->all()),
        );
    }

}
