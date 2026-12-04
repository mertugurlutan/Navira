<?php
namespace App\Services;
use Illuminate\Validation\ValidationException;
class CommercialMoney {
 public static function normalize(array $data,array $old=[]):array{
  $currency=$data['sale_currency']??$old['sale_currency']??'TRY';
  $rate=$currency==='TRY'?1:(float)($data['exchange_rate']??$old['exchange_rate']??0);
  if($rate<=0)throw ValidationException::withMessages(['exchange_rate'=>'1 birim dövizin TRY karşılığını girin.']);
  if($data['auto_price']??false){$quote=CrmPricing::quote(array_merge($old,$data,['sale_currency'=>$currency]));$data['sale_amount']=$quote['price'];}
  if($currency==='TRY'){$amount=$data['sale_amount']??$data['price']??$old['price']??null;}
  else {$amount=$data['sale_amount']??$old['sale_amount']??null;if($amount===null)throw ValidationException::withMessages(['sale_amount'=>'Dövizli satış bedelini girin.']);}
  $base=$amount===null?null:round((float)$amount*$rate,2);
  if($base!==null&&($base<0||((float)$amount>0&&$base<0.01)||$base>99999999.99))throw ValidationException::withMessages(['sale_amount'=>'TRY karşılığı izin verilen tutarı aşıyor.']);
  return array_merge($data,['sale_currency'=>$currency,'exchange_rate'=>$rate,'sale_amount'=>$amount,'price'=>$base]);
 }
 public static function paidForeign($job):float{return ($job->sale_currency==='TRY'?(float)$job->paid_amount:(float)$job->sale_paid_amount);}
}
