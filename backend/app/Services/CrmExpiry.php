<?php
namespace App\Services;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
class CrmExpiry {
 public static function sync():void {
  $limit=now(tenant('timezone') ?: 'Europe/Istanbul')->addDays(30)->toDateString();$keys=[];
  $labels=['inspection_until'=>'Muayene','insurance_until'=>'Sigorta','casco_until'=>'Kasko','license_until'=>'Ehliyet','src_until'=>'SRC','psychotechnic_until'=>'Psikoteknik'];
  $add=function($key,$title,$date,$entity,$id)use(&$keys,$limit){if(!$date||$date>$limit)return;$keys[]=$key;DB::table('crm_alerts')->updateOrInsert(['key'=>$key],['title'=>$title,'expires_on'=>$date,'entity'=>$entity,'entity_id'=>$id,'resolved_at'=>null,'created_at'=>now(),'updated_at'=>now()]);};
  foreach(DB::table('crm_profiles')->whereIn('entity',['drivers','vehicles'])->get() as $p){
   $name=$p->entity==='vehicles'?DB::table('vehicles')->where('id',$p->entity_id)->value('plate'):DB::table('drivers')->join('users','users.id','=','drivers.user_id')->where('drivers.id',$p->entity_id)->value('users.name');if(!$name)continue;
   foreach(json_decode($p->details,true) as $field=>$value)if(isset($labels[$field])&&$value)$add("profile:$p->id:$field","$name · ".$labels[$field],$value,$p->entity,$p->entity_id);
  }
  foreach(DB::table('crm_documents')->whereNotNull('expires_on')->get() as $d)$add('document:'.$d->id,$d->title.' · '.$d->filename,$d->expires_on,$d->entity,$d->entity_id);
  DB::table('crm_alerts')->whereNotIn('key',$keys)->whereNull('resolved_at')->update(['resolved_at'=>now(),'updated_at'=>now()]);
 }
}
