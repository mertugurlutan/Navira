#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

command -v age >/dev/null 2>&1 || { echo "age is required for this test" >&2; exit 1; }
age-keygen -o "$TMP/identity" >/dev/null 2>&1
age-keygen -o "$TMP/wrong-identity" >/dev/null 2>&1
RECIPIENT="$(age-keygen -y "$TMP/identity")"

mkdir -p "$TMP/bin"
cat > "$TMP/bin/mysql" <<'MYSQL'
#!/usr/bin/env bash
set -euo pipefail
if [[ "$*" == *"information_schema.tables"* ]]; then
  echo "2"
  exit 0
fi
if [[ "$*" == *"DROP DATABASE IF EXISTS"* ]]; then
  echo "DROP" >> "$MYSQL_TEST_LOG"
  exit 0
fi
cat >/dev/null
echo "IMPORT" >> "$MYSQL_TEST_LOG"
MYSQL
chmod +x "$TMP/bin/mysql"
export MYSQL_TEST_LOG="$TMP/mysql.log"
: > "$MYSQL_TEST_LOG"

make_plain_set() {
  local directory="$1"
  mkdir -p "$directory"
  printf '%s\n' 'tenant_demo' > "$directory/databases.txt"
  printf '%s\n' 'CREATE TABLE restore_probe (id INT);' | gzip -9 > "$directory/tenant_demo.sql.gz"
  mkdir -p "$TMP/storage-fixture/app"
  printf 'storage restore probe\n' > "$TMP/storage-fixture/app/probe.txt"
  tar -C "$TMP/storage-fixture" -czf "$directory/storage-app.tar.gz" .
  (cd "$directory" && sha256sum -- *.gz databases.txt > SHA256SUMS)
}

# Encrypted restore: archive contains the normal plaintext set plus its inner checksum manifest.
make_plain_set "$TMP/encrypted-source"
tar -C "$TMP/encrypted-source" -czf "$TMP/backup.tar.gz" .
mkdir -p "$TMP/encrypted-set"
age -r "$RECIPIENT" -o "$TMP/encrypted-set/backup.tar.gz.age" "$TMP/backup.tar.gz"
(cd "$TMP/encrypted-set" && sha256sum -- backup.tar.gz.age > SHA256SUMS)
printf '%s\n' 'age-encrypted-v1' > "$TMP/encrypted-set/ENCRYPTED"

printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" BACKUP_AGE_IDENTITY_FILE="$TMP/identity" \
  bash "$ROOT/scripts/restore.sh" "$TMP/encrypted-set" tenant_demo
grep -q '^DROP must fail before any destructive database command is issued.
: > "$MYSQL_TEST_LOG"
if printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" BACKUP_AGE_IDENTITY_FILE="$TMP/wrong-identity" \
  bash "$ROOT/scripts/restore.sh" "$TMP/encrypted-set" tenant_demo >/dev/null 2>&1; then
  echo "Wrong age identity unexpectedly restored the database" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

# Plaintext legacy backup sets remain supported.
make_plain_set "$TMP/plain-set"
printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" \
  bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" tenant_demo
grep -q '^DROP are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
 "$MYSQL_TEST_LOG"
grep -q '^IMPORT must fail before any destructive database command is issued.
: > "$MYSQL_TEST_LOG"
if printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" BACKUP_AGE_IDENTITY_FILE="$TMP/wrong-identity" \
  bash "$ROOT/scripts/restore.sh" "$TMP/encrypted-set" tenant_demo >/dev/null 2>&1; then
  echo "Wrong age identity unexpectedly restored the database" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

# Plaintext legacy backup sets remain supported.
make_plain_set "$TMP/plain-set"
printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" \
  bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" tenant_demo
grep -q '^DROP$' "$MYSQL_TEST_LOG"
grep -q '^IMPORT$' "$MYSQL_TEST_LOG"

# Database identifiers are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
 "$MYSQL_TEST_LOG"
BACKUP_AGE_IDENTITY_FILE="$TMP/identity" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore-test.sh" "$TMP/encrypted-set"

# A wrong identity must fail before any destructive database command is issued.
: > "$MYSQL_TEST_LOG"
if printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" BACKUP_AGE_IDENTITY_FILE="$TMP/wrong-identity" \
  bash "$ROOT/scripts/restore.sh" "$TMP/encrypted-set" tenant_demo >/dev/null 2>&1; then
  echo "Wrong age identity unexpectedly restored the database" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

# Plaintext legacy backup sets remain supported.
make_plain_set "$TMP/plain-set"
printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" \
  bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" tenant_demo
grep -q '^DROP$' "$MYSQL_TEST_LOG"
grep -q '^IMPORT$' "$MYSQL_TEST_LOG"

# Database identifiers are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
 "$MYSQL_TEST_LOG"
grep -q '^IMPORT are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
 "$MYSQL_TEST_LOG"
grep -q '^IMPORT must fail before any destructive database command is issued.
: > "$MYSQL_TEST_LOG"
if printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" BACKUP_AGE_IDENTITY_FILE="$TMP/wrong-identity" \
  bash "$ROOT/scripts/restore.sh" "$TMP/encrypted-set" tenant_demo >/dev/null 2>&1; then
  echo "Wrong age identity unexpectedly restored the database" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

# Plaintext legacy backup sets remain supported.
make_plain_set "$TMP/plain-set"
printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" \
  bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" tenant_demo
grep -q '^DROP$' "$MYSQL_TEST_LOG"
grep -q '^IMPORT$' "$MYSQL_TEST_LOG"

# Database identifiers are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
 "$MYSQL_TEST_LOG"
BACKUP_AGE_IDENTITY_FILE="$TMP/identity" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore-test.sh" "$TMP/encrypted-set"

# A wrong identity must fail before any destructive database command is issued.
: > "$MYSQL_TEST_LOG"
if printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" BACKUP_AGE_IDENTITY_FILE="$TMP/wrong-identity" \
  bash "$ROOT/scripts/restore.sh" "$TMP/encrypted-set" tenant_demo >/dev/null 2>&1; then
  echo "Wrong age identity unexpectedly restored the database" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

# Plaintext legacy backup sets remain supported.
make_plain_set "$TMP/plain-set"
printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" \
  bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" tenant_demo
grep -q '^DROP$' "$MYSQL_TEST_LOG"
grep -q '^IMPORT$' "$MYSQL_TEST_LOG"

# Database identifiers are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
 "$MYSQL_TEST_LOG"
MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore-test.sh" "$TMP/plain-set"

# Database identifiers are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
 "$MYSQL_TEST_LOG"
grep -q '^IMPORT must fail before any destructive database command is issued.
: > "$MYSQL_TEST_LOG"
if printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" BACKUP_AGE_IDENTITY_FILE="$TMP/wrong-identity" \
  bash "$ROOT/scripts/restore.sh" "$TMP/encrypted-set" tenant_demo >/dev/null 2>&1; then
  echo "Wrong age identity unexpectedly restored the database" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

# Plaintext legacy backup sets remain supported.
make_plain_set "$TMP/plain-set"
printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" \
  bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" tenant_demo
grep -q '^DROP$' "$MYSQL_TEST_LOG"
grep -q '^IMPORT$' "$MYSQL_TEST_LOG"

# Database identifiers are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
 "$MYSQL_TEST_LOG"
BACKUP_AGE_IDENTITY_FILE="$TMP/identity" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore-test.sh" "$TMP/encrypted-set"

# A wrong identity must fail before any destructive database command is issued.
: > "$MYSQL_TEST_LOG"
if printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" BACKUP_AGE_IDENTITY_FILE="$TMP/wrong-identity" \
  bash "$ROOT/scripts/restore.sh" "$TMP/encrypted-set" tenant_demo >/dev/null 2>&1; then
  echo "Wrong age identity unexpectedly restored the database" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

# Plaintext legacy backup sets remain supported.
make_plain_set "$TMP/plain-set"
printf 'tenant_demo\n' | PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" \
  bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" tenant_demo
grep -q '^DROP$' "$MYSQL_TEST_LOG"
grep -q '^IMPORT$' "$MYSQL_TEST_LOG"

# Database identifiers are validated before any MySQL command is executed.
: > "$MYSQL_TEST_LOG"
if PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" bash "$ROOT/scripts/restore.sh" "$TMP/plain-set" 'tenant_demo;DROP' >/dev/null 2>&1; then
  echo "Invalid database identifier unexpectedly accepted" >&2
  exit 1
fi
[ ! -s "$MYSQL_TEST_LOG" ]

echo "Encrypted and plaintext manual restore tests passed."
