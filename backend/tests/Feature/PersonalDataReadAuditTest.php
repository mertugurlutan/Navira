<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
    public function test_google_places_lookups_are_audited_without_search_terms_or_place_ids(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin);
        config(['services.google_places.key' => 'test-google-places-api-key']);

        Http::fake([
            'https://places.googleapis.com/v1/places:autocomplete' => Http::response([
                'suggestions' => [[
                    'placePrediction' => [
                        'placeId' => 'ChIJabcde12345',
                        'text' => ['text' => 'Atatürk Havalimanı'],
                    ],
                ]],
            ], 200),
            'https://places.googleapis.com/v1/places/*' => Http::response([
                'formattedAddress' => 'Atatürk Havalimanı, İstanbul',
                'location' => ['latitude' => 41.261, 'longitude' => 28.741],
            ], 200),
        ]);

        $this->getJson('/api/v1/places/autocomplete?q=Atat%C3%BCrk+Havaliman%C4%B1&session_token=session_token_12345')->assertOk();
        $this->getJson('/api/v1/places/details/ChIJabcde12345?session_token=session_token_12345')->assertOk();

        $logs = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->whereIn('action', ['google_places_autocomplete_lookup', 'google_places_details_lookup'])
            ->orderBy('action')
            ->get());

        $this->assertCount(2, $logs);
        foreach ($logs as $log) {
            $this->assertSame($admin->id, (int) $log->user_id);
            $this->assertSame('provider:google_places', $log->detail);
            $this->assertSame(1, (int) $log->record_count);
        }

        $serialized = json_encode($logs);
        $this->assertStringNotContainsString('Atatürk', $serialized);
        $this->assertStringNotContainsString('ChIJabcde12345', $serialized);
    }

    public function test_document_listing_workspace_exports_and_receipt_downloads_are_audited(): void
    {
        $admin = $this->makeUser('company_admin');
        $vehicle = $this->makeVehicle();
        $this->actingAsTenantUser($admin);

        $documentId = $this->inTenant(fn () => DB::table('crm_documents')->insertGetId([
            'entity' => 'vehicles',
            'entity_id' => $vehicle->id,
            'title' => 'Audit ruhsat',
            'path' => 'crm/documents/audit-proof.pdf',
            'filename' => 'audit-proof.pdf',
            'mime' => 'application/pdf',
            'size' => 12,
            'expires_on' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        $this->getJson('/api/v1/crm/documents?entity=vehicles&entity_id='.$vehicle->id)->assertOk();

        $receiptPath = 'tenant/'.$this->tenant->id.'/vehicle-expenses/audit-receipt.pdf';
        $expenseId = $this->inTenant(function () use ($receiptPath, $vehicle, $admin): int {
            \\Illuminate\\Support\\Facades\\Storage::disk('local')->put($receiptPath, 'audit receipt');

            return DB::table('vehicle_expenses')->insertGetId([
                'vehicle_id' => $vehicle->id,
                'created_by' => $admin->id,
                'type' => 'maintenance',
                'category' => 'audit',
                'description' => null,
                'amount' => 100,
                'liters' => null,
                'odometer_km' => null,
                'distance_since_previous_km' => null,
                'consumption_l_per_100km' => null,
                'occurred_at' => now(),
                'receipt_path' => $receiptPath,
                'receipt_name' => 'audit-receipt.pdf',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
        $this->get('/api/v1/vehicle-expenses/'.$expenseId.'/receipt')->assertOk();

        $date = now('Europe/Istanbul')->toDateString();
        $this->get('/api/v1/workspace/export/operations?from='.$date.'&to='.$date)->assertOk();

        $logs = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->whereIn('action', ['crm_document_list', 'vehicle_expense_receipt_download', 'workspace_export'])
            ->orderBy('action')
            ->get());

        $this->assertCount(3, $logs);
        $documentLog = $logs->firstWhere('action', 'crm_document_list');
        $this->assertSame($admin->id, (int) $documentLog->user_id);
        $this->assertSame('entity:vehicles;entity_id:'.$vehicle->id, $documentLog->detail);
        $this->assertSame(1, (int) $documentLog->record_count);

        $receiptLog = $logs->firstWhere('action', 'vehicle_expense_receipt_download');
        $this->assertSame($admin->id, (int) $receiptLog->user_id);
        $this->assertSame('expense_id:'.$expenseId, $receiptLog->detail);
        $this->assertSame(1, (int) $receiptLog->record_count);

        $exportLog = $logs->firstWhere('action', 'workspace_export');
        $this->assertSame($admin->id, (int) $exportLog->user_id);
        $this->assertStringStartsWith('kind:operations;from:'.$date.';to:'.$date, $exportLog->detail);
        $this->assertSame(0, (int) $exportLog->record_count);
        $this->assertStringNotContainsString('audit receipt', json_encode($logs));

        $this->inTenant(fn () => \\Illuminate\\Support\\Facades\\Storage::disk('local')->delete($receiptPath));
    }

}
