<?php
namespace Tests\Feature;
use App\Models\Job;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;
class CrmCompletionTest extends TenantTestCase {
 public function test_document_storage_expiry_and_tenant_isolation():void{
  $admin=$this->makeUser('company_admin');$v=$this->makeVehicle();$this->actingAsTenantUser($admin);
  $id=$this->post('/api/v1/crm/documents',['entity'=>'vehicles','entity_id'=>$v->id,'title'=>'Muayene','expires_on'=>now()->addDay()->toDateString(),'file'=>UploadedFile::fake()->create('document.pdf',5,'application/pdf')],['Accept'=>'application/json'])->assertCreated()->json('data.id');
  $this->getJson('/api/v1/crm/alerts')->assertOk()->assertJsonCount(1,'data');$this->getJson('/api/v1/crm/documents?entity=vehicles&entity_id='.$v->id)->assertOk()->assertJsonCount(1,'data');$this->get('/api/v1/crm/documents/'.$id)->assertOk();
  $this->assertSame(1,$this->inTenant(fn()=>DB::table('personal_data_access_logs')->where('action','crm_document_list')->count()));
  $this->assertSame(1,$this->inTenant(fn()=>DB::table('personal_data_access_logs')->where('action','crm_document_download')->count()));
  $other=$this->createTenant();$user=$this->makeUser('company_admin',[],$other);$this->actingAsTenantUser($user,'web',$other)->get('/api/v1/crm/documents/'.$id)->assertNotFound();
  $this->actingAsTenantUser($admin)->putJson('/api/v1/crm/documents/'.$id.'/retention',['document_type'=>'vehicle_registration','purpose'=>'Araç uygunluğunu doğrulama','legal_basis'=>'İş ilişkisinin yürütülmesi; firma hukuk birimince teyit edilecek','legal_hold'=>false])->assertOk();$this->deleteJson('/api/v1/crm/documents/'.$id)->assertOk();$this->getJson('/api/v1/crm/alerts')->assertJsonCount(0,'data');
  $this->assertSame(1,$this->inTenant(fn()=>DB::table('personal_data_access_logs')->where('action','crm_document_delete')->count()));
 }
 public function test_sensitive_crm_fields_are_encrypted_at_rest_and_decrypted_for_authorized_users():void{
  $admin=$this->makeUser('company_admin');$this->actingAsTenantUser($admin);
  $iban='TR120006200000000000000001';$tax='1234567890';$email='private@example.test';
  $accountId=$this->postJson('/api/v1/crm/records/accounts',['name'=>'Private Person','code'=>'PRIVATE-1','kind'=>'person','tax_number'=>$tax,'iban'=>$iban,'email'=>$email])->assertCreated()->assertJsonPath('data.tax_number',$tax)->json('data.id');
  $stored=$this->inTenant(fn()=>DB::table('crm_records')->where('id',$accountId)->value('details'));
  $this->assertStringNotContainsString($tax,$stored);$this->assertStringNotContainsString($iban,$stored);$this->assertStringNotContainsString($email,$stored);
  $this->getJson('/api/v1/crm/records/accounts')->assertOk()->assertJsonPath('data.0.tax_number',$tax)->assertJsonPath('data.0.iban',$iban);
  $vehicle=$this->makeVehicle();$chassis='CHASSIS-PRIVATE-001';$registration='REG-PRIVATE-001';
  $this->putJson('/api/v1/crm/profiles/vehicles/'.$vehicle->id,['chassis_no'=>$chassis,'registration_no'=>$registration])->assertOk()->assertJsonPath('data.chassis_no',$chassis);
  $profileStored=$this->inTenant(fn()=>DB::table('crm_profiles')->where('entity','vehicles')->where('entity_id',$vehicle->id)->value('details'));
  $this->assertStringNotContainsString($chassis,$profileStored);$this->assertStringNotContainsString($registration,$profileStored);
  $this->getJson('/api/v1/crm/profiles/vehicles/'.$vehicle->id)->assertOk()->assertJsonPath('data.chassis_no',$chassis)->assertJsonPath('data.registration_no',$registration);
  $driverUser=$this->makeUser('driver');
  $driverId=$this->inTenant(fn()=>DB::table('drivers')->where('user_id',$driverUser->id)->value('id'));
  $identity='12345678901';$license='LIC-PRIVATE-001';$driverIban='TR340006200000000000000002';
  $this->putJson('/api/v1/crm/profiles/drivers/'.$driverId,['identity_no'=>$identity,'birth_date'=>'1990-01-01','license_no'=>$license,'iban'=>$driverIban,'email'=>'driver-private@example.test'])->assertOk()->assertJsonPath('data.identity_no',$identity);
  $driverStored=$this->inTenant(fn()=>DB::table('crm_profiles')->where('entity','drivers')->where('entity_id',$driverId)->value('details'));
  $this->assertStringNotContainsString($identity,$driverStored);$this->assertStringNotContainsString($license,$driverStored);$this->assertStringNotContainsString($driverIban,$driverStored);
  $this->getJson('/api/v1/crm/profiles/drivers/'.$driverId)->assertOk()->assertJsonPath('data.identity_no',$identity)->assertJsonPath('data.iban',$driverIban);
 }
 public function test_csv_preview_commit_and_reimport_are_safe():void{
  $admin=$this->makeUser('company_admin');$this->actingAsTenantUser($admin);
  $text="import_key,customer_name,pickup_address,dropoff_address,pickup_lat,pickup_lng,dropoff_lat,dropoff_lng,pickup_at,deadline_at,pax_count,price,status\nold-1,Example,A,B,36,30,37,31,2026-01-01T10:00:00+03:00,2026-01-01T11:00:00+03:00,2,100,completed\n";
  $file=fn()=>UploadedFile::fake()->createWithContent('test.csv',$text);
  $this->post('/api/v1/crm/import',['file'=>$file()],['Accept'=>'application/json'])->assertOk()->assertJsonPath('data.new',1);
  $this->assertSame(0,$this->inTenant(fn()=>Job::count()));
  $this->post('/api/v1/crm/import',['file'=>$file(),'commit'=>1],['Accept'=>'application/json'])->assertCreated()->assertJsonPath('data.imported',1);
  $this->post('/api/v1/crm/import',['file'=>$file(),'commit'=>1],['Accept'=>'application/json'])->assertCreated()->assertJsonPath('data.skipped',1);
  $this->assertSame(1,$this->inTenant(fn()=>Job::count()));
  $this->assertSame('completed',$this->inTenant(fn()=>Job::first()->status));
 }
 public function test_secrets_are_encrypted_and_flight_calls_use_cache():void{
  $admin=$this->makeUser('company_admin');$this->actingAsTenantUser($admin);
  $this->getJson('/api/v1/crm/flight?flight=TK2410')->assertStatus(503);
  $this->putJson('/api/v1/crm/services/flight',['provider'=>'airlabs','api_key'=>'test-secret'])->assertOk();
  $this->assertStringNotContainsString('test-secret',$this->inTenant(fn()=>DB::table('crm_service_settings')->value('encrypted_config')));
  $this->getJson('/api/v1/crm/services')->assertOk()->assertJsonMissingPath('data.flight.api_key');
  Http::fake(['airlabs.co/*'=>Http::response(['response'=>['flight_iata'=>'TK2410','status'=>'landed','arr_iata'=>'AYT']])]);
  $this->getJson('/api/v1/crm/flight?flight=TK2410')->assertOk()->assertJsonPath('data.cached',false);
  $this->getJson('/api/v1/crm/flight?flight=TK2410')->assertOk()->assertJsonPath('data.cached',true);Http::assertSentCount(1);
 }
 public function test_public_content_only_returns_published_and_escapes_text():void{
  $admin=$this->makeUser('company_admin');$this->actingAsTenantUser($admin);
  $this->postJson('/api/v1/crm/records/site-content',['name'=>'Test','code'=>'test','type'=>'blog','published'=>'no','body'=>'<script>alert(1)</script>'])->assertCreated();
  $this->get('/content/'.$this->tenant->id.'/test')->assertNotFound();
  $this->inTenant(fn()=>DB::table('crm_records')->where('code','test')->update(['details'=>json_encode(['published'=>'yes','body'=>'<script>alert(1)</script>'])]));
  $this->get('/content/'.$this->tenant->id.'/test')->assertOk()->assertSee('&lt;script&gt;',false)->assertDontSee('<script>',false);
 }
 public function test_invalid_import_row_prevents_all_writes():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));
  $csv="import_key,customer_name,pickup_address,dropoff_address,pickup_lat,pickup_lng,dropoff_lat,dropoff_lng,pickup_at,deadline_at,pax_count,price,status\nvalid,A,A,B,36,30,37,31,2026-01-01T10:00:00+03:00,2026-01-01T11:00:00+03:00,2,100,completed\ninvalid,B,A,B,999,30,37,31,2026-01-01T10:00:00+03:00,2026-01-01T11:00:00+03:00,2,100,completed\n";
  $this->post('/api/v1/crm/import',['file'=>UploadedFile::fake()->createWithContent('invalid.csv',$csv),'commit'=>1],['Accept'=>'application/json'])->assertStatus(422)->assertJsonPath('data.errors.0.row',3);
  $this->assertSame(0,$this->inTenant(fn()=>Job::count()));
 }
 public function test_xlsx_with_inline_cells_can_be_imported():void{
  $this->actingAsTenantUser($this->makeUser('company_admin'));
  $rows=[['import_key','customer_name','pickup_address','dropoff_address','pickup_lat','pickup_lng','dropoff_lat','dropoff_lng','pickup_at','deadline_at','pax_count','price','status'],['excel-1','Excel müşteri','A','B','36','30','37','31','2026-01-01T10:00:00+03:00','2026-01-01T11:00:00+03:00','2','100','completed']];
  $xml='<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
  foreach($rows as $n=>$row){$xml.='<row r="'.($n+1).'">';foreach($row as $i=>$cell)$xml.='<c r="'.chr(65+$i).($n+1).'" t="inlineStr"><is><t>'.htmlspecialchars($cell,ENT_XML1).'</t></is></c>';$xml.='</row>';}$xml.='</sheetData></worksheet>';
  $path=tempnam(sys_get_temp_dir(),'crm-xlsx-');$zip=new \ZipArchive();$zip->open($path,\ZipArchive::OVERWRITE);$zip->addFromString('xl/worksheets/sheet1.xml',$xml);$zip->close();
  try{$file=new UploadedFile($path,'transfers.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',null,true);$this->post('/api/v1/crm/import',['file'=>$file,'commit'=>1],['Accept'=>'application/json'])->assertCreated()->assertJsonPath('data.imported',1);$this->assertSame('Excel müşteri',$this->inTenant(fn()=>Job::first()->customer_name));}finally{@unlink($path);}
 }
}
