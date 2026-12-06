#!/usr/bin/env bash
# Artius Transfer: nightly backup of the central DB, every firm DB and uploaded files.
#
#   MYSQL_DEFAULTS_FILE=/etc/artius/backup.cnf BACKUP_DIR=/var/backups/artius scripts/backup.sh
#
# MYSQL_DEFAULTS_FILE  my.cnf with [client] user/password of artius_backup (deploy/db-users.sql);
#                      keeps the password out of the process list. Unset = current user's defaults.
# BACKUP_ENV_FILE      optional root-owned shell env file for cron (loaded before other settings)
# BACKUP_DIR           target directory (default /var/backups/artius)
# RETENTION_DAYS       delete backup sets older than this (default 14)
# BACKUP_POST_HOOK     optional command run with the new set's path, e.g. to copy it off-site
# MYSQL / MYSQLDUMP    client binaries (default from PATH; XAMPP: /opt/lampp/bin/...)
set -euo pipefail
umask 077

# Cron does not inherit Laravel's .env. Use a dedicated root-owned shell env file.
if [ -n "${BACKUP_ENV_FILE:-}" ]; then
  [ -r "$BACKUP_ENV_FILE" ] || { echo "HATA: BACKUP_ENV_FILE okunamıyor: $BACKUP_ENV_FILE" >&2; exit 1; }
  set -a
  # shellcheck disable=SC1090
  . "$BACKUP_ENV_FILE"
  set +a
fi

BACKUP_DIR="${BACKUP_DIR:-/var/backups/artius}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
MYSQL="${MYSQL:-mysql}"
MYSQLDUMP="${MYSQLDUMP:-mysqldump}"
CENTRAL_DB="${CENTRAL_DB:-artius_central}"
TENANT_PREFIX="${TENANT_PREFIX:-tenant}"
APP_STORAGE="$(cd "$(dirname "$0")/../backend/storage" && pwd)"

AUTH=()
[ -n "${MYSQL_DEFAULTS_FILE:-}" ] && AUTH+=(--defaults-extra-file="$MYSQL_DEFAULTS_FILE")
[ -n "${MYSQL_USER:-}" ] && AUTH+=(--user="$MYSQL_USER")

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
SET="$BACKUP_DIR/$STAMP"
WORK="$SET.partial"
BUNDLE="$BACKUP_DIR/.${STAMP}.bundle.tar.gz"
mkdir -p "$WORK"
trap 'rm -rf "$WORK"; rm -f "$BUNDLE"' EXIT

TENANTS=()
while IFS= read -r tenant_db; do
  [ -n "$tenant_db" ] && TENANTS+=("$tenant_db")
done < <("$MYSQL" "${AUTH[@]}" -N -B -e "SHOW DATABASES LIKE '${TENANT_PREFIX}%'")
DBS=("$CENTRAL_DB" "${TENANTS[@]}")

for db in "${DBS[@]}"; do
  # --single-transaction: consistent InnoDB snapshot without locking the API. The app uses no
  # stored routines or events, so they are not dumped.
  "$MYSQLDUMP" "${AUTH[@]}" --single-transaction --quick --triggers \
    --hex-blob --default-character-set=utf8mb4 --databases "$db" | gzip -9 > "$WORK/$db.sql.gz"
  echo "dump: $db"
done

# Include each tenant's uploaded files, not only central storage/app.
STORAGE_ITEMS=(app)
shopt -s nullglob
for tenant_storage in "$APP_STORAGE"/tenant*/app; do
  STORAGE_ITEMS+=("${tenant_storage#"$APP_STORAGE"/}")
done
tar -C "$APP_STORAGE" -czf "$WORK/storage-app.tar.gz" "${STORAGE_ITEMS[@]}"
printf '%s\n' "${DBS[@]}" > "$WORK/databases.txt"
if command -v sha256sum >/dev/null 2>&1; then
  (cd "$WORK" && sha256sum -- *.gz databases.txt > SHA256SUMS)
else
  (cd "$WORK" && shasum -a 256 *.gz databases.txt > SHA256SUMS)
fi

# Production can require encryption. age uses a public recipient on the backup host;
# the matching identity stays outside the host and is only needed for restore.
if [[ "${BACKUP_ENCRYPTION_REQUIRED:-0}" =~ ^(1|true|TRUE|yes|YES|on|ON)$ ]] && [ -z "${BACKUP_AGE_RECIPIENT:-}" ]; then
  echo "HATA: BACKUP_ENCRYPTION_REQUIRED=1 ancak BACKUP_AGE_RECIPIENT tanımlı değil." >&2
  exit 1
fi
if [ -n "${BACKUP_AGE_RECIPIENT:-}" ]; then
  command -v age >/dev/null 2>&1 || { echo "HATA: Şifreli yedek için age komutu kurulu olmalı." >&2; exit 1; }
  tar -C "$WORK" -czf "$BUNDLE" .
  age -r "$BACKUP_AGE_RECIPIENT" -o "$WORK/backup.tar.gz.age" "$BUNDLE"
  rm -f "$BUNDLE"
  rm -f "$WORK"/*.sql.gz "$WORK/storage-app.tar.gz" "$WORK/databases.txt" "$WORK/SHA256SUMS"
  if command -v sha256sum >/dev/null 2>&1; then
    (cd "$WORK" && sha256sum -- backup.tar.gz.age > SHA256SUMS)
  else
    (cd "$WORK" && shasum -a 256 backup.tar.gz.age > SHA256SUMS)
  fi
  printf '%s\n' 'age-encrypted-v1' > "$WORK/ENCRYPTED"
fi

mv "$WORK" "$SET"
trap - EXIT

# The backup is not considered successful until the optional off-site copy has completed.
# With set -e, a failing hook exits here and leaves the previous success marker untouched.
if [ -n "${BACKUP_POST_HOOK:-}" ]; then
  $BACKUP_POST_HOOK "$SET"
fi

date -u +%Y-%m-%dT%H:%M:%SZ > "$BACKUP_DIR/last_success"
echo "Yedek hazır: $SET (${#DBS[@]} veritabanı)"

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '20*' -mtime +"$RETENTION_DAYS" -exec rm -rf {} +
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '*.partial' -mtime +1 -exec rm -rf {} +
