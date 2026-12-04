<?php

namespace Tests\Feature;

use App\Models\Job;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class IntegrationApiTest extends TenantTestCase
{
    public function test_company_admin_can_issue_and_revoke_a_hashed_integration_token(): void
    {
        $admin = $this->makeUser('company_admin');
        $response = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', ['label' => 'Rezervasyon sistemi'])
            ->assertCreated()
            ->assertJsonPath('data.label', 'Rezervasyon sistemi');

        $token = $response->json('data.token');
        $this->assertStringStartsWith('ati_', $token);
        $central = config('tenancy.database.central_connection');
        $storedHash = DB::connection($central)->table('integration_api_tokens')->value('token_hash');
        $this->assertSame(hash('sha256', $token), $storedHash);
        $this->assertNotSame($token, $storedHash);

        $this->actingAsTenantUser($admin)
            ->deleteJson('/api/v1/company/integrations/tokens/'.$response->json('data.id'))
            ->assertOk();

        $this->withToken($token)->postJson('/api/v1/integrations/jobs', $this->jobPayload(), [
            'Idempotency-Key' => 'booking-1',
        ])->assertUnauthorized();
    }


    public function test_idempotency_keys_are_isolated_between_integration_tokens(): void
    {
        $admin = $this->makeUser('company_admin');

        $firstToken = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', ['label' => 'Rezervasyon sistemi A'])
            ->assertCreated()
            ->json('data.token');

        $secondToken = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', ['label' => 'Rezervasyon sistemi B'])
            ->assertCreated()
            ->json('data.token');

        $payload = $this->jobPayload();
        $first = $this->withToken($firstToken)->postJson('/api/v1/integrations/jobs', $payload, [
            'Idempotency-Key' => 'shared-booking-reference',
        ])->assertCreated()->assertJsonPath('duplicate', false);
        $firstJobId = $first->json('data.id');

        $second = $this->withToken($secondToken)->postJson('/api/v1/integrations/jobs', $payload, [
            'Idempotency-Key' => 'shared-booking-reference',
        ])->assertCreated()->assertJsonPath('duplicate', false);
        $secondJobId = $second->json('data.id');

        $this->assertNotSame($firstJobId, $secondJobId);

        $this->withToken($firstToken)->postJson('/api/v1/integrations/jobs', $payload, [
            'Idempotency-Key' => 'shared-booking-reference',
        ])->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('data.id', $firstJobId);

        $this->inTenant(function (): void {
            $this->assertSame(2, Job::count());
            $this->assertSame(2, DB::table('integration_requests')->whereNotNull('integration_api_token_id')->count());
        });
    }

    public function test_inbound_job_is_idempotent_and_scoped_to_its_tenant(): void
    {
        $admin = $this->makeUser('company_admin');
        $token = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', ['label' => 'Rezervasyon sistemi'])
            ->assertCreated()->json('data.token');
        $payload = $this->jobPayload();

        $first = $this->withToken($token)->postJson('/api/v1/integrations/jobs', $payload, [
            'Idempotency-Key' => 'booking-2026-1',
        ])->assertCreated()->assertJsonPath('duplicate', false);
        $jobId = $first->json('data.id');

        $this->withToken($token)->postJson('/api/v1/integrations/jobs', $payload, [
            'Idempotency-Key' => 'booking-2026-1',
        ])->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('data.id', $jobId);

        $this->inTenant(function () use ($jobId): void {
            $this->assertSame(1, Job::count());
            $this->assertSame('integration', Job::findOrFail($jobId)->events()->firstOrFail()->source);
        });
    }
}
