<?php

namespace Tests\Feature;

use Tests\TenantTestCase;

class JobFlowTest extends TenantTestCase
{
    public function test_driver_cannot_create_jobs(): void
    {
        [$driverUser] = $this->makeReadyDriver();

        $this->actingAsTenantUser($driverUser, 'web')->postJson('/api/v1/jobs', $this->jobPayload())->assertStatus(403);
    }

    public function test_operator_creates_and_assigns_job_and_driver_completes_it(): void
    {
        $operator = $this->makeUser('operator');
        [$driverUser, $driver, $vehicle] = $this->makeReadyDriver();

        $job = $this->actingAsTenantUser($operator)
            ->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $driver->id]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.vehicle_id', $vehicle->id)
            ->json('data');

        $this->actingAsTenantUser($driverUser, 'mobile');
        foreach (['accepted', 'on_the_way', 'arrived', 'picked_up', 'completed'] as $status) {
            $this->postJson("/api/v1/jobs/{$job['id']}/status", ['status' => $status])
                ->assertOk()->assertJsonPath('data.status', $status);
        }
    }

    public function test_driver_cannot_skip_steps(): void
    {
        $operator = $this->makeUser('operator');
        [$driverUser, $driver] = $this->makeReadyDriver();
        $jobId = $this->actingAsTenantUser($operator)
            ->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $driver->id]))->json('data.id');

        $this->actingAsTenantUser($driverUser, 'mobile')
            ->postJson("/api/v1/jobs/{$jobId}/status", ['status' => 'completed'])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_transition');
    }

    public function test_driver_without_push_token_is_blocked_on_mobile(): void
    {
        $driverUser = $this->makeUser('driver');

        $this->actingAsTenantUser($driverUser, 'mobile')->getJson('/api/v1/jobs')
            ->assertStatus(428)->assertJsonPath('code', 'push_setup_required');
    }

    public function test_driver_only_sees_own_jobs(): void
    {
        $operator = $this->makeUser('operator');
        [$driverA, $a] = $this->makeReadyDriver();
        [, $b] = $this->makeReadyDriver();
        $this->actingAsTenantUser($operator);
        $this->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $a->id]))->assertCreated();
        $this->postJson('/api/v1/jobs', $this->jobPayload(['driver_id' => $b->id]))->assertCreated();
        $date = now('UTC')->addDay()->setTime(9, 0)->timezone('Europe/Istanbul')->toDateString();

        $this->actingAsTenantUser($driverA, 'mobile')->getJson("/api/v1/jobs?date={$date}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.driver_id', $a->id);
    }

    public function test_price_is_hidden_from_job_list(): void
    {
        $operator = $this->makeUser('operator');
        $this->actingAsTenantUser($operator)->postJson('/api/v1/jobs', $this->jobPayload())->assertCreated();
        $date = now('Europe/Istanbul')->addDay()->toDateString();

        $this->getJson("/api/v1/jobs?date={$date}")->assertOk()->assertJsonMissingPath('data.0.price');
    }

    public function test_operator_can_only_cancel(): void
    {
        $operator = $this->makeUser('operator');
        $jobId = $this->actingAsTenantUser($operator)->postJson('/api/v1/jobs', $this->jobPayload())->json('data.id');

        $this->postJson("/api/v1/jobs/{$jobId}/status", ['status' => 'completed'])->assertStatus(422);
        $this->postJson("/api/v1/jobs/{$jobId}/status", ['status' => 'cancelled'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    }
}
