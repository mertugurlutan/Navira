<?php
namespace Tests\Feature;
use App\Models\Job;
use Carbon\Carbon;
use Tests\TenantTestCase;
class DriverJobsTest extends TenantTestCase {
 public function test_driver_sees_own_history_with_pagination_and_no_financial_fields():void{
  $this->travelTo(Carbon::parse('2026-11-26T09:00:00+03:00'));$admin=$this->makeUser('company_admin');[$user,$driver]=$this->makeReadyDriver();[, $other]=$this->makeReadyDriver();$this->actingAsTenantUser($admin);
  foreach([[20,$driver],[21,$driver],[22,$other]] as [$day,$d]){$id=$this->postJson('/api/v1/jobs',$this->jobPayload(['driver_id'=>$d->id,'pickup_at'=>"2026-11-{$day}T10:00:00+03:00",'deadline_at'=>"2026-11-{$day}T11:00:00+03:00",'price'=>999,'driver_fee'=>100]))->assertCreated()->json('data.id');$this->inTenant(fn()=>Job::find($id)->update(['status'=>'completed']));}
  $this->actingAsTenantUser($user)->getJson('/api/v1/driver/jobs?view=history&per_page=1')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('meta.total',2)->assertJsonPath('meta.last_page',2)->assertJsonMissingPath('data.0.price')->assertJsonMissingPath('data.0.driver_fee')->assertJsonMissingPath('data.0.sale_amount');
  $this->getJson('/api/v1/driver/jobs?view=history&per_page=1&page=2')->assertOk()->assertJsonCount(1,'data');
  $this->getJson('/api/v1/driver/jobs?view=history&driver_id=999999')->assertOk()->assertJsonPath('meta.total',2);
 }
 public function test_uetds_request_is_scoped_and_does_not_claim_submission():void{
  $admin=$this->makeUser('company_admin');[$user,$driver]=$this->makeReadyDriver();[, $other]=$this->makeReadyDriver();$this->actingAsTenantUser($admin);
  $id=$this->postJson('/api/v1/jobs',$this->jobPayload(['driver_id'=>$driver->id]))->assertCreated()->json('data.id');
  $otherId=$this->postJson('/api/v1/jobs',$this->jobPayload(['driver_id'=>$other->id]))->assertCreated()->json('data.id');
  $this->actingAsTenantUser($user)->postJson("/api/v1/driver/jobs/$id/uetds-request")->assertUnprocessable();
  $this->inTenant(fn()=>Job::find($id)->update(['status'=>'accepted']));
  $this->getJson('/api/v1/driver/jobs?view=uetds')->assertOk()->assertJsonCount(1,'data');
  $this->postJson("/api/v1/driver/jobs/$id/uetds-request")->assertOk()->assertJsonPath('data.uetds_status','pending')->assertJsonPath('data.uetds_reported_at',null);
  $this->postJson("/api/v1/driver/jobs/$id/uetds-request")->assertOk();
  $this->postJson("/api/v1/driver/jobs/$otherId/uetds-request")->assertNotFound();
  $this->inTenant(fn()=>Job::find($id)->update(['uetds_status'=>'reported','uetds_reference'=>'REF-1']));
  $this->postJson("/api/v1/driver/jobs/$id/uetds-request")->assertUnprocessable();
  $this->actingAsTenantUser($admin)->postJson("/api/v1/driver/jobs/$id/uetds-request")->assertForbidden();
 }
 public function test_today_includes_overdue_active_jobs_and_future_jobs_are_separate():void{
  $this->travelTo(Carbon::parse('2026-11-26T09:00:00+03:00'));$admin=$this->makeUser('company_admin');[$user,$driver]=$this->makeReadyDriver();$this->actingAsTenantUser($admin);
  foreach([25,26,27] as $day)$this->postJson('/api/v1/jobs',$this->jobPayload(['driver_id'=>$driver->id,'pickup_at'=>"2026-11-{$day}T10:00:00+03:00",'deadline_at'=>"2026-11-{$day}T11:00:00+03:00"]))->assertCreated();
  $this->actingAsTenantUser($user)->getJson('/api/v1/driver/jobs?view=today')->assertOk()->assertJsonCount(2,'data');
  $this->getJson('/api/v1/driver/jobs?view=upcoming')->assertOk()->assertJsonCount(1,'data');
  $this->getJson('/api/v1/driver/jobs?view=history')->assertOk()->assertJsonCount(0,'data');
  $this->getJson('/api/v1/driver/jobs?view=history&from=2020-01-01&to=2026-11-26')->assertUnprocessable();
  $this->actingAsTenantUser($admin)->getJson('/api/v1/driver/jobs?view=history')->assertForbidden();
 }
}
