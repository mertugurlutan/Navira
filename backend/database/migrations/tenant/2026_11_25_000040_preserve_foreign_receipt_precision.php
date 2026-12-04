<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void{Schema::table('jobs',fn(Blueprint $t)=>$t->decimal('sale_paid_amount',12,2)->default(0));DB::table('jobs')->update(['sale_paid_amount'=>DB::raw('ROUND(paid_amount / exchange_rate, 2)')]);}
 public function down():void{Schema::table('jobs',fn(Blueprint $t)=>$t->dropColumn('sale_paid_amount'));}
};
