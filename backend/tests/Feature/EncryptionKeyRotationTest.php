<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Support\AdminDatabase;
use App\Support\CrmSensitiveData;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class EncryptionKeyRotationTest extends TenantTestCase
{
    private function useKeys(string $current, array $previous = []): void
    {
        config([
            'app.key' => 'base64:'.base64_encode($current),
            'app.previous_keys' => array_map(fn (string $key) => 'base64:'.base64_encode($key), $previous),
        ]);

        Crypt::swap((new Encrypter($current, 'AES-256-CBC'))->previousKeys($previous));
    }

    public function test_rotation_reencrypts_central_and_tenant_secrets_and_supports_dry_run(): void
    {
        $oldKey = random_bytes(32);
        $newKey = random_bytes(32);
        $this->useKeys($oldKey);

        $user = $this->makeUser('company_admin', ['phone' => '+905551112233']);
        $driverUser = $this->makeUser('driver');
        $driver = $this->inTenant(fn () => Driver::where('user_id', $driverUser->id)->firstOrFail());
        $this->inTenant(function () use ($driver): void {
            $driver->license_no = 'LIC-ROTATE-123';
            $driver->save();
        });

        $recordDetails = CrmSensitiveData::encrypt('resources', 'accounts', ['phone' => '+905551234567']);
        $profileDetails = CrmSensitiveData::encrypt('profiles', 'drivers', ['identity_no' => 'ID-ROTATE-123']);
        $this->inTenant(function () use ($recordDetails, $profileDetails, $driver): void {
            DB::table('crm_records')->insert([
                'kind' => 'accounts',
                'name' => 'Rotation Fixture',
                'code' => 'KEY-ROTATION',
                'is_active' => true,
                'details' => json_encode($recordDetails, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('crm_profiles')->insert([
                'entity' => 'drivers',
                'entity_id' => $driver->id,
                'details' => json_encode($profileDetails, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $central = AdminDatabase::connection() ?: (string) config('tenancy.database.central_connection');
        $totpCipher = Crypt::encryptString('TOTP-ROTATION-SECRET');
        $signatureCipher = Crypt::encryptString('INTEGRATION-ROTATION-SECRET');
        DB::connection($central)->table('platform_users')->insert([
            'username' => 'keyrotationadmin',
            'name' => 'Key Rotation Admin',
            'password' => password_hash('rotation-test-password', PASSWORD_BCRYPT),
            'is_active' => true,
            'totp_secret' => $totpCipher,
            'totp_recovery_codes' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::connection($central)->table('integration_api_tokens')->insert([
            'tenant_id' => $this->tenant->id,
            'label' => 'Key rotation fixture',
            'token_hash' => hash('sha256', 'key-rotation-token'),
            'created_by_user_id' => $user->id,
            'signature_secret' => $signatureCipher,
            'is_active' => true,
            'expires_at' => now()->addYear(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $oldPhoneCipher = $this->inTenant(fn () => DB::table('users')->where('id', $user->id)->value('phone'));
        $oldTotpCipher = $this->inTenant(fn () => DB::table('users')->where('id', $user->id)->value('totp_secret'));
        $this->assertNotEmpty($oldTotpCipher);
        $this->useKeys($newKey, [$oldKey]);

        $this->artisan('app:rotate-encryption-key', ['--dry-run' => true])->assertExitCode(0);
        $this->assertSame($oldPhoneCipher, $this->inTenant(fn () => DB::table('users')->where('id', $user->id)->value('phone')));
        $this->assertSame($oldTotpCipher, $this->inTenant(fn () => DB::table('users')->where('id', $user->id)->value('totp_secret')));

        $exitCode = \Illuminate\Support\Facades\Artisan::call('app:rotate-encryption-key');
        $this->assertSame(0, $exitCode, \Illuminate\Support\Facades\Artisan::output());

        // Prove all data decrypts with the new key alone; previous keys are no longer needed for these rows.
        $this->useKeys($newKey);
        $this->assertSame($this->staffTotpSecret, Crypt::decryptString(
            (string) $this->inTenant(fn () => DB::table('users')->where('id', $user->id)->value('totp_secret'))
        ));
        $this->assertSame('+905551112233', Crypt::decryptString(
            (string) $this->inTenant(fn () => DB::table('users')->where('id', $user->id)->value('phone'))
        ));
        $this->assertSame('LIC-ROTATE-123', Crypt::decryptString(
            (string) $this->inTenant(fn () => DB::table('drivers')->where('id', $driver->id)->value('license_no'))
        ));

        $record = $this->inTenant(fn () => DB::table('crm_records')->where('code', 'KEY-ROTATION')->value('details'));
        $profile = $this->inTenant(fn () => DB::table('crm_profiles')->where('entity_id', $driver->id)->value('details'));
        $this->assertSame('+905551234567', CrmSensitiveData::decrypt('resources', 'accounts', json_decode($record, true, 512, JSON_THROW_ON_ERROR))['phone']);
        $this->assertSame('ID-ROTATE-123', CrmSensitiveData::decrypt('profiles', 'drivers', json_decode($profile, true, 512, JSON_THROW_ON_ERROR))['identity_no']);

        $this->assertSame('TOTP-ROTATION-SECRET', Crypt::decryptString(
            (string) DB::connection($central)->table('platform_users')->where('username', 'keyrotationadmin')->value('totp_secret')
        ));
        $this->assertSame('INTEGRATION-ROTATION-SECRET', Crypt::decryptString(
            (string) DB::connection($central)->table('integration_api_tokens')->where('label', 'Key rotation fixture')->value('signature_secret')
        ));
    }

    public function test_rotation_refuses_to_run_without_a_previous_key(): void
    {
        $this->useKeys(random_bytes(32));

        $this->artisan('app:rotate-encryption-key')->assertExitCode(1);
    }
}
