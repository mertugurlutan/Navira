<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
class CrmServiceController extends Controller {
 private function admin(Request $r):void{abort_unless($r->user()->role==='company_admin',403);}
 private function config(string $service):array{$value=DB::table('crm_service_settings')->where('service',$service)->value('encrypted_config');return $value?json_decode(Crypt::decryptString($value),true):[];}
 public function show(Request $r){$this->admin($r);$flight=$this->config('flight');$uetds=$this->config('uetds');return response()->json(['data'=>['flight'=>['provider'=>$flight['provider']??'none','has_key'=>!empty($flight['api_key'])],'uetds'=>['username'=>$uetds['username']??'','has_password'=>!empty($uetds['password']),'company_code'=>$uetds['company_code']??'','status'=>'credentials_only']]]);}
 public function save(Request $r,string $service){
  $this->admin($r);abort_unless(in_array($service,['flight','uetds']),404);
  $rules=$service==='flight'?['provider'=>'required|in:none,airlabs','api_key'=>'nullable|string|max:500','clear_secret'=>'nullable|boolean']:['username'=>'required|string|max:120','company_code'=>'required|string|max:120','password'=>'nullable|string|max:500','clear_secret'=>'nullable|boolean'];
  $d=$r->validate($rules);$current=$this->config($service);$key=$service==='flight'?'api_key':'password';if(empty($d[$key]))unset($d[$key]);if($d['clear_secret']??false)$current[$key]=null;unset($d['clear_secret']);$config=array_merge($current,$d);
  DB::table('crm_service_settings')->updateOrInsert(['service'=>$service],['encrypted_config'=>Crypt::encryptString(json_encode($config)),'created_at'=>now(),'updated_at'=>now()]);return response()->json(['ok'=>true]);
 }
 public function flight(Request $r){
  abort_unless($r->user()->isStaff(),403);$d=$r->validate(['flight'=>'required|string|regex:/^[A-Z0-9]{2,3}[0-9]{1,4}[A-Z]?$/']);$c=$this->config('flight');
  if(($c['provider']??'none')==='none'||empty($c['api_key']))return response()->json(['code'=>'not_configured','message'=>'Canlı uçuş servisi bağlı değil. Firma yöneticisi servis ayarlarından bir AirLabs anahtarı tanımlamalı. Demo uçuş sonucu gerçek veri olarak gösterilmez.'],503);
  $key='flight:'.tenant('id').':'.hash('sha256',$c['api_key']).':'.$d['flight'];
  $cached=Cache::get($key);if($cached)return response()->json(['data'=>$cached+['cached'=>true]]);
  try{$response=Http::timeout(8)->acceptJson()->get('https://airlabs.co/api/v9/flight',['api_key'=>$c['api_key'],'flight_iata'=>$d['flight']]);}catch(\Throwable){return response()->json(['message'=>'Uçuş sağlayıcısına ulaşılamadı.'],502);}
  if(!$response->successful()||$response->json('error'))return response()->json(['message'=>'Uçuş sağlayıcısı isteği kabul etmedi. Anahtar, plan ve kotayı kontrol edin.'],502);
  $source=$response->json('response');if(!is_array($source)||empty($source['flight_iata']))return response()->json(['message'=>'Bu uçuş için veri bulunamadı.'],404);
  $payload=array_intersect_key($source,array_flip(['flight_iata','status','dep_iata','arr_iata','dep_time','arr_time','arr_estimated','arr_delayed','arr_terminal','arr_gate','dep_time_utc','arr_time_utc']));
  $payload+=['provider'=>'AirLabs','checked_at'=>now()->toIso8601String(),'notice'=>'Sağlayıcının en yakın sefer kaydıdır. Tarih ve havalimanlarını transferle karşılaştırın.'];Cache::put($key,$payload,now()->addMinutes(15));return response()->json(['data'=>$payload+['cached'=>false]]);
 }
}
