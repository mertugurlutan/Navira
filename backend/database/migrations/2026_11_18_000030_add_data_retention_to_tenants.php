<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// KVKK: per-firm retention of customer personal data on closed transfers. NULL = not decided yet
// (nothing is anonymized; readiness check and admin panel warn).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedSmallInteger('data_retention_months')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('data_retention_months'));
    }
};
