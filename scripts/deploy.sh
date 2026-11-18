#!/usr/bin/env bash
# Artius Transfer: run on the server after new code has been placed.
# Usage: scripts/deploy.sh            (PHP=/path/to/php to override)
# Order matters: tenant migrations must run before traffic hits new code,
# otherwise requests fail with "Unknown column" errors.
set -euo pipefail

PHP="${PHP:-php}"
cd "$(dirname "$0")/../backend"

"$PHP" artisan down --retry=15 || true
trap '"$PHP" artisan up || true' EXIT

if command -v composer >/dev/null 2>&1; then
  composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
fi

"$PHP" artisan config:clear                # migrations must see current .env
"$PHP" artisan db:migrate-all --force      # central + every firm DB, admin DB account
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan queue:restart || true       # workers pick up new code

"$PHP" artisan app:production-readiness
echo "Deploy tamamlandı."
