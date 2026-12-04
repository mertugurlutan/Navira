<?php
namespace Tests\Feature;
use Tests\TenantTestCase;
class GreeterTest extends TenantTestCase {
 public function test_absent_guest_closes_only_greeting_and_preserves_timestamp():void{
  $admin=$this->makeUser('company_admin');$g=$this->makeUser('greeter');$this->actingAsTenantUser($admin);
  $id=$this->postJson('/api/v1/jobs',$this->jobPayload())->assertCreated()->json('data.id');
  $this->putJson("/api/v1/workspace/jobs/$id/greeter",['greeter_user_id'=>$g->id,'airport_arrival'=>true])->assertOk();
  $this->actingAsTenantUser($g)->postJson("/api/v1/greeter/jobs/$id/greet",['status'=>'accepted'])->assertOk();
  $at=$this->postJson("/api/v1/greeter/jobs/$id/greet",['status'=>'absent'])->assertOk()->assertJsonPath('data.greeter_status','absent')->json('data.greeter_absent_at');
  $this->postJson("/api/v1/greeter/jobs/$id/greet",['status'=>'absent'])->assertOk()->assertJsonPath('data.greeter_absent_at',$at);
  $this->inTenant(function()use($id){$this->assertSame('created',\App\Models\Job::findOrFail($id)->status);});
 }
 public function test_admin_can_edit_greeter_without_changing_password():void{
  $admin=$this->makeUser('company_admin');$g=$this->makeUser('greeter',['username'=>'oldname','password'=>'secret-pass-1']);
  $this->actingAsTenantUser($admin)->putJson('/api/v1/company/users/'.$g->id,['username'=>'newname','name'=>'Yeni Ad','phone'=>'+905551112233'])->assertOk();
  $this->inTenant(function()use($g){$fresh=\App\Models\User::findOrFail($g->id);$this->assertSame('Yeni Ad',$fresh->name);$this->assertSame('newname',$fresh->username);$this->assertTrue(\Illuminate\Support\Facades\Hash::check('secret-pass-1',$fresh->password));});
 }
 public function test_greeter_can_log_in_from_web_and_mobile():void{
  $this->makeUser('greeter',['username'=>'eray','password'=>'secret-pass-1']);
  foreach(['web','mobile'] as $client)$this->postJson('/api/v1/auth/login',['username'=>'eray@'.$this->tenant->id,'password'=>'secret-pass-1','client'=>$client])->assertOk()->assertJsonPath('user.role','greeter');
 }
 public function test_greeter_has_only_assigned_guest_details_and_cannot_manage_operations():void{
  $admin=$this->makeUser('company_admin');$g=$this->makeUser('greeter');$other=$this->makeUser('greeter');$this->actingAsTenantUser($admin);
  $this->postJson('/api/v1/company/users',['username'=>'karsilama1','name'=>'Karşılama Test','password'=>'ExampleSecure123!','role'=>'greeter'])->assertCreated()->assertJsonPath('data.role','greeter');
  $id=$this->postJson('/api/v1/jobs',$this->jobPayload())->assertCreated()->json('data.id');
  $this->putJson("/api/v1/workspace/jobs/$id/greeter",['greeter_user_id'=>$g->id,'airport_arrival'=>true,'meeting_point'=>'Geliş kapısı'])->assertOk();
  $this->actingAsTenantUser($g)->getJson('/api/v1/greeter/jobs?date='.substr($this->jobPayload()['pickup_at'],0,10))->assertOk()->assertJsonCount(1,'data')->assertJsonMissingPath('data.0.price')->assertJsonMissingPath('data.0.notes')->assertJsonMissingPath('data.0.dropoff_address');
  foreach(['/jobs','/drivers','/vehicles','/crm/records/accounts','/company/users','/workspace/jobs','/driver/jobs?view=today'] as $url)$this->getJson('/api/v1'.$url)->assertForbidden();
  $this->postJson("/api/v1/jobs/$id/status",['status'=>'completed'])->assertForbidden();
  $this->postJson("/api/v1/greeter/jobs/$id/greet")->assertUnprocessable();
  $this->postJson("/api/v1/greeter/jobs/$id/greet",["status"=>"accepted"])->assertOk();
  $this->postJson("/api/v1/greeter/jobs/$id/greet")->assertOk();$this->postJson("/api/v1/greeter/jobs/$id/greet")->assertOk();
  $this->postJson("/api/v1/greeter/jobs/$id/greet",["status"=>"absent"])->assertUnprocessable();
  $this->actingAsTenantUser($other)->postJson("/api/v1/greeter/jobs/$id/greet")->assertNotFound();
 }
}
