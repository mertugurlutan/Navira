<?php
namespace Tests\Feature;
use App\Models\Job;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;
class OperationWorkspaceTest extends TenantTestCase {
 public function test_workspace_enforces_roles_date_range_and_hides_finance():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));
  $this->postJson('/api/v1/jobs',$this->jobPayload(['pickup_at'=>'2026-11-25T10:00:00+03:00','deadline_at'=>'2026-11-25T11:00:00+03:00','price'=>500]))->assertCreated();
  $url='/api/v1/workspace/jobs?from=2026-11-25&to=2026-11-25';
  $workspaceResponse = $this->getJson($url)->assertOk()->assertJsonCount(1,'data');
  $this->assertSame(500.0, (float) $workspaceResponse->json('data.0.price'));
  $this->actingAsTenantUser($this->makeUser('operator'))->getJson($url)->assertOk()->assertJsonMissingPath('data.0.price');
  $this->getJson('/api/v1/workspace/accounting')->assertForbidden();
  $this->getJson('/api/v1/workspace/jobs?from=2026-01-01&to=2026-11-25')->assertUnprocessable();
  [$user]=$this->makeReadyDriver();$this->actingAsTenantUser($user)->getJson($url)->assertForbidden();
 }
 public function test_pending_requests_require_approval_before_assignment():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));[, $driver]=$this->makeReadyDriver();
  $id=$this->postJson('/api/v1/jobs',$this->jobPayload(['request_pending'=>true]))->assertCreated()->json('data.id');
  $this->postJson('/api/v1/jobs/'.$id.'/assign',['driver_id'=>$driver->id])->assertUnprocessable();
  $this->putJson('/api/v1/workspace/jobs/'.$id,['request_pending'=>false])->assertOk();
  $this->postJson('/api/v1/jobs/'.$id.'/assign',['driver_id'=>$driver->id])->assertOk();
  $this->putJson('/api/v1/workspace/jobs/'.$id,['request_pending'=>true])->assertStatus(409);
 }
 public function test_group_assignment_rolls_back_every_job_when_times_overlap():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));[, $driver]=$this->makeReadyDriver();
  $ids=[];foreach([1,2] as $i)$ids[]=$this->postJson('/api/v1/jobs',$this->jobPayload())->assertCreated()->json('data.id');
  $this->postJson('/api/v1/workspace/assign-group',['ids'=>$ids,'driver_id'=>$driver->id])->assertUnprocessable();
  $this->assertSame(0,$this->inTenant(fn()=>Job::whereNotNull('driver_id')->count()));
  Http::assertNothingSent();
 }
 public function test_currency_balances_do_not_mix_and_foreign_job_receipt_is_rejected():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));
  $a=$this->inTenant(fn()=>DB::table('crm_records')->insertGetId(['kind'=>'accounts','name'=>'Euro Cari','code'=>'EUR-TEST','details'=>'{}','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]));
  $base=['account_id'=>$a,'currency'=>'EUR','method'=>'bank','occurred_on'=>'2026-11-25','note'=>'Test'];
  $this->postJson('/api/v1/crm/ledger',$base+['type'=>'receivable','amount'=>100,'request_key'=>'eur-1'])->assertCreated();
  $this->postJson('/api/v1/crm/ledger',$base+['type'=>'receipt','amount'=>40,'request_key'=>'eur-2'])->assertCreated();
  $this->getJson('/api/v1/workspace/accounting')->assertOk()->assertJsonPath('summary.0.receivable',0)->assertJsonPath('summary.2.receivable',60);
  $this->getJson('/api/v1/crm/ledger?account_id='.$a)->assertJsonPath('summary.cash_in',0)->assertJsonPath('summary.receivable',0);
  $j=$this->postJson('/api/v1/jobs',$this->jobPayload(['account_id'=>$a,'price'=>500]))->assertCreated()->json('data.id');
  $this->postJson('/api/v1/crm/ledger',$base+['job_id'=>$j,'type'=>'receipt','amount'=>20,'request_key'=>'bad-currency'])->assertUnprocessable();
 }
 public function test_non_overlapping_group_assigns_all_jobs():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));[, $driver]=$this->makeReadyDriver();$ids=[];
  foreach([10,12] as $hour)$ids[]=$this->postJson('/api/v1/jobs',$this->jobPayload(['pickup_at'=>"2026-11-25T{$hour}:00:00+03:00",'deadline_at'=>"2026-11-25T".($hour+1).":00:00+03:00"]))->assertCreated()->json('data.id');
  $this->postJson('/api/v1/workspace/assign-group',['ids'=>$ids,'driver_id'=>$driver->id])->assertOk();
  $this->assertSame(2,$this->inTenant(fn()=>Job::where('driver_id',$driver->id)->where('status','assigned')->count()));
 }
 public function test_cancelled_paid_job_remains_a_customer_credit():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));
  $id=$this->postJson('/api/v1/jobs',$this->jobPayload(['price'=>500]))->assertCreated()->json('data.id');
  $this->inTenant(fn()=>Job::find($id)->update(['paid_amount'=>100,'status'=>'cancelled']));
  $this->getJson('/api/v1/workspace/accounting')->assertOk()->assertJsonPath('summary.0.receivable',0)->assertJsonPath('summary.0.payable',100);
 }
}
