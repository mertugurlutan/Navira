<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('integration_api_tokens', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->index();
        });

        DB::table('integration_api_tokens')->whereNull('expires_at')->orderBy('id')->chunkById(500, function ($tokens): void {
            foreach ($tokens as $token) {
                $createdAt = $token->created_at ? \Illuminate\Support\Carbon::parse($token->created_at) : now();
                DB::table('integration_api_tokens')->where('id', $token->id)->update([
                    'expires_at' => $createdAt->copy()->addDays(365),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('integration_api_tokens', function (Blueprint $table): void {
            $table->dropIndex(['expires_at']);
            $table->dropColumn('expires_at');
        });
    }
};
