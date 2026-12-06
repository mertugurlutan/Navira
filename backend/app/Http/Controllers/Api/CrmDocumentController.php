<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
class CrmDocumentController extends Controller {
 private function admin(Request $r):void {abort_unless($r->user()->role==='company_admin',403);}
 private function entity(string $entity,int $id):void{abort_unless(in_array($entity,['drivers','vehicles','crm_records']),404);abort_unless(DB::table($entity)->where('id',$id)->exists(),404);}
 public function index(Request $r){$this->admin($r);$v=$r->validate(['entity'=>'required|in:drivers,vehicles,crm_records','entity_id'=>'required|integer']);$this->entity($v['entity'],$v['entity_id']);$documents=DB::table('crm_documents')->where('entity',$v['entity'])->where('entity_id',$v['entity_id'])->orderByDesc('id')->get(['id','title','filename','mime','size','expires_on','created_at']);DB::table('personal_data_access_logs')->insert(['user_id'=>$r->user()->id,'action'=>'crm_document_list','detail'=>'entity:'.$v['entity'].';entity_id:'.$v['entity_id'],'record_count'=>$documents->count(),'ip'=>$r->ip(),'created_at'=>now()]);return response()->json(['data'=>$documents]);}
 public function store(Request $r){
  $this->admin($r);$d=$r->validate(['entity'=>'required|in:drivers,vehicles,crm_records','entity_id'=>'required|integer','title'=>'required|string|max:120','expires_on'=>'nullable|date_format:Y-m-d','file'=>'required|file|mimes:pdf,jpg,jpeg,png,webp|max:8192']);$this->entity($d['entity'],$d['entity_id']);
  $file=$r->file('file');$path=$file->store('crm/documents','local');abort_unless($path,500,'Dosya güvenli depolamaya kaydedilemedi.');
  try{$id=DB::table('crm_documents')->insertGetId(['entity'=>$d['entity'],'entity_id'=>$d['entity_id'],'title'=>$d['title'],'expires_on'=>$d['expires_on']??null,'path'=>$path,'filename'=>mb_substr(basename($file->getClientOriginalName()),0,240),'mime'=>$file->getMimeType(),'size'=>$file->getSize(),'created_at'=>now(),'updated_at'=>now()]);}catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}
  return response()->json(['data'=>['id'=>$id]],201);
 }
 public function download(Request $r,int $id){
  $this->admin($r);$d=DB::table('crm_documents')->where('id',$id)->first();abort_unless($d,404);abort_unless(Storage::disk('local')->exists($d->path),404);
  DB::table('personal_data_access_logs')->insert(['user_id'=>$r->user()->id,'action'=>'crm_document_download','detail'=>'document_id:'.$id,'record_count'=>1,'ip'=>$r->ip(),'created_at'=>now()]);
  return Storage::disk('local')->download($d->path,$d->filename,['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-store']);
 }
 public function destroy(Request $r,int $id){$this->admin($r);$d=DB::table('crm_documents')->where('id',$id)->first();abort_unless($d,404);DB::transaction(function()use($r,$d,$id){DB::table('crm_documents')->where('id',$id)->delete();DB::table('personal_data_access_logs')->insert(['user_id'=>$r->user()->id,'action'=>'crm_document_delete','detail'=>'document_id:'.$id,'record_count'=>1,'ip'=>$r->ip(),'created_at'=>now()]);});Storage::disk('local')->delete($d->path);return response()->json(['ok'=>true]);}
 public function alerts(Request $r){$this->admin($r);\App\Services\CrmExpiry::sync();return response()->json(['data'=>DB::table('crm_alerts')->whereNull('resolved_at')->orderBy('expires_on')->get()]);}
}
