<?php

namespace Tests\\Feature;

use App\\Models\\Driver;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TenantTestCase;

class UserAndDriverSensitiveFieldsTest extends TenantTestCase
{
    public function test_user_phone_and_legacy_driver_license_are_encrypted_at_rest(): void
    {
        $phone = '+90 532 111 22 33';
        $license = 'TR-DRIVER-LICENSE-90817';
        $user = $this->makeUser('operator', ['phone' => $phone]);
        $driverUser = $this->makeUser('driver');
        $driver = $this->inTenant(fn () => Driver::where('user_id', $driverUser->id)->firstOrFail());
        $this->inTenant(fn () => $driver->update(['license_no' => $license]));

        $storedPhone = $this->inTenant(fn () => DB::table('users')->where('id', $user->id)->value('phone'));
        $storedLicense = $this->inTenant(fn () => DB::table('drivers')->where('id', $driver->id)->value('license_no'));

        $this->assertNotSame($phone, $storedPhone);
        $this->assertNotSame($license, $storedLicense);
        $this->assertSame($phone, Crypt::decryptString($storedPhone));
        $this->assertSame($license, Crypt::decryptString($storedLicense));
        $this->assertSame($phone, $this->inTenant(fn () => $user->fresh()->phone));
        $this->assertSame($license, $this->inTenant(fn () => $driver->fresh()->license_no));
    }

    public function test_existing_plaintext_user_phone_and_driver_license_are_backfilled(): void
    {
        $phone = '+90 555 222 33 44';
        $license = 'LEGACY-LIC-123456';
        $user = $this->makeUser('operator');
        $driverUser = $this->makeUser('driver');
        $driver = $this->inTenant(fn () => Driver::where('user_id', $driverUser->id)->firstOrFail());

        $this->inTenant(function () use ($user, $driver, $phone, $license): void {
            DB::table('users')->where('id', $user->id)->update(['phone' => $phone]);
            DB::table('drivers')->where('id', $driver->id)->update(['license_no' => $license]);

            $migration = require database_path('migrations/tenant/2026_12_06_000040_encrypt_user_and_driver_fields.php');
            $migration->up();
        });

        $storedPhone = $this->inTenant(fn () => DB::table('users')->where('id', $user->id)->value('phone'));
        $storedLicense = $this->inTenant(fn () => DB::table('drivers')->where('id', $driver->id)->value('license_no'));

        $this->assertNotSame($phone, $storedPhone);
        $this->assertNotSame($license, $storedLicense);
        $this->assertSame($phone, $this->inTenant(fn () => $user->fresh()->phone));
        $this->assertSame($license, $this->inTenant(fn () => $driver->fresh()->license_no));
    }
}
