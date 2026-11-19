<?php

namespace Tests\Feature;

use App\Jobs\SendJobAssignedPush;
use App\Jobs\SendJobStatusPush;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class QueueTest extends TenantTestCase
{
    public function test_assignment_push_is_queued(): void
    {
        Queue::fake();
        $operator = $this->makeUser('operator');
        [, $driver] = $this->makeReadyDriver();

        $jobId = $this->actingAsTenantUser($operator)->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $driver->id]))->json('data.id');

        Queue::assertPushed(SendJobAssignedPush::class, fn ($job) => $job->jobId === $jobId);
    }

    public function test_driver_rejection_notifies_staff_and_is_queued(): void
    {
        Queue::fake();
        $operator = $this->makeUser('operator');
        [$driverUser, $driver] = $this->makeReadyDriver();
        $jobId = $this->actingAsTenantUser($operator)
            ->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $driver->id]))
            ->assertCreated()->json('data.id');

        $this->actingAsTenantUser($driverUser, 'mobile')
            ->postJson("/api/v1/jobs/{$jobId}/status", ['status' => 'rejected'])->assertOk();

        Queue::assertPushed(SendJobStatusPush::class, fn ($job) =>
            $job->jobId === $jobId && $job->status === 'rejected' && $job->audience === 'staff'
        );
    }

    public function test_staff_cancellation_notifies_assigned_driver_and_is_queued(): void
    {
        Queue::fake();
        $operator = $this->makeUser('operator');
        [, $driver] = $this->makeReadyDriver();
        $jobId = $this->actingAsTenantUser($operator)
            ->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $driver->id]))
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/jobs/{$jobId}/status", ['status' => 'cancelled'])->assertOk();

        Queue::assertPushed(SendJobStatusPush::class, fn ($job) =>
            $job->jobId === $jobId && $job->status === 'cancelled' && $job->audience === 'driver'
        );
    }

    public function test_database_queue_writes_to_central_table_not_tenant_jobs(): void
    {
        config(['queue.default' => 'database']);
        $operator = $this->makeUser('operator');
        [, $driver] = $this->makeReadyDriver();

        $this->actingAsTenantUser($operator)->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $driver->id]))->assertCreated();

        $this->assertSame(1, DB::connection(config('queue.connections.database.connection'))->table('queue_jobs')->count());
        $this->assertSame(1, $this->inTenant(fn () => DB::table('jobs')->count()), 'tenant jobs table must only hold the transfer');

        // Worker side: tenant context is restored from the payload and the push goes out.
        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertSuccessful();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'exp.host'));
        $this->assertSame(0, DB::table('queue_jobs')->count());
    }
}
