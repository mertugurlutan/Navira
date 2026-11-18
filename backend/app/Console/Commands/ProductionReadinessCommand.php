<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ProductionReadinessCommand extends Command
{
    protected $signature = 'app:production-readiness';
    protected $description = 'Check the application configuration before production deployment';

    private function logLevelIsSafe(): bool
    {
        $name = (string) config('logging.default');
        $channel = config('logging.channels.'.$name, []);
        $names = ($channel['driver'] ?? null) === 'stack' ? ($channel['channels'] ?? []) : [$name];

        foreach ($names as $channelName) {
            if (in_array(strtolower((string) config('logging.channels.'.$channelName.'.level', 'debug')), ['debug', 'trace'], true)) {
                return false;
            }
        }

        return true;
    }

    public function handle(): int
    {
        $checks = [
            'APP_ENV is production' => app()->environment('production'),
            'APP_DEBUG is disabled' => !config('app.debug'),
            'APP_URL uses HTTPS and a real domain' => str_starts_with((string) config('app.url'), 'https://') && !str_contains((string) config('app.url'), 'example.com'),
            'APP_KEY is configured' => str_starts_with((string) config('app.key'), 'base64:') && strlen((string) config('app.key')) >= 40,
            'Database driver is MySQL or MariaDB' => in_array(config('database.default'), ['mysql', 'mariadb'], true),
            'Database username is not root' => config('database.connections.'.config('database.default').'.username') !== 'root',
            'Database password is set and not a placeholder' => strlen((string) config('database.connections.'.config('database.default').'.password')) >= 24 && !str_contains((string) config('database.connections.'.config('database.default').'.password'), 'REPLACE_WITH'),
            'Google Places API key is configured' => strlen((string) config('services.google_places.key')) >= 20 && !str_contains((string) config('services.google_places.key'), 'REPLACE_WITH'),
            'Session cookies require HTTPS' => (bool) config('session.secure'),
            'Session data is encrypted' => (bool) config('session.encrypt'),
            'API token lifetime is 30 days or less' => (int) config('sanctum.expiration') > 0 && (int) config('sanctum.expiration') <= 43200,
            'Log level is not debug' => $this->logLevelIsSafe(),
        ];

        $failed = false;
        foreach ($checks as $label => $passed) {
            $passed ? $this->line("<fg=green>PASS</> {$label}") : $this->error("FAIL {$label}");
            $failed = $failed || !$passed;
        }

        if ($failed) {
            $this->newLine();
            $this->warn('Üretim ayarlarını düzeltin ve önbelleği temizleyip yeniden kontrol edin: php artisan config:clear');
            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Temel uygulama kontrolleri geçti. Sunucu güvenlik duvarı, TLS, yedekleme ve DB yetkilerini ayrıca doğrulayın.');
        return self::SUCCESS;
    }
}
