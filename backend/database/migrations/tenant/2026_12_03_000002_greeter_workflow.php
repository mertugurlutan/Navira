<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
 public function up():void{Schema::table('jobs',function(Blueprint $t){$t->string('greeter_status',20)->default('pending');$t->timestamp('greeter_accepted_at')->nullable();$t->timestamp('greeter_absent_at')->nullable();});DB::table('jobs')->whereNotNull('greeted_at')->update(['greeter_status'=>'greeted']);}
 public function down():void{Schema::table('jobs',fn(Blueprint $t)=>$t->dropColumn(['greeter_status','greeter_accepted_at','greeter_absent_at']));}
};
