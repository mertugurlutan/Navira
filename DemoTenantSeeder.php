<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

// Yalnızca geliştirme için: iki demo firma ve kullanıcıları (şifre 1234). Canlıda kullanma.
class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        $firms = [
            'akdeniz' => ['Akdeniz VIP Transfer', [['operasyon', 'Operasyon', 'operator'], ['emre', 'Emre Kaya', 'driver'], ['selim', 'Selim Aydın', 'driver']]],
            'lara' => ['Lara Transfer', [['operasyon', 'Operasyon', 'operator'], ['can', 'Can Yıldız', 'driver']]],
        ];

        foreach ($firms as $code => [$name, $users]) {
            // create(): firma veritabanını açar ve tenant migration'larını çalıştırır
            $tenant = Tenant::find($code) ?? Tenant::create(['id' => $code, 'name' => $name, 'status' => 'active']);

            $tenant->run(function () use ($users) {
                foreach ($users as [$username, $name, $role]) {
                    $user = User::firstOrCreate(
                        ['username' => $username],
                        ['name' => $name, 'role' => $role, 'password' => '1234', 'is_active' => true]
                    );
                    if ($role === 'driver') {
                        Driver::firstOrCreate(['user_id' => $user->id]);
                    }
                }
            });
        }
    }
}
