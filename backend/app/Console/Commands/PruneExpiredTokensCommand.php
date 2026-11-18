<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deletes expired API tokens. Sanctum's own sanctum:prune-expired only sees the
 * central DB, while firm tokens live in each tenant database.
 */
class PruneExpiredTokensCommand extends Command
{
    protected $signature = 'tokens:prune-expired';
    protected $description = 'Delete expired Sanctum tokens in every firm DB and expired platform tokens';

    public function handle(): int
    {
        $minutes = (int) config('sanctum.expiration');
        $now = now();

        $platform = DB::table('platform_access_tokens')->where('expires_at', '<', $now)->delete();
        $this->line("platform: {$platform} token silindi");

        $failed = false;
        foreach (Tenant::query()->cursor() as $tenant) {
            try {
                $deleted = $tenant->run(function () use ($minutes, $now) {
                    return DB::table('personal_access_tokens')
                        ->where(function ($query) use ($minutes, $now) {
                            $query->where('expires_at', '<', $now);
                            if ($minutes > 0) {
                                $query->orWhere('created_at', '<', $now->copy()->subMinutes($minutes));
                            }
                        })->delete();
                });
                $this->line("{$tenant->id}: {$deleted} token silindi");
            } catch (\Throwable $exception) {
                $failed = true;
                report($exception);
                $this->error("{$tenant->id}: temizlenemedi");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
