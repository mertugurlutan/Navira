<?php
namespace App\Services;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class CrmPricing {
 public static function quote(array $input): array {
  $date=Carbon::parse($input['pickup_at'])->timezone(tenant('timezone') ?: 'Europe/Istanbul');
  $matches=[];
  foreach(DB::table('crm_records')->where('kind','tariffs')->where('is_active',true)->get() as $row){
   $d=json_decode($row->details,true);
   if(($d['currency']??'TRY')!==($input['sale_currency']??'TRY'))continue;
   if ((int)($d['pickup_region_id']??0)!==(int)($input['pickup_region_id']??0) || (int)($d['dropoff_region_id']??0)!==(int)($input['dropoff_region_id']??0) || (int)($d['vehicle_category_id']??0)!==(int)($input['vehicle_category_id']??0))continue;
   if(!empty($d['valid_from']) && $date->toDateString()<$d['valid_from'])continue;
   if(!empty($d['valid_until']) && $date->toDateString()>$d['valid_until'])continue;
   $matches[]=['id'=>$row->id,'name'=>$row->name]+$d;
  }
  usort($matches,fn($a,$b)=>(($b['priority']??0)<=>($a['priority']??0)) ?: ($b['id']<=>$a['id']));
  if(!$matches)throw ValidationException::withMessages(['tariff'=>'Seçilen güzergâh, kategori ve tarih için aktif tarife bulunamadı.']);
  $tariff=$matches[0];$cents=(int)round((float)$tariff['price']*100);$applied=[];
  $rules=DB::table('crm_records')->where('kind','price-rules')->where('is_active',true)->orderBy('id')->get();
  foreach($rules as $row){
   $r=json_decode($row->details,true);
   if(!empty($r['tariff_id']) && (int)$r['tariff_id']!==$tariff['id'])continue;
   if(!empty($r['valid_from']) && $date->toDateString()<$r['valid_from'])continue;
   if(!empty($r['valid_until']) && $date->toDateString()>$r['valid_until'])continue;
   if(!empty($r['min_pax']) && ($input['pax_count']??1)<$r['min_pax'])continue;
   $from=$r['time_from']??null;$to=$r['time_until']??null;$time=$date->format('H:i');
   if($from && $to && !($from<=$to ? ($time>=$from && $time<=$to) : ($time>=$from || $time<=$to)))continue;
   if(($r['mode']??'fixed')!=='percent'&&($r['currency']??'TRY')!==($tariff['currency']??'TRY'))continue;
   $delta=$r['mode']==='percent' ? (int)round($cents*(float)$r['value']/100) : (int)round((float)$r['value']*100);
   $cents+=$delta;$applied[]=['name'=>$row->name,'amount'=>$delta/100];
  }
  if($cents<0 || $cents>9999999999)throw ValidationException::withMessages(['price'=>'Kuralların hesapladığı tutar izin verilen aralık dışında.']);
  return ['price'=>$cents/100,'currency'=>$tariff['currency']??'TRY','tariff_id'=>$tariff['id'],'tariff_name'=>$tariff['name'],'rules'=>$applied];
 }
}
