# APP_KEY rotation and encrypted-data migration

Laravel 12 supports `APP_PREVIOUS_KEYS` so data encrypted with an older application key can still be decrypted during a controlled key rotation. Navira provides `app:rotate-encryption-key` to rewrite the application's encrypted fields with the current `APP_KEY`.

## What the command rotates

- Central `platform_users.totp_secret`
- Central `integration_api_tokens.signature_secret`
- Tenant `users.phone`
- Tenant `drivers.license_no`
- Tenant `crm_records.details` sensitive fields
- Tenant `crm_profiles.details` sensitive fields

The command writes only record counts to application logs; it does not log plaintext values, tokens, TOTP secrets or key material.

## Procedure

1. Take a fresh encrypted backup and successfully test its restore before changing keys.
2. Generate a new key in a secure environment with `php artisan key:generate --show`. Do not paste key material into chat, tickets or source control.
3. Change `APP_KEY` to the new key. Add the old key (and any older keys still needed) to `APP_PREVIOUS_KEYS` as a comma-separated list with no spaces. Keep the old keys in a secure secret manager.
4. Rebuild Laravel configuration and restart PHP workers, queue workers and long-running processes so every process uses the new key and previous-key list.
5. Run `php artisan app:rotate-encryption-key --dry-run` and review the central and per-tenant row counts.
6. Run `php artisan app:rotate-encryption-key`. It processes batches and can be rerun safely while old keys remain configured. A decryption or schema error stops the affected batch/tenant; do not remove previous keys if any failure is reported.
7. Run the application test suite and `php artisan app:production-readiness`. Confirm sensitive fields can be read and new writes use the new key.
8. Keep `APP_PREVIOUS_KEYS` until every backup that contains ciphertext created under an old key has expired or has been migrated and restore-tested. This is essential: encrypted backup archives still contain database ciphertext protected by the old `APP_KEY`. Previous keys are also needed for any unexpired Laravel cookies or sessions encrypted before rotation.
9. Only after the old-backup retention window and session/cookie lifetime have elapsed may obsolete previous keys be removed.

## Safety rules

- Never remove an old key before a successful full rotation and restore test.
- Do not run the command with an empty `APP_PREVIOUS_KEYS` list; it intentionally refuses to start.
- If a tenant fails, keep all previous keys, resolve the cause and rerun. Earlier completed batches are already encrypted with the new key and are safe to process again.
- The command does not rotate third-party provider credentials or encrypt files in private storage; those have separate key-management requirements.