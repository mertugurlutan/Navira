<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\Job;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

// Geliştirme firmaları ve ayrı demo firması. Canlıda ayrıca InstallDemoTenantCommand kullanılır.
class DemoTenantSeeder extends Seeder
{
    private ?string $generatedPassword = null;

    /** A demo password is generated per install unless explicitly supplied outside source control. */
    public function seedPassword(): string
    {
        return $this->generatedPassword ??= (string) (env('DEMO_SEED_PASSWORD') ?: Str::random(48));
    }
    public const DEMO_TENANT = 'demo';
    public const DEMO_USERS = [
        ['demo', 'Demo Kullanıcısı', 'company_admin'],
        ['operasyon', 'Demo Operasyon', 'operator'],
        ['sofor1', 'Demo Şoför 1', 'driver', '07 DEM 01'],
        ['sofor2', 'Demo Şoför 2', 'driver', '07 DEM 02'],
    ];

    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoTenantSeeder yalnız local/testing ortamında çalışır.');
        }

        $this->seedFirm(self::DEMO_TENANT, 'Navira Demo', self::DEMO_USERS, true);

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
            $this->seedFirm($code, $name, $users);
        }

        $this->command?->info('Demo hesaplarının parolası: '.$this->seedPassword());
        $this->command?->warn('Bu parolayı güvenli bir yerde saklayın; yeniden seed işlemi parolayı değiştirebilir.');
        $this->command?->warn('Firma yöneticisi ve operatör hesaplarında giriş öncesi TOTP kurulumu zorunludur.');
        $this->command?->line('Örnek: php artisan tenant:2fa:setup demo demo');
        $this->command?->line('Örnek: php artisan tenant:2fa:setup demo operasyon');
    }

    public function seedFirm(string $code, string $name, array $users, bool $withSampleJobs = false): void
    {
        // create(): firma veritabanını açar ve tenant migration'larını çalıştırır
        $tenant = Tenant::find($code) ?? \App\Support\AdminDatabase::run(fn () => Tenant::create([
                'id' => $code, 'name' => $name, 'status' => 'active', 'plan' => 'basic',
                'max_drivers' => 10, 'max_users' => 20, 'timezone' => 'Europe/Istanbul',
            ]));

        $password = $this->seedPassword();
        $tenant->run(function () use ($users, $withSampleJobs, $password) {
                $drivers = [];
                foreach ($users as $row) {
                    [$username, $name, $role] = $row;
                    // Keep local demo credentials deterministic when the seeder is rerun.
                    $user = User::updateOrCreate(
                        ['username' => $username],
                        ['name' => $name, 'role' => $role, 'password' => $password, 'is_active' => true]
                    );
                    if ($role === 'driver') {
                        $vehicle = Vehicle::firstOrCreate(['plate' => $row[3]], ['brand' => 'Mercedes', 'model' => 'Vito', 'capacity' => 7, 'is_active' => true]);
                        $drivers[] = Driver::firstOrCreate(['user_id' => $user->id], ['current_vehicle_id' => $vehicle->id, 'status' => 'available']);
                    }
                }

                if ($withSampleJobs) {
                    $operator = User::where('username', 'operasyon')->firstOrFail();
                    $vehicle = Vehicle::where('plate', '07 DEM 01')->firstOrFail();
                    $today = now('Europe/Istanbul')->startOfDay();
                    $samples = [
                        ['DEMO-1001', 'Antalya Havalimanı', 'Kaleiçi, Antalya', 'Müşteri Örneği A', 'TK2412', 'created', 10],
                        ['DEMO-1002', 'Lara, Antalya', 'Antalya Havalimanı', 'Müşteri Örneği B', 'PC2001', 'assigned', 11],
                        ['DEMO-1003', 'Belek, Serik', 'Antalya Havalimanı', 'Müşteri Örneği C', 'XQ560', 'completed', 12],
                    ];
                    foreach ($samples as [$code, $pickup, $dropoff, $customer, $flight, $status, $hour]) {
                        Job::updateOrCreate(['code' => $code], [
                            'driver_id' => $status === 'created' ? null : ($drivers[0]->id ?? null),
                            'vehicle_id' => $status === 'created' ? null : $vehicle->id,
                            'created_by' => $operator->id,
                            'pickup_address' => $pickup, 'pickup_lat' => 36.8987, 'pickup_lng' => 30.8005,
                            'dropoff_address' => $dropoff, 'dropoff_lat' => 36.8841, 'dropoff_lng' => 30.7056,
                            'pickup_at' => $today->copy()->addHours($hour), 'deadline_at' => $today->copy()->addHours($hour + 2),
                            'customer_name' => $customer, 'customer_phone' => null,
                            'pax_count' => 2, 'luggage_count' => 2, 'flight_no' => $flight,
                            'notes' => 'Demo verisidir; gerçek müşteri bilgisi içermez.', 'price' => 1200 + ($hour * 100),
                            'paid_amount' => $status === 'completed' ? 2400 : 0, 'status' => $status,
                        ]);
                    }
                }
        });
    }
}
