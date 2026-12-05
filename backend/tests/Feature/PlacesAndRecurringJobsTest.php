<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class PlacesAndRecurringJobsTest extends TenantTestCase
{
    public function test_staff_can_manage_company_saved_places_and_driver_cannot(): void
    {
        $operator = $this->makeUser('operator');
        $driver = $this->makeUser('driver');

        $this->actingAsTenantUser($operator)->postJson('/api/v1/places', [
            'name' => 'Havalimanı', 'address' => 'Antalya Havalimanı, Antalya', 'lat' => 36.8987, 'lng' => 30.8005,
        ])->assertCreated()->assertJsonPath('data.name', 'Havalimanı');

        $this->getJson('/api/v1/places?q=hava')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson('/api/v1/places/1', [
            'name' => 'Antalya Havalimanı', 'address' => 'Antalya Havalimanı, Antalya', 'lat' => 36.8988, 'lng' => 30.8006,
        ])->assertOk()->assertJsonPath('data.name', 'Antalya Havalimanı');

        $this->actingAsTenantUser($driver, 'mobile')->getJson('/api/v1/places')->assertForbidden();
        $this->actingAsTenantUser($operator)->deleteJson('/api/v1/places/1')->assertOk();
        $this->assertSame(0, $this->inTenant(fn () => DB::table('places')->count()));
    }

    public function test_places_autocomplete_is_rate_limited_per_authenticated_user(): void
    {
        $operator = $this->makeUser('operator');
        $this->actingAsTenantUser($operator);
        $query = ['q' => 'Antalya Airport', 'session_token' => 'session-token-12345'];

        for ($i = 0; $i < 20; $i++) {
            $this->getJson('/api/v1/places/autocomplete?'.http_build_query($query))->assertStatus(503);
        }

        $this->getJson('/api/v1/places/autocomplete?'.http_build_query($query))->assertStatus(429);
    }

    public function test_weekly_round_trip_creates_individual_linked_jobs_with_swapped_route(): void
    {
        $operator = $this->makeUser('operator');
        $start = now('UTC')->addDays(2)->setTime(9, 0);
        $payload = $this->jobPayload([
            'pickup_at' => $start->toIso8601String(),
            'deadline_at' => $start->copy()->addHour()->toIso8601String(),
            'return_trip' => true,
            'return_pickup_at' => $start->copy()->addHours(3)->toIso8601String(),
            'return_deadline_at' => $start->copy()->addHours(4)->toIso8601String(),
            'repeat_frequency' => 'weekly',
            'repeat_count' => 2,
        ]);

        $response = $this->actingAsTenantUser($operator)->postJson('/api/v1/jobs', $payload)->assertCreated();
        $response->assertJsonCount(4, 'created_jobs');
        $response->assertJsonPath('created_jobs.0.series_leg', 'outbound');
        $response->assertJsonPath('created_jobs.1.series_leg', 'return');
        $response->assertJsonPath('created_jobs.1.pickup_address', 'Kaleiçi');
        $response->assertJsonPath('created_jobs.1.dropoff_address', 'Antalya Havalimanı');
        $response->assertJsonPath('created_jobs.2.series_occurrence', 2);
        $this->assertSame(4, $this->inTenant(fn () => DB::table('jobs')->count()));
        $this->assertSame(1, $this->inTenant(fn () => DB::table('jobs')->distinct()->count('series_id')));
    }

    public function test_invalid_return_schedule_creates_no_jobs(): void
    {
        $operator = $this->makeUser('operator');
        $start = now('UTC')->addDays(2)->setTime(9, 0);
        $payload = $this->jobPayload([
            'pickup_at' => $start->toIso8601String(),
            'deadline_at' => $start->copy()->addHour()->toIso8601String(),
            'return_trip' => true,
            'return_pickup_at' => $start->copy()->addMinutes(30)->toIso8601String(),
            'return_deadline_at' => $start->copy()->addHours(2)->toIso8601String(),
        ]);

        $this->actingAsTenantUser($operator)->postJson('/api/v1/jobs', $payload)->assertUnprocessable();
        $this->assertSame(0, $this->inTenant(fn () => DB::table('jobs')->count()));
    }

    public function test_conflicting_recurring_assignment_rolls_back_the_whole_series(): void
    {
        $operator = $this->makeUser('operator');
        [, $driver] = $this->makeReadyDriver();
        $busyStart = now('UTC')->addDays(9)->setTime(9, 0);
        $this->actingAsTenantUser($operator)->postJson('/api/v1/jobs', $this->jobPayload([
            'pickup_at' => $busyStart->toIso8601String(),
            'deadline_at' => $busyStart->copy()->addHour()->toIso8601String(),
            'driver_id' => $driver->id,
        ]))->assertCreated();

        $firstStart = now('UTC')->addDays(2)->setTime(9, 0);
        $this->postJson('/api/v1/jobs', $this->jobPayload([
            'pickup_at' => $firstStart->toIso8601String(),
            'deadline_at' => $firstStart->copy()->addHour()->toIso8601String(),
            'driver_id' => $driver->id,
            'repeat_frequency' => 'weekly', 'repeat_count' => 2,
        ]))->assertUnprocessable();

        $this->assertSame(1, $this->inTenant(fn () => DB::table('jobs')->count()));
    }
}
