<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('database.admin_connection') ?: config('tenancy.database.central_connection'))
            ->table('integration_api_tokens', function (Blueprint $table): void {
                $table->text('signature_secret')->nullable()->after('token_hash');
            });
    }

    public function down(): void
    {
        Schema::connection(config('database.admin_connection') ?: config('tenancy.database.central_connection'))
            ->table('integration_api_tokens', function (Blueprint $table): void {
                $table->dropColumn('signature_secret');
            });
    }
};
