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

## Production prerequisites

Production deployment must use HTTPS, `APP_DEBUG=false`, least-privilege database accounts, restricted API keys, off-host encrypted backups, and tested restore procedures. Complete the production checklist before enabling real customer traffic.
