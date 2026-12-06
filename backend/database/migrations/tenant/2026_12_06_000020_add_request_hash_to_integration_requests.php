<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_requests', function (Blueprint $table): void {
            // Nullable for records created before payload binding was introduced.
            $table->char('request_hash', 64)->nullable()->after('idempotency_key');
        });
    }

    public function down(): void
    {
        Schema::table('integration_requests', function (Blueprint $table): void {
            $table->dropColumn('request_hash');
        });
    }
};
