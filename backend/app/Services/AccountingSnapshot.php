<?php
namespace App\Services;
use App\Models\Job;
use App\Models\Driver;
use App\Http\Controllers\Api\CommercialController;
use Illuminate\Support\Facades\DB;
class AccountingSnapshot {
 public static function make():array {
  $entries=DB::table('crm_ledger as l')->leftJoin('crm_records as a','a.id','=','l.account_id')->leftJoin('users as u','u.id','=','l.created_by')->select('l.*','a.name as account_name','u.name as creator')->orderByDesc('l.occurred_on')->get();
  $accounts=DB::table('crm_records')->where('kind','accounts')->pluck('name','id');$drivers=Driver::with('user')->get();$balances=[];$obligations=[];
  $add=function($currency,$key,$cents)use(&$balances){$balances[$currency][$key]=($balances[$currency][$key]??0)+$cents;};
  $obligation=function($id,$type,$account,$driver,$job,$partner,$amount,$currency,$note,$date)use(&$obligations,$accounts){$obligations[]=['id'=>$id,'type'=>$type,'account_id'=>$account,'account_name'=>$accounts[$account]??null,'driver_id'=>$driver,'job_id'=>$job,'partner_id'=>$partner,'amount'=>$amount,'currency'=>$currency,'note'=>$note,'reference'=>null,'invoice_number'=>null,'creator'=>null,'occurred_on'=>$date,'reversed_at'=>null,'synthetic'=>true];};
  foreach(Job::where('request_pending',false)->get() as $j){$due=(int)round((($j->status==='cancelled'?0:$j->sale_amount)-CommercialMoney::paidForeign($j))*100);$add($j->sale_currency,'a'.($j->account_id?:'job'.$j->id),$due);if($due>0)$obligation('T-'.$j->id,'receivable',$j->account_id,null,$j->id,null,$due/100,$j->sale_currency,$j->code.' · Kalan transfer bedeli',$j->pickup_at->toDateString());}
  foreach(DB::table('crm_job_partners as p')->join('jobs as j','j.id','=','p.job_id')->where('j.request_pending',false)->select('p.*','j.status','j.code','j.pickup_at')->get() as $p){$paid=$entries->where('partner_id',$p->id)->whereNull('reversed_at')->sum('amount');$due=(int)round((($p->status==='cancelled'?0:$p->amount)-$paid)*100);$add($p->currency,'a'.$p->account_id,-$due);if($due>0)$obligation('P-'.$p->id,'payable',$p->account_id,null,null,$p->id,$due/100,$p->currency,$p->code.' · '.($p->role==='supplier'?'Tedarikçi':'Karşılamacı').' bedeli',substr($p->pickup_at,0,10));}
  foreach($entries as $e){if($e->reversed_at||$e->job_id||$e->partner_id||str_starts_with($e->type,'driver_'))continue;$sign=in_array($e->type,['receivable','payment'])?1:-1;$add($e->currency,'a'.$e->account_id,$sign*(int)round($e->amount*100));}
  foreach($drivers as $driver)foreach(['TRY','USD','EUR','GBP'] as $currency){$b=CommercialController::driverBalances($driver->id,$currency);$add($currency,'d'.$driver->id,-(int)round($b['balance']*100));if($b['balance']>0)$obligation('D-'.$driver->id.'-'.$currency,'payable',null,$driver->id,null,null,$b['balance'],$currency,'Kalan şoför hakedişi',now()->toDateString());}
  $summary=[];foreach(['TRY','USD','EUR','GBP'] as $currency){$values=$balances[$currency]??[];$receivable=array_sum(array_filter($values,fn($v)=>$v>0))/100;$payable=-array_sum(array_filter($values,fn($v)=>$v<0))/100;$summary[]=['currency'=>$currency,'receivable'=>$receivable,'payable'=>$payable,'net'=>$receivable-$payable];}
  $statements=[];foreach($balances as $currency=>$items)foreach($items as $key=>$amount){$name=str_starts_with($key,'d')?($drivers->firstWhere('id',(int)substr($key,1))?->user?->name??'Şoför'):($accounts[substr($key,1)]??'Bağlı olmayan transfer');if($amount!==0)$statements[]=['currency'=>$currency,'name'=>$name,'balance'=>$amount/100];}
  return ['data'=>$entries,'obligations'=>$obligations,'summary'=>$summary,'accounts'=>$statements];
 }
}
