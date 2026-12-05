<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    /**
     * Twelve months is Navira's default operational passenger-data retention
     * period. This is a product policy choice, not a statutory KVKK duration.
     * Accounting and legally mandated transport records remain subject to their
     * own retention schedules and must not be deleted by this setting.
     */
    public function up(): void
    {
        DB::table('tenants')->whereNull('data_retention_months')
            ->update(['data_retention_months' => 12]);

        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedSmallInteger('data_retention_months')->default(12)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedSmallInteger('data_retention_months')->nullable()->default(null)->change();
        });
    }
};
