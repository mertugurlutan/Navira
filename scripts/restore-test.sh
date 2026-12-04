#!/usr/bin/env bash
# Proves the latest backup can be restored: verifies checksums, loads every dump into a
# throw-away database (restoretest_<name>), compares table counts with the live DB, drops it.
# Needs an account allowed to create/drop restoretest_% databases (artius_admin, see db-users.sql).
#
#   MYSQL_DEFAULTS_FILE=/etc/artius/admin.cnf BACKUP_DIR=/var/backups/artius scripts/restore-test.sh [set-dir]
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/artius}"
MYSQL="${MYSQL:-mysql}"
AUTH=()
[ -n "${MYSQL_DEFAULTS_FILE:-}" ] && AUTH=(--defaults-extra-file="$MYSQL_DEFAULTS_FILE")
[ -n "${MYSQL_USER:-}" ] && AUTH+=(--user="$MYSQL_USER")

SET="${1:-$(find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '20*' ! -name '*.partial' | sort | tail -1)}"
[ -d "$SET" ] || { echo "Yedek bulunamadı: $BACKUP_DIR" >&2; exit 1; }
echo "Kontrol edilen yedek: $SET"
if command -v sha256sum >/dev/null 2>&1; then
  (cd "$SET" && sha256sum --quiet -c SHA256SUMS)
else
  (cd "$SET" && shasum -a 256 -c SHA256SUMS)
fi
gzip -t "$SET/storage-app.tar.gz"

q() { "$MYSQL" "${AUTH[@]}" -N -B -e "$1"; }
failed=0
while read -r db; do
  [[ "$db" =~ ^[A-Za-z0-9_]+$ ]] || { echo "Geçersiz veritabanı adı" >&2; exit 1; }
  scratch="restoretest_${db}_$$"
  q "CREATE DATABASE \`$scratch\` CHARACTER SET utf8mb4"
  # Dumps contain CREATE DATABASE/USE for the original name; rewrite them to the scratch DB.
  gunzip -c "$SET/$db.sql.gz" \
    | sed -e "s/^CREATE DATABASE .*\`$db\`.*;\$//" -e "s/^USE \`$db\`;\$/USE \`$scratch\`;/" \
    | "$MYSQL" "${AUTH[@]}" "$scratch"
  restored=$(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$scratch'")
  live=$(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db'")
  q "DROP DATABASE \`$scratch\`"
  if [ "$restored" -gt 0 ] && { [ "$live" = 0 ] || [ "$restored" = "$live" ]; }; then
    echo "OK    $db ($restored tablo)"
  else
    echo "HATA  $db: geri yüklenen $restored tablo, canlı $live" >&2; failed=1
  fi
done < "$SET/databases.txt"

[ "$failed" = 0 ] && echo "Geri yükleme testi başarılı." || { echo "Geri yükleme testi BAŞARISIZ." >&2; exit 1; }
