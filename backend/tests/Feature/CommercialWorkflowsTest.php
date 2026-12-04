<?php
namespace Tests\Feature;
use App\Models\Job;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TenantTestCase;
class CommercialWorkflowsTest extends TenantTestCase {
 private function rec($kind,$name,$details=[]):int{return $this->inTenant(fn()=>DB::table('crm_records')->insertGetId(['kind'=>$kind,'name'=>$name,'code'=>Str::random(10),'is_active'=>true,'details'=>json_encode($details),'created_at'=>now(),'updated_at'=>now()]));}
 private function setupPrice():array{$a=$this->rec('regions','A');$b=$this->rec('regions','B');$c=$this->rec('vehicle-categories','VIP');$t=$this->rec('tariffs','Tarife',['pickup_region_id'=>$a,'dropoff_region_id'=>$b,'vehicle_category_id'=>$c,'price'=>1000]);return [$a,$b,$c,$t];}
 public function test_quote_and_job_creation_use_server_price_and_reject_unknown_route():void{
  [$a,$b,$c,$t]=$this->setupPrice();$this->rec('price-rules','Artış',['tariff_id'=>$t,'mode'=>'percent','value'=>10]);
  $admin=$this->makeUser('company_admin');$this->actingAsTenantUser($admin);$payload=$this->jobPayload(['pickup_region_id'=>$a,'dropoff_region_id'=>$b,'vehicle_category_id'=>$c,'auto_price'=>true,'price'=>1,'driver_fee'=>200]);
  $this->postJson('/api/v1/crm/pricing/quote',$payload)->assertOk()->assertJsonPath('data.price',1100);
  $id=$this->postJson('/api/v1/jobs',$payload)->assertCreated()->assertJsonMissingPath('data.driver_fee')->json('data.id');
  $this->assertEquals(1100,$this->inTenant(fn()=>Job::find($id)->price));
  $this->postJson('/api/v1/crm/pricing/quote',array_merge($payload,['pickup_region_id'=>$b]))->assertUnprocessable();
  $this->actingAsTenantUser($this->makeUser('operator'))->getJson('/api/v1/crm/commercial/jobs')->assertForbidden();
  $this->getJson('/api/v1/crm/records/tariffs')->assertForbidden();
 }
 public function test_receipts_are_atomic_idempotent_and_reversible_without_double_counting():void{
  $account=$this->rec('accounts','Cari');$admin=$this->makeUser('company_admin');$this->actingAsTenantUser($admin);
  $job=$this->postJson('/api/v1/jobs',$this->jobPayload(['account_id'=>$account,'price'=>1000]))->json('data.id');
  $entry=['account_id'=>$account,'job_id'=>$job,'type'=>'receipt','amount'=>400,'method'=>'bank','occurred_on'=>'2026-11-25','note'=>'Tahsilat','request_key'=>'receipt-1'];
  $id=$this->postJson('/api/v1/crm/ledger',$entry)->assertCreated()->json('data.id');$this->postJson('/api/v1/crm/ledger',$entry)->assertCreated()->assertJsonPath('data.id',$id);
  $this->postJson('/api/v1/crm/ledger',array_merge($entry,['amount'=>401]))->assertStatus(409);
  $this->postJson('/api/v1/crm/ledger',array_merge($entry,['amount'=>700,'request_key'=>'receipt-2']))->assertUnprocessable();
  $this->getJson('/api/v1/crm/ledger?account_id='.$account)->assertOk()->assertJsonPath('summary.receivable',600)->assertJsonPath('summary.cash_in',400);
  $this->putJson('/api/v1/finance/jobs/'.$job,['paid_amount'=>0])->assertUnprocessable();
  $this->putJson('/api/v1/crm/commercial/jobs/'.$job,['price'=>100])->assertUnprocessable();
  $this->postJson('/api/v1/crm/ledger/'.$id.'/reverse',['note'=>'Hatalı işlem'])->assertOk();
  $this->postJson('/api/v1/crm/ledger/'.$id.'/reverse',['note'=>'Tekrar'])->assertStatus(409);
  $this->getJson('/api/v1/crm/ledger?account_id='.$account)->assertJsonPath('summary.receivable',1000)->assertJsonPath('summary.cash_in',0);
 }
 public function test_driver_cash_and_earnings_cannot_be_overpaid():void{
  $admin=$this->makeUser('company_admin');[, $driver]=$this->makeReadyDriver();$this->actingAsTenantUser($admin);
  $job=$this->postJson('/api/v1/jobs',$this->jobPayload(['price'=>1000,'driver_id'=>$driver->id,'driver_fee'=>200]))->json('data.id');
  $this->inTenant(fn()=>Job::find($job)->update(['status'=>'completed']));
  $base=['driver_id'=>$driver->id,'amount'=>200,'method'=>'cash','occurred_on'=>'2026-11-25','note'=>'Test'];
  $collect=$this->postJson('/api/v1/crm/ledger',$base+['job_id'=>$job,'type'=>'driver_collection','request_key'=>'collect'])->assertCreated()->json('data.id');
  $handover=$this->postJson('/api/v1/crm/ledger',$base+['type'=>'driver_handover','request_key'=>'handover'])->assertCreated()->json('data.id');
  $this->postJson('/api/v1/crm/ledger/'.$collect.'/reverse',['note'=>'Geri al'])->assertUnprocessable();
  $this->postJson('/api/v1/crm/ledger',$base+['type'=>'driver_handover','request_key'=>'again'])->assertUnprocessable();
  $this->postJson('/api/v1/crm/ledger',$base+['type'=>'driver_payout','request_key'=>'pay'])->assertCreated();
  $this->postJson('/api/v1/crm/ledger',$base+['type'=>'driver_payout','request_key'=>'pay-again'])->assertUnprocessable();
  $this->getJson('/api/v1/crm/ledger?driver_id='.$driver->id)->assertJsonPath('driver.balance',0)->assertJsonPath('driver.cash_held',0);
  $this->postJson('/api/v1/crm/ledger/'.$handover.'/reverse',['note'=>'Düzelt'])->assertOk();
  $this->getJson('/api/v1/crm/ledger?driver_id='.$driver->id)->assertJsonPath('driver.cash_held',200);
 }
}
