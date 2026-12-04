<?php
namespace Tests\Feature;
use App\Models\Job;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;
class PlanningCompletionTest extends TenantTestCase {
 private function account():int{return $this->inTenant(fn()=>DB::table('crm_records')->insertGetId(['kind'=>'accounts','name'=>'Hizmet firması','code'=>uniqid('C'),'details'=>'{}','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]));}
 public function test_plans_persist_and_reject_stale_edits_and_foreign_jobs():void{
  $this->actingAsTenantUser($this->makeUser('operator'));$id=$this->postJson('/api/v1/jobs',$this->jobPayload(['pickup_at'=>'2026-11-25T10:00:00+03:00','deadline_at'=>'2026-11-25T11:00:00+03:00']))->assertCreated()->json('data.id');
  $data=['from'=>'2026-11-25','to'=>'2026-11-25','revision'=>0,'groups'=>[[$id]],'settings'=>['buffer'=>15,'hours'=>12,'speed'=>50,'road_factor'=>1.4,'limit'=>5]];
  $this->putJson('/api/v1/workspace/plan',$data)->assertOk()->assertJsonPath('data.revision',1);
  $this->getJson('/api/v1/workspace/plan?from=2026-11-25&to=2026-11-25')->assertOk()->assertJsonPath('data.groups.0.0',$id);
  $this->putJson('/api/v1/workspace/plan',$data)->assertStatus(409);
  $other=$this->createTenant();$user=$this->makeUser('operator',[],$other);$this->actingAsTenantUser($user,'web',$other)->getJson('/api/v1/workspace/plan?from=2026-11-25&to=2026-11-25')->assertJsonPath('data.revision',0);
  $this->putJson('/api/v1/workspace/plan',$data)->assertUnprocessable();
 }
 public function test_partner_payment_is_capped_idempotent_and_reversible():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));$a=$this->account();$job=$this->postJson('/api/v1/jobs',$this->jobPayload())->assertCreated()->json('data.id');
  $this->putJson("/api/v1/workspace/jobs/$job/partners/greeter",['account_id'=>$a,'amount'=>100,'currency'=>'EUR'])->assertOk();
  $partner=$this->getJson("/api/v1/workspace/jobs/$job/partners")->assertOk()->json('data.0.id');
  $this->getJson('/api/v1/workspace/accounting')->assertJsonPath('summary.2.payable',100);
  $data=['partner_id'=>$partner,'account_id'=>$a,'amount'=>40,'currency'=>'EUR','type'=>'payment','method'=>'bank','occurred_on'=>'2026-11-25','note'=>'Hizmet ödemesi','request_key'=>'partner-pay'];
  $id=$this->postJson('/api/v1/crm/ledger',$data)->assertCreated()->json('data.id');$this->postJson('/api/v1/crm/ledger',$data)->assertCreated()->assertJsonPath('data.id',$id);
  $this->postJson('/api/v1/crm/ledger',array_merge($data,['amount'=>70,'request_key'=>'too-much']))->assertUnprocessable();
  $this->getJson('/api/v1/workspace/accounting')->assertJsonPath('summary.2.payable',60);
  $this->putJson("/api/v1/workspace/jobs/$job/partners/greeter",['account_id'=>$a,'amount'=>120,'currency'=>'EUR'])->assertStatus(409);
  $this->postJson('/api/v1/crm/ledger/'.$id.'/reverse',['note'=>'Hatalı ödeme'])->assertOk();
  $this->getJson('/api/v1/workspace/accounting')->assertJsonPath('summary.2.payable',100);
 }
 public function test_foreign_sale_uses_fixed_rate_and_currency_receipts():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));$a=$this->account();
  $job=$this->postJson('/api/v1/jobs',$this->jobPayload(['account_id'=>$a,'sale_currency'=>'EUR','sale_amount'=>100,'exchange_rate'=>40,'price'=>1]))->assertCreated()->json('data.id');
  $this->assertEquals(4000,$this->inTenant(fn()=>Job::find($job)->price));
  $data=['job_id'=>$job,'account_id'=>$a,'amount'=>25,'currency'=>'EUR','type'=>'receipt','method'=>'bank','occurred_on'=>'2026-11-25','note'=>'Döviz tahsilatı','request_key'=>'eur-receipt'];
  $id=$this->postJson('/api/v1/crm/ledger',$data)->assertCreated()->json('data.id');$this->assertEquals(1000,$this->inTenant(fn()=>Job::find($job)->paid_amount));
  $this->getJson('/api/v1/workspace/accounting')->assertJsonPath('summary.2.receivable',75);
  $this->getJson('/api/v1/crm/ledger?account_id='.$a.'&currency=EUR')->assertOk()->assertJsonPath('summary.receivable',75)->assertJsonPath('summary.cash_in',25);
  $this->getJson('/api/v1/crm/ledger?account_id='.$a.'&currency=TRY')->assertJsonPath('summary.receivable',0);
  $this->putJson('/api/v1/crm/commercial/jobs/'.$job,['exchange_rate'=>45])->assertUnprocessable();
  $this->putJson('/api/v1/finance/jobs/'.$job,['price'=>1])->assertUnprocessable();
  $this->postJson('/api/v1/crm/ledger/'.$id.'/reverse',['note'=>'İptal'])->assertOk();$this->assertEquals(0,$this->inTenant(fn()=>Job::find($job)->paid_amount));
 }
 public function test_foreign_driver_earnings_are_kept_separate():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));[, $driver]=$this->makeReadyDriver();$id=$this->postJson('/api/v1/jobs',$this->jobPayload(['driver_id'=>$driver->id,'driver_fee'=>80,'driver_currency'=>'USD']))->assertCreated()->json('data.id');$this->inTenant(fn()=>Job::find($id)->update(['status'=>'completed']));
  $this->getJson('/api/v1/workspace/accounting')->assertJsonPath('summary.1.payable',80);
  $this->postJson('/api/v1/crm/ledger',['driver_id'=>$driver->id,'type'=>'driver_payout','amount'=>80,'currency'=>'USD','method'=>'bank','occurred_on'=>'2026-11-25','note'=>'Hakediş','request_key'=>'usd-driver'])->assertCreated();
  $this->getJson('/api/v1/workspace/accounting')->assertJsonPath('summary.1.payable',0);
 }
 public function test_excel_export_is_real_xlsx_and_payment_export_is_admin_only():void{
  $this->actingAsTenantUser($this->makeUser('operator'));$this->postJson('/api/v1/jobs',$this->jobPayload(['customer_name'=>'=1+1','pickup_at'=>'2026-11-25T10:00:00+03:00','deadline_at'=>'2026-11-25T11:00:00+03:00']))->assertCreated();
  $this->get('/api/v1/workspace/export/payments?from=2026-11-25&to=2026-11-25')->assertForbidden();
  $response=$this->get('/api/v1/workspace/export/greeters?from=2026-11-25&to=2026-11-25')->assertOk();$path=$response->baseResponse->getFile()->getPathname();
  $zip=new \ZipArchive();$this->assertTrue($zip->open($path));$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');$this->assertStringContainsString('=1+1',$sheet);$this->assertStringNotContainsString('<f>',$sheet);$this->assertStringContainsString('frozen',$sheet);$zip->close();@unlink($path);
 }
 public function test_small_foreign_receipts_accumulate_without_rounding_overpayment():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));$account=$this->account();$id=$this->postJson('/api/v1/jobs',$this->jobPayload(['account_id'=>$account,'sale_currency'=>'USD','sale_amount'=>0.03,'exchange_rate'=>0.6]))->assertCreated()->json('data.id');
  $base=['account_id'=>$account,'job_id'=>$id,'currency'=>'USD','type'=>'receipt','amount'=>0.01,'method'=>'bank','occurred_on'=>'2026-11-25','note'=>'Kuruş testi'];
  foreach([1,2,3] as $n)$this->postJson('/api/v1/crm/ledger',$base+['request_key'=>'small-'.$n])->assertCreated();
  $this->assertEquals(0.02,$this->inTenant(fn()=>Job::find($id)->paid_amount));$this->assertEquals(0.03,$this->inTenant(fn()=>Job::find($id)->sale_paid_amount));
  $this->postJson('/api/v1/crm/ledger',$base+['request_key'=>'small-extra'])->assertUnprocessable();
 }
}
