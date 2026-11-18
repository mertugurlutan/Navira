<?php

namespace Tests\Feature;

use App\Models\Job;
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
            'customer_name' => 'Ayşe Yılmaz', 'customer_phone' => '+905551112233', 'flight_no' => 'TK1', 'notes' => 'VIP', 'price' => 100,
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
        $this->assertNull($rows[$old->id]->notes);
        $this->assertNotNull($rows[$old->id]->anonymized_at);
        $this->assertEquals(100.0, (float) $rows[$old->id]->price, 'financial data is kept');
        $this->assertSame('Ayşe Yılmaz', $rows[$recent->id]->customer_name);
        $this->assertSame('Ayşe Yılmaz', $rows[$openOld->id]->customer_name, 'open jobs are never anonymized');
    }

    public function test_firm_without_retention_is_skipped(): void
    {
        $old = $this->job('completed', 60);

        $this->artisan('privacy:anonymize')->expectsOutputToContain('saklama süresi tanımlı değil')->assertSuccessful();
        $this->assertSame('Ayşe Yılmaz', $this->inTenant(fn () => Job::find($old->id)->customer_name));
    }

    public function test_company_admin_sets_retention_and_sees_warning_when_unset(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin, 'mobile');

        $this->getJson('/api/v1/company/settings')->assertOk()->assertJsonPath('data.data_retention_months', null)->assertJsonCount(1, 'data.warnings');
        $this->putJson('/api/v1/company/settings', ['data_retention_months' => 24])->assertOk()->assertJsonPath('data.data_retention_months', 24)->assertJsonCount(0, 'data.warnings');
        $this->assertSame(24, $this->tenant->fresh()->data_retention_months);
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
}
