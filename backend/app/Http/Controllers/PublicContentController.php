<?php
namespace App\Http\Controllers;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class PublicContentController extends Controller {
 public function show(Request $r,string $tenant,?string $slug=null){
  $company=Tenant::findOrFail($tenant);abort_unless($company->isActive(),404);
  return $company->run(function()use($company,$slug){
   $rows=DB::table('crm_records')->where('kind','site-content')->where('is_active',true)->where('details->published','yes')->when($slug,fn($q)=>$q->where('code',$slug))->orderByDesc('id')->get();
   if($slug)abort_if($rows->isEmpty(),404);
   $html='<!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($company->name).'</title><link rel="stylesheet" href="/app/content.css"><body><header><a href="/">'.e($company->name).'</a><a href="/login.html">Yönetim paneline giriş</a></header><main>';
   foreach($rows as $row){$d=json_decode($row->details,true);$url='/content/'.rawurlencode($company->id).'/'.rawurlencode($row->code);$html.='<article><p class="type">'.e($d['type']??'').'</p><h1><a href="'.e($url).'">'.e($row->name).'</a></h1><p>'.nl2br(e($d['summary']??'')).'</p>';if($slug && !empty($d['image_url']) && preg_match('~^https?://~i',$d['image_url'])) $html.='<img class="content-image" src="'.e($d['image_url']).'" alt="'.e($row->name).'" loading="lazy">';if($slug)$html.='<div>'.nl2br(e($d['body']??'')).'</div>';if(!empty($d['link_url'])&&preg_match('~^https?://~i',$d['link_url']))$html.='<p><a rel="noopener noreferrer" href="'.e($d['link_url']).'">İlgili bağlantı</a></p>';$html.='</article>';}
   if($rows->isEmpty())$html.='<p>Henüz yayınlanmış içerik yok.</p>';
   return response($html.'</main><footer>Navira</footer></body></html>',200,['Content-Type'=>'text/html; charset=UTF-8','Cache-Control'=>'no-store']);
  });
 }
}
