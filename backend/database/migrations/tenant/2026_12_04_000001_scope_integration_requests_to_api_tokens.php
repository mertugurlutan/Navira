<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('integration_requests', function (Blueprint $table) {
            // Existing rows have no reliable token owner; keep them as legacy records.
            $table->unsignedBigInteger('integration_api_token_id')->nullable()->after('id');
            $table->dropUnique('integration_requests_idempotency_key_unique');
            $table->unique(
                ['integration_api_token_id', 'idempotency_key'],
                'integration_requests_token_idempotency_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('integration_requests', function (Blueprint $table) {
            $table->dropUnique('integration_requests_token_idempotency_unique');
            $table->dropColumn('integration_api_token_id');
            $table->unique('idempotency_key');
        });
    }
};
