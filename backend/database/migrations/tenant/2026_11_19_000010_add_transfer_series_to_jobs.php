<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->uuid('series_id')->nullable()->index()->after('code');
            $table->unsignedSmallInteger('series_occurrence')->nullable()->after('series_id');
            $table->string('series_leg', 12)->default('single')->after('series_occurrence');
            $table->string('series_frequency', 10)->default('none')->after('series_leg');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropIndex(['series_id']);
            $table->dropColumn(['series_id', 'series_occurrence', 'series_leg', 'series_frequency']);
        });
    }
};
