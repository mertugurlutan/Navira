#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$TMP/bin" "$TMP/backup"
printf 'CREATE DATABASE %s;\nUSE %s;\n' '`tenant_demo`' '`tenant_demo`' | gzip -c > "$TMP/backup/tenant_demo.sql.gz"
mkdir -p "$TMP/storage-fixture/private"
printf 'storage fixture\\n' > "$TMP/storage-fixture/private/sample.txt"
tar -C "$TMP/storage-fixture" -czf "$TMP/backup/storage-app.tar.gz" .
printf 'tenant_demo\n' > "$TMP/backup/databases.txt"
(cd "$TMP/backup" && sha256sum -- *.gz databases.txt > SHA256SUMS)

cat > "$TMP/bin/mysql" <<'MYSQL'
#!/usr/bin/env bash
set -euo pipefail
args="$*"
if [[ "$args" == *"CREATE DATABASE"* ]]; then
  echo "CREATE $args" >> "$MYSQL_LOG"
  exit 0
fi
if [[ "$args" == *"DROP DATABASE"* ]]; then
  echo "DROP $args" >> "$MYSQL_LOG"
  [ "${FAIL_DROP:-0}" != 1 ]
  exit
fi
if [[ "$args" == *"information_schema.tables"* ]]; then
  echo 1
  exit 0
fi
if [[ "$args" == *"restoretest_tenant_demo_"* ]]; then
  # Consume the SQL stream so sed/gunzip do not receive SIGPIPE under pipefail.
  cat >/dev/null
  echo "IMPORT $args" >> "$MYSQL_LOG"
  [ "${FAIL_IMPORT:-0}" != 1 ]
  exit
fi
exit 0
MYSQL
cat > "$TMP/bin/age" <<'AGE'
#!/usr/bin/env bash
set -euo pipefail
[ "$1" = "-d" ]
shift
[ "$1" = "-i" ]
[ "$2" = "$BACKUP_AGE_IDENTITY_FILE" ]
shift 2
[ "$1" = "-o" ]
output="$2"
input="$3"
cp "$input" "$output"
AGE
chmod +x "$TMP/bin/mysql" "$TMP/bin/age"

export MYSQL="$TMP/bin/mysql"
export MYSQL_LOG="$TMP/mysql.log"
export PATH="$TMP/bin:$PATH"
export BACKUP_DIR="$TMP"

# Successful restore-test removes its scratch database.
bash "$ROOT/scripts/restore-test.sh" "$TMP/backup" >/dev/null
grep -q '^CREATE ' "$MYSQL_LOG"
grep -q '^DROP ' "$MYSQL_LOG"

# Encrypted archive restore must verify its checksum, decrypt, extract and import the payload.
mkdir -p "$TMP/encrypted"
tar -C "$TMP/backup" -czf "$TMP/encrypted/backup.tar.gz" .
cp "$TMP/encrypted/backup.tar.gz" "$TMP/encrypted/backup.tar.gz.age"
(cd "$TMP/encrypted" && sha256sum -- backup.tar.gz.age > SHA256SUMS)
printf 'age-encrypted-v1\\n' > "$TMP/encrypted/ENCRYPTED"
printf 'test identity\\n' > "$TMP/age-identity"
export BACKUP_AGE_IDENTITY_FILE="$TMP/age-identity"
: > "$MYSQL_LOG"
bash "$ROOT/scripts/restore-test.sh" "$TMP/encrypted" >/dev/null
grep -q '^CREATE ' "$MYSQL_LOG"
grep -q '^DROP ' "$MYSQL_LOG"

# Failed SQL import must still remove the scratch database and keep the failure status.
: > "$MYSQL_LOG"
if FAIL_IMPORT=1 bash "$ROOT/scripts/restore-test.sh" "$TMP/backup" >/dev/null 2>&1; then
  echo "Expected restore-test to fail when SQL import fails" >&2
  exit 1
fi
grep -q '^DROP ' "$MYSQL_LOG"

# Cleanup failure must be reported and must make an otherwise successful run fail.
: > "$MYSQL_LOG"
if FAIL_DROP=1 bash "$ROOT/scripts/restore-test.sh" "$TMP/backup" >/dev/null 2>"$TMP/cleanup.err"; then
  echo "Expected restore-test to fail when scratch database cleanup fails" >&2
  exit 1
fi
grep -q 'Geçici veritabanı temizlenemedi' "$TMP/cleanup.err"

echo "Restore-test scratch database cleanup tests passed."
