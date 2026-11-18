<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use RuntimeException;

// Yalnızca geliştirme için iki demo firma (parola: demo1234). Canlıda çalışmayı reddeder.
class DemoTenantSeeder extends Seeder
{
    public const PASSWORD = 'demo1234';

    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoTenantSeeder yalnız local/testing ortamında çalışır.');
        }

        $firms = [
            'akdeniz' => ['Akdeniz VIP Transfer', [
                ['yonetici', 'Firma Yöneticisi', 'company_admin'],
                ['operasyon', 'Operasyon', 'operator'],
                ['emre', 'Emre Kaya', 'driver', '07 AKD 101'],
                ['selim', 'Selim Aydın', 'driver', '07 AKD 102'],
            ]],
            'lara' => ['Lara Transfer', [
                ['yonetici', 'Firma Yöneticisi', 'company_admin'],
                ['operasyon', 'Operasyon', 'operator'],
                ['can', 'Can Yıldız', 'driver', '07 LRA 201'],
            ]],
        ];

        foreach ($firms as $code => [$name, $users]) {
            // create(): firma veritabanını açar ve tenant migration'larını çalıştırır
            $tenant = Tenant::find($code) ?? \App\Support\AdminDatabase::run(fn () => Tenant::create(['id' => $code, 'name' => $name, 'status' => 'active']));

            $tenant->run(function () use ($users) {
                foreach ($users as $row) {
                    [$username, $name, $role] = $row;
                    $user = User::firstOrCreate(
                        ['username' => $username],
                        ['name' => $name, 'role' => $role, 'password' => self::PASSWORD, 'is_active' => true]
                    );
                    if ($role === 'driver') {
                        $vehicle = Vehicle::firstOrCreate(['plate' => $row[3]], ['brand' => 'Mercedes', 'model' => 'Vito', 'capacity' => 7, 'is_active' => true]);
                        Driver::firstOrCreate(['user_id' => $user->id], ['current_vehicle_id' => $vehicle->id]);
                    }
                }
            });
        }
    }
}
