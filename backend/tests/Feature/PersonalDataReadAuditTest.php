<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class PersonalDataReadAuditTest extends TenantTestCase
{
    public function test_driver_and_company_user_lists_are_audited_without_field_values(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->makeReadyDriver();

        $this->actingAsTenantUser($admin);
        $this->getJson('/api/v1/drivers')->assertOk();
        $this->getJson('/api/v1/company/users')->assertOk();

        $logs = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->whereIn('action', ['driver_list', 'company_user_list'])
            ->orderBy('action')
            ->get());

        $this->assertCount(2, $logs);
        $driverLog = $logs->firstWhere('action', 'driver_list');
        $this->assertSame($admin->id, (int) $driverLog->user_id);
        $this->assertSame('scope:api/v1/drivers', $driverLog->detail);
        $this->assertSame(1, (int) $driverLog->record_count);

        $userLog = $logs->firstWhere('action', 'company_user_list');
        $this->assertSame($admin->id, (int) $userLog->user_id);
        $this->assertSame('scope:api/v1/company/users', $userLog->detail);
        $this->assertGreaterThanOrEqual(2, (int) $userLog->record_count);

        $this->assertStringNotContainsString('phone', json_encode($logs));
    }

    public function test_non_account_crm_catalog_reads_are_audited(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin);

        $this->postJson('/api/v1/crm/records/countries', [
            'name' => 'Türkiye',
            'code' => 'TR',
        ])->assertCreated();

        $this->getJson('/api/v1/crm/records/countries')->assertOk();

        $log = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->where('action', 'crm_record_list')
            ->first());

        $this->assertNotNull($log);
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertSame('scope:countries', $log->detail);
        $this->assertSame(1, (int) $log->record_count);
    }

    public function test_vehicle_expense_list_and_period_report_record_actual_totals(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin);

        $this->getJson('/api/v1/vehicle-expenses')->assertOk();
        $date = now('Europe/Istanbul')->toDateString();
        $this->getJson('/api/v1/reports/period?period=daily&date='.$date)->assertOk();

        $logs = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->whereIn('action', ['vehicle_expense_list', 'period_report_view'])
            ->orderBy('action')
            ->get());

        $this->assertCount(2, $logs);
        $expenseLog = $logs->firstWhere('action', 'vehicle_expense_list');
        $this->assertSame(0, (int) $expenseLog->record_count);
        $reportLog = $logs->firstWhere('action', 'period_report_view');
        $this->assertSame($admin->id, (int) $reportLog->user_id);
        $this->assertGreaterThanOrEqual(0, (int) $reportLog->record_count);
    }


    public function test_additional_sensitive_lists_and_workspace_plan_reads_are_audited(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin);

        $this->getJson('/api/v1/vehicles')->assertOk();
        $this->getJson('/api/v1/places')->assertOk();
        $date = now('Europe/Istanbul')->toDateString();
        $this->getJson('/api/v1/workspace/plan?from='.$date.'&to='.$date)->assertOk();

        $logs = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->whereIn('action', ['vehicle_list', 'saved_place_list', 'operation_plan_view'])
            ->orderBy('action')
            ->get());

        $this->assertCount(3, $logs);
        foreach ($logs as $log) {
            $this->assertSame($admin->id, (int) $log->user_id);
            $this->assertGreaterThanOrEqual(0, (int) $log->record_count);
        }
        $planLog = $logs->firstWhere('action', 'operation_plan_view');
        $this->assertSame(1, (int) $planLog->record_count);
    }

    public function test_remaining_crm_admin_read_endpoints_are_audited(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin);

        $this->getJson('/api/v1/crm/announcements')->assertOk();
        $this->getJson('/api/v1/crm/activity')->assertOk();
        $this->getJson('/api/v1/crm/schema')->assertOk();

        $logs = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->whereIn('action', ['crm_announcement_list', 'crm_activity_list', 'crm_schema_view'])
            ->orderBy('action')
            ->get());

        $this->assertCount(3, $logs);
        foreach ($logs as $log) {
            $this->assertSame($admin->id, (int) $log->user_id);
            $this->assertGreaterThanOrEqual(0, (int) $log->record_count);
            $this->assertStringNotContainsString('password', (string) $log->detail);
        }
    }
    public function test_company_settings_read_is_audited(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin);

        $this->getJson('/api/v1/company/settings')->assertOk();

        $log = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->where('action', 'company_settings_view')
            ->first());

        $this->assertNotNull($log);
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertSame('scope:api/v1/company/settings', $log->detail);
        $this->assertSame(1, (int) $log->record_count);
    }
}
