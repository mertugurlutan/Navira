#!/usr/bin/env bash
set -euo pipefail
umask 077

# Optional root-owned shell environment file for manual/cron migration runs.
if [ -n "\${BACKUP_ENV_FILE:-}" ]; then
  [ -r "$BACKUP_ENV_FILE" ] || { echo "HATA: BACKUP_ENV_FILE okunamıyor: $BACKUP_ENV_FILE" >&2; exit 1; }
  set -a
  # shellcheck disable=SC1090
  . "$BACKUP_ENV_FILE"
  set +a
fi

SET="\${1:-}"
[ -n "$SET" ] || { echo "Kullanım: BACKUP_AGE_RECIPIENT=age1... bash scripts/encrypt-existing-backup.sh <backup-set-directory>" >&2; exit 2; }
[ -d "$SET" ] || { echo "HATA: Yedek dizini bulunamadı: $SET" >&2; exit 1; }
case "$SET" in
  *.partial) echo "HATA: Kısmi yedek dizini dönüştürülemez." >&2; exit 1 ;;
esac

: "\${BACKUP_AGE_RECIPIENT:?BACKUP_AGE_RECIPIENT tanımlanmalı}"
command -v age >/dev/null 2>&1 || { echo "HATA: Şifreleme için age komutu kurulu olmalı." >&2; exit 1; }

ARCHIVE="$SET/backup.tar.gz.age"
if [ -f "$ARCHIVE" ]; then
  if [ -f "$SET/ENCRYPTED" ]; then
    if command -v sha256sum >/dev/null 2>&1; then
      (cd "$SET" && sha256sum --quiet -c SHA256SUMS)
    else
      (cd "$SET" && shasum -a 256 -c SHA256SUMS)
    fi
    [ ! -f "$SET/storage-app.tar.gz" ] && [ ! -f "$SET/databases.txt" ] \
      && [ -z "$(find "$SET" -maxdepth 1 -type f -name '*.sql.gz' -print -quit)" ] \
      || { echo "HATA: Şifreli işaretli yedekte plaintext dosyalar var; elle inceleyin." >&2; exit 1; }
    echo "Yedek zaten şifreli ve checksum doğrulandı: $SET"
    exit 0
  fi
  echo "HATA: Şifreli arşiv var ancak ENCRYPTED işareti yok; üzerine yazılmadı." >&2
  exit 1
fi

[ -f "$SET/storage-app.tar.gz" ] || { echo "HATA: storage-app.tar.gz bulunamadı." >&2; exit 1; }
[ -f "$SET/databases.txt" ] || { echo "HATA: databases.txt bulunamadı." >&2; exit 1; }
find "$SET" -maxdepth 1 -type f -name '*.sql.gz' -print -quit | grep -q . \
  || { echo "HATA: SQL dump dosyası bulunamadı." >&2; exit 1; }

if command -v sha256sum >/dev/null 2>&1; then
  (cd "$SET" && sha256sum --quiet -c SHA256SUMS)
else
  (cd "$SET" && shasum -a 256 -c SHA256SUMS)
fi

for dump in "$SET"/*.sql.gz; do
  [ -f "$dump" ] && gzip -t "$dump"
done
gzip -t "$SET/storage-app.tar.gz"

PARENT="$(dirname "$SET")"
BASE="$(basename "$SET")"
BUNDLE="$(mktemp "$PARENT/.\${BASE}.bundle.XXXXXX")"
AGE_TMP="$(mktemp "$SET/.backup.tar.gz.age.XXXXXX")"
rm -f "$AGE_TMP"
cleanup() {
  rm -f "$BUNDLE" "$AGE_TMP"
}
trap cleanup EXIT

tar -C "$SET" -czf "$BUNDLE" .
age -r "$BACKUP_AGE_RECIPIENT" -o "$AGE_TMP" "$BUNDLE"
[ -s "$AGE_TMP" ] || { echo "HATA: age boş arşiv oluşturdu." >&2; exit 1; }
mv "$AGE_TMP" "$ARCHIVE"

# Delete plaintext only after a complete encrypted archive has been produced.
rm -f "$SET"/*.sql.gz "$SET/storage-app.tar.gz" "$SET/databases.txt" "$SET/SHA256SUMS"
if command -v sha256sum >/dev/null 2>&1; then
  (cd "$SET" && sha256sum -- backup.tar.gz.age > SHA256SUMS)
else
  (cd "$SET" && shasum -a 256 backup.tar.gz.age > SHA256SUMS)
fi
printf '%s\n' 'age-encrypted-v1' > "$SET/ENCRYPTED"

trap - EXIT
cleanup
echo "Eski yedek şifrelendi; plaintext dump ve storage arşivi kaldırıldı: $SET"
echo "Not: Ayrı restore ortamında BACKUP_AGE_IDENTITY_FILE ile scripts/restore-test.sh çalıştırın."
