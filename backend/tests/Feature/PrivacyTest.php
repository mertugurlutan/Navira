<?php

namespace Tests\Feature;

use App\Models\Job;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TenantTestCase;

class PrivacyTest extends TenantTestCase
{
    private function job(string $status, int $monthsAgo): Job
    {
        $creator = $this->makeUser('operator');
        return $this->inTenant(fn () => Job::create([
            'code' => 'T-'.uniqid(), 'created_by' => $creator->id, 'status' => $status,
            'pickup_address' => 'A', 'pickup_lat' => 1, 'pickup_lng' => 1,
            'dropoff_address' => 'B', 'dropoff_lat' => 1, 'dropoff_lng' => 1,
            'pickup_at' => now('UTC')->subMonths($monthsAgo), 'deadline_at' => now('UTC')->subMonths($monthsAgo)->addHour(),
            'customer_name' => 'Ayşe Yılmaz', 'customer_phone' => '+905551112233', 'flight_no' => 'TK1', 'notes' => 'VIP',
            'meeting_point' => 'Terminal 2 kapı 5', 'greeter_note' => 'Ayşe adına karşılama tabelası',
            'price' => 100,
        ]));
    }

    public function test_stale_driver_location_snapshots_are_cleared_after_retention(): void
    {
        $this->tenant->update(['data_retention_months' => 12]);
        [, $oldDriver] = $this->makeReadyDriver();
        [, $recentDriver] = $this->makeReadyDriver();

        $this->inTenant(function () use ($oldDriver, $recentDriver): void {
            $oldDriver->update(['last_lat' => 36.8987, 'last_lng' => 30.8005, 'last_seen_at' => now('UTC')->subMonths(13)]);
            $recentDriver->update(['last_lat' => 36.8848, 'last_lng' => 30.7056, 'last_seen_at' => now('UTC')->subMonths(2)]);
        });

        $this->artisan('privacy:anonymize')->assertSuccessful();

        $old = $this->inTenant(fn () => $oldDriver->fresh());
        $recent = $this->inTenant(fn () => $recentDriver->fresh());
        $this->assertNull($old->last_lat);
        $this->assertNull($old->last_lng);
        $this->assertNull($old->last_seen_at);
        $this->assertEquals(36.8848, (float) $recent->last_lat);
        $this->assertEquals(30.7056, (float) $recent->last_lng);
        $this->assertNotNull($recent->last_seen_at);
        $this->inTenant(fn () => $this->assertDatabaseHas('personal_data_access_logs', [
            'user_id' => null,
            'action' => 'privacy_anonymize_driver_locations',
            'detail' => 'retention_months:12',
            'record_count' => 1,
        ]));
    }

    public function test_closed_jobs_past_retention_are_anonymized_and_others_kept(): void
    {
        $this->tenant->update(['data_retention_months' => 12]);
        $old = $this->job('completed', 13);
        $recent = $this->job('completed', 2);
        $openOld = $this->job('assigned', 13);

        $this->artisan('privacy:anonymize')->assertSuccessful();

        $rows = $this->inTenant(fn () => Job::whereIn('id', [$old->id, $recent->id, $openOld->id])->get()->keyBy('id'));
        $this->assertSame('Anonim', $rows[$old->id]->customer_name);
        $this->assertNull($rows[$old->id]->customer_phone);
        $this->assertSame('Anonim', $rows[$old->id]->pickup_address);
        $this->assertSame('Anonim', $rows[$old->id]->dropoff_address);
        $this->assertEquals(0.0, (float) $rows[$old->id]->pickup_lat);
        $this->assertEquals(0.0, (float) $rows[$old->id]->dropoff_lat);
        $this->assertNull($rows[$old->id]->notes);
        $this->assertNull($rows[$old->id]->meeting_point);
        $this->assertNull($rows[$old->id]->greeter_note);
        $this->assertSame('Terminal 2 kapı 5', $rows[$recent->id]->meeting_point);
        $this->assertSame('Ayşe adına karşılama tabelası', $rows[$recent->id]->greeter_note);
        $this->assertNotNull($rows[$old->id]->anonymized_at);
        $this->assertEquals(100.0, (float) $rows[$old->id]->price, 'financial data is kept');
        $this->assertSame('Ayşe Yılmaz', $rows[$recent->id]->customer_name);
        $this->assertSame('Ayşe Yılmaz', $rows[$openOld->id]->customer_name, 'open jobs are never anonymized');
        $this->inTenant(fn () => $this->assertDatabaseHas('personal_data_access_logs', [
            'user_id' => null,
            'action' => 'privacy_anonymize_jobs',
            'detail' => 'retention_months:12',
            'record_count' => 1,
        ]));
    }

    public function test_expired_job_gps_events_are_anonymized_but_recent_events_are_kept(): void
    {
        $this->tenant->update(['data_retention_months' => 12]);
        $old = $this->job('completed', 13);
        $recent = $this->job('completed', 2);

        $oldEvent = $this->inTenant(fn () => DB::table('job_events')->insertGetId([
            'job_id' => $old->id, 'status' => 'completed', 'lat' => 36.8987, 'lng' => 30.8005,
            'source' => 'api', 'created_at' => now()->subMonths(13),
        ]));
        $recentEvent = $this->inTenant(fn () => DB::table('job_events')->insertGetId([
            'job_id' => $recent->id, 'status' => 'completed', 'lat' => 36.8848, 'lng' => 30.7056,
            'source' => 'api', 'created_at' => now()->subMonths(2),
        ]));

        $this->artisan('privacy:anonymize')->assertSuccessful();

        $events = $this->inTenant(fn () => DB::table('job_events')
            ->whereIn('id', [$oldEvent, $recentEvent])->get()->keyBy('id'));
        $this->assertNull($events[$oldEvent]->lat);
        $this->assertNull($events[$oldEvent]->lng);
        $this->assertEquals(36.8848, (float) $events[$recentEvent]->lat);
        $this->assertEquals(30.7056, (float) $events[$recentEvent]->lng);
        $this->assertSame('completed', $events[$oldEvent]->status, 'event audit metadata remains available');
    }

    public function test_anonymized_jobs_cannot_be_reopened_or_given_new_personal_details(): void
    {
        $this->tenant->update(['data_retention_months' => 12]);
        $admin = $this->makeUser('company_admin');
        $old = $this->job('completed', 13);

        $this->inTenant(function () use ($old): void {
            DB::table('job_events')->insert([
                ['job_id' => $old->id, 'status' => 'created', 'source' => 'api', 'created_at' => now()->subMonths(13)],
                ['job_id' => $old->id, 'status' => 'completed', 'source' => 'api', 'created_at' => now()->subMonths(13)],
            ]);
        });

        $this->artisan('privacy:anonymize')->assertSuccessful();
        $this->assertNotNull($this->inTenant(fn () => Job::findOrFail($old->id)->anonymized_at));

        $this->actingAsTenantUser($admin)
            ->postJson("/api/v1/jobs/{$old->id}/revert-status", [])
            ->assertStatus(409);
        $this->putJson("/api/v1/workspace/jobs/{$old->id}", [
            'flight_no' => 'TK123',
            'operation_group' => 'Yeni bilgi',
        ])->assertStatus(409);
        $this->putJson("/api/v1/jobs/{$old->id}/uetds", [
            'status' => 'pending',
            'note' => 'Yeni kişisel bilgi',
        ])->assertStatus(409);

        $job = $this->inTenant(fn () => Job::findOrFail($old->id));
        $this->assertSame('Anonim', $job->customer_name);
        $this->assertNull($job->flight_no);
        $this->assertNull($job->uetds_note);
    }

    public function test_expired_job_edit_history_redacts_personal_values_but_preserves_audit_metadata(): void
    {
        $this->tenant->update(['data_retention_months' => 12]);
        $actor = $this->makeUser('operator');
        $old = $this->job('completed', 13);
        $recent = $this->job('completed', 2);

        $oldEventId = $this->inTenant(fn () => DB::table('job_edit_events')->insertGetId([
            'job_id' => $old->id,
            'actor_id' => $actor->id,
            'changes' => json_encode([
                'customer_name' => ['from' => 'Ayşe Yılmaz', 'to' => 'Ayşe Demir'],
                'customer_phone' => ['from' => '+905551112233', 'to' => '+905559998877'],
                'pickup_address' => ['from' => 'Atatürk Havalimanı', 'to' => 'İstanbul Havalimanı'],
                'pickup_lat' => ['from' => 40.9, 'to' => 41.0],
                'flight_no' => ['from' => 'TK1', 'to' => 'TK2'],
                'notes' => ['from' => 'VIP müşteri', 'to' => 'Karşılama tabelası'],
                'status' => ['from' => 'created', 'to' => 'completed'],
                'operation' => [
                    'from' => ['flight_no' => 'TK1', 'operation_group' => 'Sabah', 'meeting_point' => 'Terminal 2 kapı 5'],
                    'to' => ['flight_no' => 'TK2', 'operation_group' => 'Akşam', 'greeter_note' => 'Ayşe adına karşılama'],
                ],
                'price' => ['from' => 90, 'to' => 100],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now()->subYear(),
        ]));

        $recentEventId = $this->inTenant(fn () => DB::table('job_edit_events')->insertGetId([
            'job_id' => $recent->id,
            'actor_id' => $actor->id,
            'changes' => json_encode([
                'customer_name' => ['from' => 'Ayşe Yılmaz', 'to' => 'Ayşe Demir'],
                'status' => ['from' => 'created', 'to' => 'completed'],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]));

        $this->artisan('privacy:anonymize')->assertSuccessful();

        $events = $this->inTenant(fn () => DB::table('job_edit_events')
            ->whereIn('id', [$oldEventId, $recentEventId])->get()->keyBy('id'));
        $oldChanges = json_decode($events[$oldEventId]->changes, true, 512, JSON_THROW_ON_ERROR);
        $recentChanges = json_decode($events[$recentEventId]->changes, true, 512, JSON_THROW_ON_ERROR);

        $this->assertCount(2, $events, 'edit-history rows remain available for audit');
        $this->assertSame(['from' => null, 'to' => null], $oldChanges['customer_name']);
        $this->assertSame(['from' => null, 'to' => null], $oldChanges['customer_phone']);
        $this->assertSame(['from' => null, 'to' => null], $oldChanges['pickup_address']);
        $this->assertSame(['from' => null, 'to' => null], $oldChanges['pickup_lat']);
        $this->assertSame(['from' => null, 'to' => null], $oldChanges['flight_no']);
        $this->assertSame(['from' => null, 'to' => null], $oldChanges['notes']);
        $this->assertSame(['from' => 'created', 'to' => 'completed'], $oldChanges['status']);
        $this->assertNull($oldChanges['operation']['from']['flight_no']);
        $this->assertNull($oldChanges['operation']['to']['flight_no']);
        $this->assertNull($oldChanges['operation']['from']['meeting_point']);
        $this->assertNull($oldChanges['operation']['to']['greeter_note']);
        $this->assertSame('Sabah', $oldChanges['operation']['from']['operation_group']);
        $this->assertSame('Akşam', $oldChanges['operation']['to']['operation_group']);
        $this->assertSame(['from' => 90, 'to' => 100], $oldChanges['price']);
        $this->assertSame($actor->id, (int) $events[$oldEventId]->actor_id);
        $this->assertSame('Ayşe Yılmaz', $recentChanges['customer_name']['from']);
    }

    public function test_tenant_defaults_to_twelve_months_and_anonymizes_expired_passenger_data(): void
    {
        $this->assertSame(12, (int) $this->tenant->fresh()->data_retention_months);
        $old = $this->job('completed', 13);

        $this->artisan('privacy:anonymize')->assertSuccessful();

        $this->assertSame('Anonim', $this->inTenant(fn () => Job::find($old->id)->customer_name));
    }

    public function test_company_admin_sets_retention_and_sees_warning_when_unset(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin, 'mobile');

        $this->getJson('/api/v1/company/settings')->assertOk()->assertJsonPath('data.data_retention_months', 12)->assertJsonCount(0, 'data.warnings');
        $this->putJson('/api/v1/company/settings', ['data_retention_months' => 24])->assertOk()->assertJsonPath('data.data_retention_months', 24)->assertJsonCount(0, 'data.warnings');
        $this->assertSame(24, $this->tenant->fresh()->data_retention_months);
        $this->putJson('/api/v1/company/settings', ['data_retention_months' => null])->assertStatus(422);
        $this->putJson('/api/v1/company/settings', ['data_retention_months' => 0])->assertStatus(422);
    }

    public function test_operator_cannot_change_retention(): void
    {
        $this->actingAsTenantUser($this->makeUser('operator'), 'mobile')->putJson('/api/v1/company/settings', ['data_retention_months' => 1])->assertStatus(403);
    }

    public function test_report_email_is_logged_as_personal_data_access(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'rapor@firma.test']);
        $admin = $this->makeUser('company_admin');
        $job = $this->job('completed', 0);
        $date = $this->inTenant(fn () => Job::find($job->id)->pickup_at->timezone('Europe/Istanbul')->toDateString());

        $this->actingAsTenantUser($admin, 'mobile')->postJson('/api/v1/reports/daily/email', ['date' => $date, 'email' => 'muhasebe@firma.test'])->assertOk();

        $log = $this->inTenant(fn () => DB::table('personal_data_access_logs')->first());
        $this->assertSame('report_email', $log->action);
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertSame(1, (int) $log->record_count);
    }

    public function test_access_log_retention_report_is_aggregate_only_and_read_only(): void
    {
        $this->inTenant(function (): void {
            DB::table('personal_data_access_logs')->insert([
                [
                    'user_id' => null,
                    'action' => 'privacy_anonymize_jobs',
                    'detail' => 'PRIVATE_DETAIL_SHOULD_NOT_APPEAR',
                    'record_count' => 2,
                    'ip' => '203.0.113.77',
                    'created_at' => now('UTC')->subYears(4),
                ],
                [
                    'user_id' => null,
                    'action' => 'crm_document_list',
                    'detail' => 'PRIVATE_DETAIL_SHOULD_NOT_APPEAR',
                    'record_count' => 3,
                    'ip' => '203.0.113.78',
                    'created_at' => now('UTC')->subMonths(18),
                ],
                [
                    'user_id' => null,
                    'action' => 'crm_document_delete',
                    'detail' => 'PRIVATE_DETAIL_SHOULD_NOT_APPEAR',
                    'record_count' => 1,
                    'ip' => '203.0.113.80',
                    'created_at' => now('UTC')->subYears(4),
                ],
            ]);
        });

        $central = config('tenancy.database.central_connection');
        DB::connection($central)->table('platform_data_access_logs')->insert([
            'platform_user_id' => null,
            'action' => 'platform_tenant_list',
            'detail' => 'PRIVATE_DETAIL_SHOULD_NOT_APPEAR',
            'record_count' => 1,
            'ip' => '203.0.113.79',
            'created_at' => now('UTC')->subYears(2),
        ]);

        $this->assertSame(0, Artisan::call('privacy:access-log-retention-report'));
        $output = Artisan::output();

        $this->assertStringContainsString('privacy_anonymize_jobs', $output);
        $this->assertStringContainsString('crm_document_list', $output);
        $this->assertStringContainsString('platform_tenant_list', $output);
        $this->assertStringContainsString('>12 months', $output);
        $this->assertStringContainsString('>3 years', $output);
        $this->assertStringContainsString('destruction_record', $output);
        $this->assertStringContainsString('En az 3 yıl', $output);
        $this->assertStringContainsString('access_event_policy_pending', $output);
        $this->assertStringContainsString('İmha kayıtları en az 3 yıl korunur', $output);
        $this->assertStringContainsString('Bu rapor hiçbir kaydı silmez', $output);
        $this->assertStringNotContainsString('PRIVATE_DETAIL_SHOULD_NOT_APPEAR', $output);
        $this->assertStringNotContainsString('203.0.113.77', $output);
        $this->assertStringNotContainsString('203.0.113.78', $output);
        $this->assertStringNotContainsString('203.0.113.79', $output);

        $this->assertSame(3, $this->inTenant(fn () => DB::table('personal_data_access_logs')->count()));
        $this->assertSame(1, DB::connection($central)->table('platform_data_access_logs')->count());
    }

}
