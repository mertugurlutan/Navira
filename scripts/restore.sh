#!/usr/bin/env bash
# Restores ONE database from a plain or age-encrypted backup set, replacing its current contents.
#   BACKUP_AGE_IDENTITY_FILE=/secure/restore-key.txt scripts/restore.sh <backup-set> <database>
# Put the app in maintenance mode first (php artisan down). Uses the admin account.
set -euo pipefail

SET="${1:?yedek klasörü}"
DB="${2:?veritabanı adı}"
[[ "$DB" =~ ^[A-Za-z0-9_]+$ ]] || { echo "HATA: Geçersiz veritabanı adı." >&2; exit 2; }
[ -d "$SET" ] || { echo "HATA: Yedek klasörü bulunamadı." >&2; exit 1; }

MYSQL="${MYSQL:-mysql}"
AUTH=()
[ -n "${MYSQL_DEFAULTS_FILE:-}" ] && AUTH=(--defaults-extra-file="$MYSQL_DEFAULTS_FILE")
[ -n "${MYSQL_USER:-}" ] && AUTH+=(--user="$MYSQL_USER")

TMP=""
cleanup() {
  [ -z "$TMP" ] || rm -rf "$TMP"
}
trap cleanup EXIT

verify_checksums() {
  local directory="$1"
  if command -v sha256sum >/dev/null 2>&1; then
    (cd "$directory" && sha256sum --quiet -c SHA256SUMS)
  else
    (cd "$directory" && shasum -a 256 -c SHA256SUMS)
  fi
}

RESTORE_SET="$SET"
if [ -f "$SET/backup.tar.gz.age" ]; then
  command -v age >/dev/null 2>&1 || { echo "HATA: Şifreli yedeği açmak için age kurulu olmalı." >&2; exit 1; }
  [ -n "${BACKUP_AGE_IDENTITY_FILE:-}" ] && [ -r "$BACKUP_AGE_IDENTITY_FILE" ] || {
    echo "HATA: BACKUP_AGE_IDENTITY_FILE okunabilir bir age identity dosyasını göstermeli." >&2
    exit 1
  }
  verify_checksums "$SET"
  TMP="$(mktemp -d)"
  mkdir -p "$TMP/restored"
  age -d -i "$BACKUP_AGE_IDENTITY_FILE" -o "$TMP/backup.tar.gz" "$SET/backup.tar.gz.age"
  tar -xzf "$TMP/backup.tar.gz" -C "$TMP/restored"
  RESTORE_SET="$TMP/restored"
fi

[ -f "$RESTORE_SET/databases.txt" ] || { echo "HATA: databases.txt bulunamadı." >&2; exit 1; }
grep -Fxq "$DB" "$RESTORE_SET/databases.txt" || { echo "HATA: $DB yedek setinde bulunmuyor." >&2; exit 1; }
[ -f "$RESTORE_SET/$DB.sql.gz" ] || { echo "HATA: Yedekte $DB.sql.gz yok." >&2; exit 1; }
verify_checksums "$RESTORE_SET"
gzip -t "$RESTORE_SET/$DB.sql.gz"

read -r -p "'$DB' veritabanının mevcut içeriği silinip $SET yedeğiyle değiştirilecek. Devam için DB adını yazın: " answer
[ "$answer" = "$DB" ] || { echo "İptal edildi."; exit 1; }

# The dump includes CREATE DATABASE IF NOT EXISTS + USE; dropping first gives a clean restore.
"$MYSQL" "${AUTH[@]}" -e "DROP DATABASE IF EXISTS \`$DB\`"
gunzip -c "$RESTORE_SET/$DB.sql.gz" | "$MYSQL" "${AUTH[@]}"
echo "$DB geri yüklendi."
if [ -f "$RESTORE_SET/storage-app.tar.gz" ]; then
  echo "Dosya arşivi yedek setinde mevcut; bu komut yalnızca veritabanını geri yükler. Dosya geri yüklemesini ayrı kontrollü adımda yapın."
fi
