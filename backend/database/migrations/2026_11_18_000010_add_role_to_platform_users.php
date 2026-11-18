<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Platform management has exactly one role; the column makes it explicit and checkable.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_users', function (Blueprint $table) {
            $table->string('role', 30)->default('platform_admin')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('platform_users', fn (Blueprint $table) => $table->dropColumn('role'));
    }
};
