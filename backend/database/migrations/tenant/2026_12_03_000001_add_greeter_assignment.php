<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{Schema::table('jobs',function(Blueprint $t){$t->foreignId('greeter_user_id')->nullable()->constrained('users')->nullOnDelete();$t->string('meeting_point',300)->nullable();$t->string('greeter_note',1000)->nullable();$t->timestamp('greeted_at')->nullable();});}
 public function down():void{Schema::table('jobs',function(Blueprint $t){$t->dropForeign(['greeter_user_id']);$t->dropColumn(['greeter_user_id','meeting_point','greeter_note','greeted_at']);});}
};
