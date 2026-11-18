#!/usr/bin/env bash
# Restores ONE database from a backup set, replacing its current contents.
#   scripts/restore.sh /var/backups/artius/20261118T023000Z tenantacme
# Put the app in maintenance mode first (php artisan down). Uses the admin account.
set -euo pipefail

SET="${1:?yedek klasörü}"; DB="${2:?veritabanı adı}"
MYSQL="${MYSQL:-mysql}"
AUTH=()
[ -n "${MYSQL_DEFAULTS_FILE:-}" ] && AUTH=(--defaults-extra-file="$MYSQL_DEFAULTS_FILE")
[ -n "${MYSQL_USER:-}" ] && AUTH+=(--user="$MYSQL_USER")

(cd "$SET" && sha256sum --quiet -c SHA256SUMS)
[ -f "$SET/$DB.sql.gz" ] || { echo "Yedekte $DB yok." >&2; exit 1; }
read -r -p "'$DB' veritabanının mevcut içeriği silinip $SET yedeğiyle değiştirilecek. Devam için DB adını yazın: " answer
[ "$answer" = "$DB" ] || { echo "İptal edildi."; exit 1; }

# The dump includes CREATE DATABASE IF NOT EXISTS + USE; dropping first gives a clean restore.
"$MYSQL" "${AUTH[@]}" -e "DROP DATABASE IF EXISTS \`$DB\`"
gunzip -c "$SET/$DB.sql.gz" | "$MYSQL" "${AUTH[@]}"
echo "$DB geri yüklendi. Dosyalar için: tar -C backend/storage/app -xzf $SET/storage-app.tar.gz"
