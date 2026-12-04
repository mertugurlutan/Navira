<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Job;
use App\Services\TransferImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class TransferImportController extends Controller {
 public function store(Request $r){
  abort_unless($r->user()->role==='company_admin',403);$r->validate(['file'=>'required|file|max:10240','commit'=>'nullable|boolean']);
  $parsed=TransferImport::read($r->file('file'));$keys=array_column($parsed['rows'],'import_key');$existing=Job::whereIn('import_key',$keys)->pluck('import_key')->all();
  if(!$r->boolean('commit')||$parsed['errors'])return response()->json(['data'=>['rows'=>$parsed['rows'],'errors'=>$parsed['errors'],'existing'=>count($existing),'new'=>count($parsed['rows'])-count($existing)]],$parsed['errors']?422:200);
  $count=DB::transaction(function()use($r,$parsed){DB::table('users')->orderBy('id')->lockForUpdate()->first();$count=0;
   foreach($parsed['rows'] as $d){if(Job::where('import_key',$d['import_key'])->exists())continue;$key=$d['import_key'];$status=$d['status'];unset($d['import_key'],$d['status']);$req=Request::create('/api/v1/jobs','POST',$d);$req->setUserResolver(fn()=>$r->user());$response=app(JobController::class)->store($req);$id=$response->getData(true)['data']['id'];$job=Job::findOrFail($id);$job->update(['import_key'=>$key]);if($status!=='created')$job->moveTo($status,$r->user(),null,null,'import');$count++;}return $count;
  });return response()->json(['data'=>['imported'=>$count,'skipped'=>count($parsed['rows'])-$count]],201);
 }
}
