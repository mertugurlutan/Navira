#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$TMP/repo/scripts" "$TMP/repo/backend/storage/app" "$TMP/bin" "$TMP/backups"
cp "$ROOT/scripts/backup.sh" "$TMP/repo/scripts/backup.sh"
printf 'fixture\n' > "$TMP/repo/backend/storage/app/fixture.txt"

cat > "$TMP/bin/mysql" <<'STUB'
#!/usr/bin/env bash
# No tenant databases in this isolated test.
exit 0
STUB
cat > "$TMP/bin/mysqldump" <<'STUB'
#!/usr/bin/env bash
printf 'CREATE DATABASE fixture;\n'
STUB
cat > "$TMP/bin/age" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
if [ "$1" = "-r" ]; then
  shift
  [ "$1" = "age1testrecipient" ]
  shift
  [ "$1" = "-o" ]
  output="$2"
  input="$3"
  cp "$input" "$output"
elif [ "$1" = "-d" ]; then
  shift
  [ "$1" = "-i" ]
  shift
  [ "$1" = "$AGE_TEST_IDENTITY" ]
  shift
  [ "$1" = "-o" ]
  output="$2"
  input="$3"
  cp "$input" "$output"
else
  exit 2
fi
STUB
chmod +x "$TMP/bin/mysql" "$TMP/bin/mysqldump" "$TMP/bin/age"

HOOK="$TMP/hook.sh"
cat > "$HOOK" <<'HOOK'
#!/usr/bin/env bash
set -euo pipefail
[ -d "$1" ]
[ ! -e "$BACKUP_DIR/last_success" ] || [ "${EXPECT_OLD_MARKER:-0}" = 1 ]
[ -f "$1/storage-app.tar.gz" ]
HOOK
chmod +x "$HOOK"

env PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" MYSQLDUMP="$TMP/bin/mysqldump" \
  BACKUP_DIR="$TMP/backups" BACKUP_POST_HOOK="$HOOK" \
  bash "$TMP/repo/scripts/backup.sh" >/dev/null
[ -s "$TMP/backups/last_success" ]

# Encryption mode must leave only an encrypted archive, never plaintext SQL or storage.
ENCRYPTED_HOOK="$TMP/encrypted-hook.sh"
cat > "$ENCRYPTED_HOOK" <<'HOOK'
#!/usr/bin/env bash
set -euo pipefail
[ -f "$1/backup.tar.gz.age" ]
[ -f "$1/ENCRYPTED" ]
[ ! -f "$1/artius_central.sql.gz" ]
[ ! -f "$1/storage-app.tar.gz" ]
HOOK
chmod +x "$ENCRYPTED_HOOK"
mkdir -p "$TMP/encrypted-backups" "$TMP/enforcement-backups"
if env PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" MYSQLDUMP="$TMP/bin/mysqldump" \
  BACKUP_DIR="$TMP/enforcement-backups" BACKUP_ENCRYPTION_REQUIRED=true \
  bash "$TMP/repo/scripts/backup.sh" >/dev/null 2>&1; then
  echo "Expected required encryption to reject a missing age recipient" >&2
  exit 1
fi
[ -z "$(find "$TMP/enforcement-backups" -mindepth 1 -maxdepth 1 -print -quit)" ]
cat > "$TMP/backup.env" <<ENV
BACKUP_DIR=$TMP/encrypted-backups
BACKUP_ENCRYPTION_REQUIRED=true
BACKUP_AGE_RECIPIENT=age1testrecipient
BACKUP_POST_HOOK=$ENCRYPTED_HOOK
ENV
chmod 600 "$TMP/backup.env"
env PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" MYSQLDUMP="$TMP/bin/mysqldump" \
  BACKUP_ENV_FILE="$TMP/backup.env" bash "$TMP/repo/scripts/backup.sh" >/dev/null
ENCRYPTED_SET="$(find "$TMP/encrypted-backups" -mindepth 1 -maxdepth 1 -type d -name '20*' | head -1)"
[ -f "$ENCRYPTED_SET/backup.tar.gz.age" ]
[ ! -f "$ENCRYPTED_SET/artius_central.sql.gz" ]
printf 'fake identity\n' > "$TMP/identity"
AGE_TEST_IDENTITY="$TMP/identity" "$TMP/bin/age" -d -i "$TMP/identity" -o "$TMP/decoded.tar.gz" "$ENCRYPTED_SET/backup.tar.gz.age"
tar -tzf "$TMP/decoded.tar.gz" | grep -q 'storage-app.tar.gz'

# A failed off-site copy must fail the run and preserve the previous success timestamp.
sleep 1
printf 'previous-success\n' > "$TMP/backups/last_success"
FAIL_HOOK="$TMP/fail-hook.sh"
cat > "$FAIL_HOOK" <<'HOOK'
#!/usr/bin/env bash
exit 23
HOOK
chmod +x "$FAIL_HOOK"
if env PATH="$TMP/bin:$PATH" MYSQL="$TMP/bin/mysql" MYSQLDUMP="$TMP/bin/mysqldump" \
  BACKUP_DIR="$TMP/backups" BACKUP_POST_HOOK="$FAIL_HOOK" \
  bash "$TMP/repo/scripts/backup.sh" >/dev/null 2>&1; then
  echo "Expected backup to fail when the post hook fails" >&2
  exit 1
fi
[ "$(cat "$TMP/backups/last_success")" = "previous-success" ]

echo "Backup hook ordering, encryption archive creation and failure handling passed."
