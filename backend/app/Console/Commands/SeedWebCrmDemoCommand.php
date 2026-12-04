<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SeedWebCrmDemoCommand extends Command
{
    protected $signature = 'crm:seed-demo';
    protected $description = 'Add missing sample CRM definitions to the demo tenant only; preserve existing records';

    public function handle(): int
    {
        $tenant = Tenant::find('demo');
        if (!$tenant) { $this->error('Demo firması bulunamadı.'); return self::FAILURE; }
        $tenant->run(function () {
            DB::transaction(function () {
                $country = $this->record('countries', 'TR', 'Türkiye', ['phone_code'=>'+90']);
                $city = $this->record('cities', '07', 'Antalya', ['country_id'=>$country]);
                $district = $this->record('districts', '07-01', 'Muratpaşa', ['city_id'=>$city]);
                $region = $this->record('regions', 'LARA', 'Lara', ['city_id'=>$city,'district_id'=>$district,'description'=>'Demo operasyon bölgesi']);
                $currency = $this->record('currencies', 'TRY', 'Türk lirası', ['symbol'=>'₺','rate'=>1]);
                $category = $this->record('account-categories', 'HOTEL', 'Oteller');
                $account = $this->record('accounts', 'DEMO-001', 'Demo Lara Otel', ['kind'=>'company','category_id'=>$category,'currency_id'=>$currency,'address'=>'Lara, Antalya','notes'=>'Örnek kayıttır; gerçek bir işletme değildir.']);
                $this->record('accounts', 'DEMO-002', 'Demo Seyahat Acentesi', ['kind'=>'company','currency_id'=>$currency,'notes'=>'Örnek cari kartı.']);
                foreach ([['sources','WEB','Web rezervasyonu'],['sources','AGENCY','Acente'],['vehicle-categories','VIP','VIP'],['vehicle-categories','MINIBUS','Minibüs'],['maintenance-types','SERVICE','Periyodik bakım'],['maintenance-types','TYRE','Lastik bakımı'],['penalties','WAIT','Bekleme süresi aşımı'],['transaction-categories','TRANSFER','Transfer geliri'],['products','CHILD-SEAT','Çocuk koltuğu']] as [$kind,$code,$name]) $this->record($kind,$code,$name);
                if (!DB::table('places')->where('name','Demo Lara buluşma noktası')->exists()) {
                    $id = DB::table('places')->insertGetId(['name'=>'Demo Lara buluşma noktası','address'=>'Lara, Muratpaşa, Antalya','lat'=>36.85,'lng'=>30.78,'created_at'=>now(),'updated_at'=>now()]);
                    DB::table('crm_profiles')->insert(['entity'=>'places','entity_id'=>$id,'details'=>json_encode(['type'=>'meeting','country_id'=>$country,'city_id'=>$city,'district_id'=>$district,'region_id'=>$region]),'created_at'=>now(),'updated_at'=>now()]);
                }
            });
        });
        $this->info('Demo CRM kayıtları hazır; mevcut kayıtlar değiştirilmedi.');
        return self::SUCCESS;
    }
    private function record(string $kind, string $code, string $name, array $details = []): int
    {
        $existing = DB::table('crm_records')->where('kind',$kind)->where('code',$code)->value('id');
        return $existing ?: DB::table('crm_records')->insertGetId(['kind'=>$kind,'code'=>$code,'name'=>$name,'is_active'=>true,'details'=>json_encode($details,JSON_UNESCAPED_UNICODE),'created_at'=>now(),'updated_at'=>now()]);
    }
}
