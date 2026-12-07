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
        $signingSecret = $response->json('data.signature_secret');
        $this->assertStringStartsWith('ati_', $token);
        $this->assertStringStartsWith('ats_', $signingSecret);
        $central = config('tenancy.database.central_connection');
        $record = DB::connection($central)->table('integration_api_tokens')->where('id', $response->json('data.id'))->first();
        $storedHash = $record->token_hash;
        $this->assertNotNull($record->expires_at);
        $this->assertSame(now()->addDays(365)->toDateString(), \Illuminate\Support\Carbon::parse($record->expires_at)->toDateString());
        $this->assertSame(hash('sha256', $token), $storedHash);
        $this->assertNotSame($token, $storedHash);
        $this->assertNotSame($signingSecret, $record->signature_secret);
        $this->assertSame($signingSecret, \Illuminate\Support\Facades\Crypt::decryptString($record->signature_secret));
        $this->actingAsTenantUser($admin)->getJson('/api/v1/company/integrations/tokens')
            ->assertOk()->assertJsonMissingPath('data.0.signature_secret');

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

        $changedPayload = $payload;
        $changedPayload['customer_name'] = 'Farklı müşteri';
        $this->withToken($token)->postJson('/api/v1/integrations/jobs', $changedPayload, [
            'Idempotency-Key' => 'booking-2026-1',
        ])->assertStatus(409)->assertJsonPath('code', 'idempotency_key_conflict');

        $this->inTenant(function () use ($jobId): void {
            $this->assertSame(1, Job::count());
            $this->assertSame('integration', Job::findOrFail($jobId)->events()->firstOrFail()->source);
        });
    }

    public function test_deactivated_integration_owner_cannot_retrieve_jobs_through_idempotent_replay(): void
    {
        $admin = $this->makeUser('company_admin');
        $token = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', ['label' => 'Owner deactivation test'])
            ->assertCreated()->json('data.token');
        $payload = $this->jobPayload();

        $this->withToken($token)->postJson('/api/v1/integrations/jobs', $payload, [
            'Idempotency-Key' => 'owner-deactivated-booking',
        ])->assertCreated();

        $this->inTenant(fn () => $admin->fresh()->update(['is_active' => false]));

        $this->withToken($token)->postJson('/api/v1/integrations/jobs', $payload, [
            'Idempotency-Key' => 'owner-deactivated-booking',
        ])->assertForbidden()->assertJsonPath('code', 'integration_owner_unavailable');

        $this->inTenant(function (): void {
            $this->assertSame(1, Job::count());
        });
    }

    public function test_expired_integration_token_is_rejected(): void
    {
        $admin = $this->makeUser('company_admin');
        $result = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', [
                'label' => 'Süresi dolan anahtar',
                'expires_in_days' => 30,
            ])->assertCreated();

        $token = $result->json('data.token');
        $central = config('tenancy.database.central_connection');
        DB::connection($central)->table('integration_api_tokens')
            ->where('id', $result->json('data.id'))
            ->update(['expires_at' => now()->subMinute()]);

        $this->actingAsTenantUser($admin)->getJson('/api/v1/company/integrations/tokens')
            ->assertOk()->assertJsonPath('data.0.is_active', false);

        $this->withToken($token)->postJson('/api/v1/integrations/jobs', $this->jobPayload(), [
            'Idempotency-Key' => 'expired-booking-1',
        ])->assertUnauthorized();
    }


    public function test_signed_v2_endpoint_rejects_missing_invalid_and_expired_signatures(): void
    {
        $admin = $this->makeUser('company_admin');
        $issued = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', ['label' => 'HMAC v2'])
            ->assertCreated();
        $token = $issued->json('data.token');
        $secret = $issued->json('data.signature_secret');
        $payload = $this->jobPayload();
        $key = 'hmac-booking-1';
        $timestamp = (string) now()->timestamp;
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = $this->integrationSignature($secret, $timestamp, $key, $body);

        $this->withToken($token)->postJson('/api/v1/integrations/v2/jobs', $payload, [
            'Idempotency-Key' => $key,
        ])->assertUnauthorized()->assertJsonPath('code', 'integration_signature_required');

        $this->sendSignedIntegrationRequest($token, $payload, $key, $timestamp, str_repeat('0', 64))
            ->assertUnauthorized()->assertJsonPath('code', 'integration_signature_invalid');

        $expiredTimestamp = (string) (now()->timestamp - 301);
        $expiredSignature = $this->integrationSignature($secret, $expiredTimestamp, $key, $body);
        $this->sendSignedIntegrationRequest($token, $payload, $key, $expiredTimestamp, $expiredSignature)
            ->assertUnauthorized()->assertJsonPath('code', 'integration_timestamp_expired');

        $futureTimestamp = (string) (now()->timestamp + 301);
        $futureSignature = $this->integrationSignature($secret, $futureTimestamp, $key, $body);
        $this->sendSignedIntegrationRequest($token, $payload, $key, $futureTimestamp, $futureSignature)
            ->assertUnauthorized()->assertJsonPath('code', 'integration_timestamp_expired');

        $this->sendSignedIntegrationRequest($token, $payload, $key, $timestamp, $signature)
            ->assertCreated()->assertJsonPath('duplicate', false);
    }

    public function test_v2_signature_binds_idempotency_key_and_replayed_request_is_idempotent(): void
    {
        $admin = $this->makeUser('company_admin');
        $issued = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', ['label' => 'HMAC replay test'])
            ->assertCreated();
        $token = $issued->json('data.token');
        $secret = $issued->json('data.signature_secret');
        $payload = $this->jobPayload();
        $key = 'signed-booking-unique';
        $timestamp = (string) now()->timestamp;
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = $this->integrationSignature($secret, $timestamp, $key, $body);

        $first = $this->sendSignedIntegrationRequest($token, $payload, $key, $timestamp, $signature)
            ->assertCreated()->assertJsonPath('duplicate', false);
        $jobId = $first->json('data.id');

        $this->sendSignedIntegrationRequest($token, $payload, $key, $timestamp, $signature)
            ->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('data.id', $jobId);

        $this->sendSignedIntegrationRequest($token, $payload, 'tampered-idempotency-key', $timestamp, $signature)
            ->assertUnauthorized()->assertJsonPath('code', 'integration_signature_invalid');

        $changedPayload = $payload;
        $changedPayload['customer_name'] = 'Farklı müşteri';
        $changedBody = json_encode($changedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $changedSignature = $this->integrationSignature($secret, $timestamp, $key, $changedBody);
        $this->sendSignedIntegrationRequest($token, $changedPayload, $key, $timestamp, $changedSignature)
            ->assertStatus(409)->assertJsonPath('code', 'idempotency_key_conflict');

        $this->inTenant(function (): void {
            $this->assertSame(1, Job::count());
        });
    }


    public function test_v2_signature_binds_method_path_and_exact_raw_body(): void
    {
        $admin = $this->makeUser('company_admin');
        $issued = $this->actingAsTenantUser($admin)
            ->postJson('/api/v1/company/integrations/tokens', ['label' => 'HMAC canonical request test'])
            ->assertCreated();
        $token = $issued->json('data.token');
        $secret = $issued->json('data.signature_secret');
        $payload = $this->jobPayload();
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $key = 'canonical-request-1';
        $timestamp = (string) now()->timestamp;

        $wrongMethodSignature = $this->integrationSignature($secret, $timestamp, $key, $body, 'GET');
        $this->sendSignedIntegrationRequest($token, $payload, $key, $timestamp, $wrongMethodSignature)
            ->assertUnauthorized()->assertJsonPath('code', 'integration_signature_invalid');

        $wrongPathSignature = $this->integrationSignature(
            $secret,
            $timestamp,
            $key,
            $body,
            'POST',
            '/api/v1/integrations/jobs',
        );
        $this->sendSignedIntegrationRequest($token, $payload, $key, $timestamp, $wrongPathSignature)
            ->assertUnauthorized()->assertJsonPath('code', 'integration_signature_invalid');

        $validSignature = $this->integrationSignature($secret, $timestamp, $key, $body);
        $this->sendSignedIntegrationRequest($token, $payload, $key, $timestamp, $validSignature, $body." \n")
            ->assertUnauthorized()->assertJsonPath('code', 'integration_signature_invalid');

        $this->inTenant(function (): void {
            $this->assertSame(0, Job::count());
        });
    }

    private function integrationSignature(
        string $secret,
        string $timestamp,
        string $key,
        string $body,
        string $method = 'POST',
        string $path = '/api/v1/integrations/v2/jobs',
    ): string {
        $canonical = implode("\n", [
            strtoupper($method),
            $path,
            $timestamp,
            $key,
            $body,
        ]);

        return hash_hmac('sha256', $canonical, $secret);
    }

    private function sendSignedIntegrationRequest(
        string $token,
        array $payload,
        string $key,
        string $timestamp,
        string $signature,
        ?string $rawBody = null,
    ) {
        $body = $rawBody ?? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $this->withToken($token)->call(
            'POST',
            '/api/v1/integrations/v2/jobs',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                'HTTP_IDEMPOTENCY_KEY' => $key,
                'HTTP_X_INTEGRATION_TIMESTAMP' => $timestamp,
                'HTTP_X_INTEGRATION_SIGNATURE' => $signature,
            ],
            $body,
        );
    }

}
