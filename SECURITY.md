# Security Policy

## Supported deployment status

Navira is under active development and is not yet deployed to a production environment. Do not use demo accounts, local configuration, or example environment files as production credentials.

## Reporting a vulnerability

Please do not publish exploitable details in a public issue. Contact the repository owner privately and include:
- A concise description and affected component.
- Reproduction steps or a proof of concept that does not expose real personal data.
- Potential impact and any suggested mitigation.

Do not include real credentials, access tokens, customer records, or database dumps in reports.

## Secret handling

- Never commit `.env`, private keys, database dumps, backup archives, signing certificates, or production credentials.
- Use environment variables or the deployment platform's secret store.
- Rotate any credential that may have entered Git history; deleting it from the latest revision is not sufficient.
- Demo passwords are generated randomly unless an explicit `DEMO_SEED_PASSWORD` is configured in the local/server environment.
- Run the repository secret-scanning workflow before merging changes and review its findings.

## Platform administrator two-factor authentication

Platform administrator login requires a TOTP authenticator code or a one-time recovery code. An account without completed TOTP enrollment cannot create a platform session.

During initial provisioning, run the following command on the application server:

```bash
php artisan platform:2fa:setup <username>
```

Add the displayed Navira account to an authenticator app using the provisioning URI or the displayed secret, then enter the current six-digit code in the terminal. Store the recovery codes in an approved password manager or other protected offline location. They are shown only once and each code can be used once. Re-running the setup command after confirmation replaces the authenticator and recovery codes and revokes all active platform sessions.

Never put the TOTP secret, provisioning URI, or recovery codes in source control, tickets, or chat.

## Production prerequisites

Production deployment must use HTTPS, `APP_DEBUG=false`, least-privilege database accounts, restricted API keys, off-host encrypted backups, and tested restore procedures. Complete the production checklist before enabling real customer traffic.
