#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$TMP/repo/scripts" "$TMP/repo/backend/storage/app" "$TMP/bin" "$TMP/backups"
cp "$ROOT/scripts/backup.sh" "$TMP/repo/scripts/backup.sh"
printf 'fixture\\n' > "$TMP/repo/backend/storage/app/fixture.txt"

cat > "$TMP/bin/mysql" <<'STUB'
#!/usr/bin/env bash
# No tenant databases in this isolated test.
exit 0
STUB
cat > "$TMP/bin/mysqldump" <<'STUB'
#!/usr/bin/env bash
printf 'CREATE DATABASE fixture;\\n'
STUB
chmod +x "$TMP/bin/mysql" "$TMP/bin/mysqldump"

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

# A failed off-site copy must fail the run and preserve the previous success timestamp.
sleep 1
printf 'previous-success\\n' > "$TMP/backups/last_success"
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

echo "Backup hook ordering and failure handling passed."
