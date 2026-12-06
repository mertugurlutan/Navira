<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class WebCrmTest extends TenantTestCase
{
    public function test_catalog_crud_validation_reference_integrity_and_activity(): void
    {
        $admin = $this->makeUser('company_admin');
        $this->actingAsTenantUser($admin);
        $country = $this->postJson('/api/v1/crm/records/countries', ['name' => 'Türkiye', 'code' => 'TR'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/crm/records/countries', ['name' => 'Tekrar', 'code' => 'TR'])->assertUnprocessable();
        $city = $this->postJson('/api/v1/crm/records/cities', ['name' => 'Antalya', 'code' => '07', 'country_id' => $country])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/crm/records/cities', ['name' => 'Hatalı', 'code' => '34', 'country_id' => $city])->assertUnprocessable();
        $this->deleteJson('/api/v1/crm/records/countries/'.$country)->assertStatus(409);
        $this->putJson('/api/v1/crm/records/countries/'.$country, ['name' => 'Türkiye', 'code' => 'TR', 'is_active' => false])->assertOk();
        $this->getJson('/api/v1/crm/records/countries?active=0&q=TR')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/crm/records/countries?active=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/crm/activity')->assertOk()->assertJsonPath('meta.total', 3);
        $this->deleteJson('/api/v1/crm/records/cities/'.$city)->assertOk();
        $this->deleteJson('/api/v1/crm/records/countries/'.$country)->assertOk();
    }

    public function test_tenant_isolation_and_roles_cover_records_profiles_and_logs(): void
    {
        $admin = $this->makeUser('company_admin');
        $operator = $this->makeUser('operator');
        $driver = $this->makeUser('driver');
        $id = $this->actingAsTenantUser($admin)->postJson('/api/v1/crm/records/accounts', ['name' => 'Özel cari', 'code' => 'C001'])->assertCreated()->json('data.id');
        $this->actingAsTenantUser($operator)->getJson('/api/v1/crm/records/accounts')->assertForbidden();
        $this->getJson('/api/v1/crm/activity')->assertForbidden();
        $this->postJson('/api/v1/crm/records/regions', ['name' => 'Bölge', 'code' => 'B01'])->assertForbidden();
        $this->getJson('/api/v1/crm/records/regions')->assertOk();
        $this->actingAsTenantUser($driver, 'mobile')->getJson('/api/v1/crm/schema')->assertForbidden();
        $this->getJson('/api/v1/crm/records/regions')->assertForbidden();
        $second = $this->createTenant();
        $other = $this->makeUser('company_admin', [], $second);
        $this->actingAsTenantUser($other, 'web', $second)->getJson('/api/v1/crm/records/accounts')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson('/api/v1/crm/records/accounts/'.$id, ['name' => 'Başka firma', 'code' => 'C001'])->assertNotFound();
        $this->getJson('/api/v1/crm/activity')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_locations_share_transfer_addresses_and_validate_coordinates(): void
    {
        $this->actingAsTenantUser($this->makeUser('company_admin'));
        $place = ['name' => 'Terminal 1', 'address' => 'Antalya Havalimanı', 'lat' => 36.9, 'lng' => 30.8, 'type' => 'meeting'];
        $id = $this->postJson('/api/v1/crm/records/meeting-points', $place)->assertCreated()->json('data.id');
        $this->getJson('/api/v1/places?q=Terminal')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/crm/records/locations')->assertOk()->assertJsonPath('data.0.type', 'meeting');
        $this->getJson('/api/v1/crm/records/meeting-points')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson('/api/v1/crm/records/locations/'.$id, array_merge($place, ['lat' => 91]))->assertUnprocessable();
        $this->putJson('/api/v1/crm/records/locations/'.$id, array_merge($place, ['type' => 'hotel']))->assertOk();
        $this->getJson('/api/v1/crm/records/meeting-points')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/crm/records/meeting-points/'.$id)->assertNotFound();
        $this->deleteJson('/api/v1/crm/records/locations/'.$id)->assertOk();
        $this->getJson('/api/v1/places')->assertJsonCount(0, 'data');
        $this->assertSame(0, $this->inTenant(fn () => DB::table('crm_profiles')->count()));
    }

    public function test_profiles_remain_web_only_and_reject_invalid_relationships(): void
    {
        $admin = $this->makeUser('company_admin');
        $vehicle = $this->makeVehicle();
        $this->actingAsTenantUser($admin);
        $account = $this->postJson('/api/v1/crm/records/accounts', ['name' => 'Tedarikçi', 'code' => 'C01'])->json('data.id');
        $this->putJson('/api/v1/crm/profiles/vehicles/'.$vehicle->id, ['account_id' => $account, 'inspection_until' => '2027-12-01', 'year' => 2025])->assertOk();
        $this->getJson('/api/v1/crm/profiles/vehicles/'.$vehicle->id)->assertOk()->assertJsonPath('data.year', 2025);
        $this->deleteJson('/api/v1/crm/records/accounts/'.$account)->assertStatus(409);
        $this->getJson('/api/v1/vehicles')->assertOk()->assertJsonMissingPath('data.0.account_id');
        $this->putJson('/api/v1/crm/profiles/vehicles/'.$vehicle->id, ['year' => 1700])->assertUnprocessable();
        $this->getJson('/api/v1/crm/profiles/users/1')->assertNotFound();
        $this->actingAsTenantUser($this->makeUser('operator'))->getJson('/api/v1/crm/profiles/vehicles/'.$vehicle->id)->assertForbidden();
    }

    public function test_driver_profile_reads_are_recorded_as_sensitive_personal_data_access(): void
    {
        $admin = $this->makeUser('company_admin');
        [, $driver] = $this->makeReadyDriver();
        $this->actingAsTenantUser($admin);
        $this->putJson('/api/v1/crm/profiles/drivers/'.$driver->id, [
            'identity_no' => '10000000146',
            'license_no' => 'LIC-12345',
            'iban' => 'TR000000000000000000000000',
        ])->assertOk();

        $this->getJson('/api/v1/crm/profiles/drivers/'.$driver->id)
            ->assertOk()
            ->assertJsonPath('data.identity_no', '10000000146');

        $log = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->where('action', 'crm_driver_profile_view')->first());
        $this->assertNotNull($log);
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertSame('driver_id:'.$driver->id, $log->detail);
        $this->assertSame(1, (int) $log->record_count);
    }

    public function test_account_and_vehicle_profile_reads_are_recorded_without_personal_values(): void
    {
        $admin = $this->makeUser('company_admin');
        $vehicle = $this->makeVehicle();
        $this->actingAsTenantUser($admin);
        $this->postJson('/api/v1/crm/records/accounts', [
            'name' => 'Sensitive account',
            'code' => 'AUDIT-01',
            'iban' => 'TR000000000000000000000000',
            'tax_number' => '1234567890',
        ])->assertCreated();
        $this->putJson('/api/v1/crm/profiles/vehicles/'.$vehicle->id, [
            'chassis_no' => 'PRIVATE-CHASSIS',
        ])->assertOk();

        $this->getJson('/api/v1/crm/records/accounts')->assertOk();
        $this->getJson('/api/v1/crm/profiles/vehicles/'.$vehicle->id)->assertOk();

        $logs = $this->inTenant(fn () => DB::table('personal_data_access_logs')
            ->whereIn('action', ['crm_account_list', 'crm_vehicle_profile_view'])
            ->orderBy('action')
            ->get());
        $this->assertCount(2, $logs);
        $accountLog = $logs->firstWhere('action', 'crm_account_list');
        $this->assertSame($admin->id, (int) $accountLog->user_id);
        $this->assertSame('scope:accounts', $accountLog->detail);
        $this->assertSame(1, (int) $accountLog->record_count);
        $vehicleLog = $logs->firstWhere('action', 'crm_vehicle_profile_view');
        $this->assertSame($admin->id, (int) $vehicleLog->user_id);
        $this->assertSame('vehicle_id:'.$vehicle->id, $vehicleLog->detail);
        $this->assertSame(1, (int) $vehicleLog->record_count);
        $this->assertStringNotContainsString('PRIVATE-CHASSIS', json_encode($logs));
        $this->assertStringNotContainsString('1234567890', json_encode($logs));
    }

    public function test_pagination_geographic_consistency_and_unknown_resources(): void
    {
        $this->actingAsTenantUser($this->makeUser('company_admin'));
        $a = $this->postJson('/api/v1/crm/records/countries', ['name'=>'Türkiye','code'=>'TR'])->json('data.id');
        $b = $this->postJson('/api/v1/crm/records/countries', ['name'=>'Almanya','code'=>'DE'])->json('data.id');
        $city = $this->postJson('/api/v1/crm/records/cities', ['name'=>'Antalya','code'=>'07','country_id'=>$a])->json('data.id');
        $this->getJson('/api/v1/crm/records/countries?per_page=1&page=2')->assertOk()->assertJsonPath('meta.total',2)->assertJsonPath('meta.last_page',2)->assertJsonCount(1,'data');
        $this->postJson('/api/v1/crm/records/locations', ['name'=>'Test','address'=>'Adres','lat'=>36,'lng'=>30,'country_id'=>$b,'city_id'=>$city])->assertUnprocessable();
        $this->getJson('/api/v1/crm/records/users')->assertNotFound();
        $this->postJson('/api/v1/crm/records/users', [])->assertNotFound();
    }
}
