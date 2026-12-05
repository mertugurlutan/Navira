# NAV-007 — Main Branch Protection

> Status: Active and verified in the repository ruleset.
> Repository: `mertugurlutan/Navira`
> Target branch: `main`
> Ruleset ID: `28811324`

## Enforced policy

The active repository ruleset targets the default branch and enforces:

- Pull requests are required before merging.
- Required approving reviews: 0 (the repository owner is the sole approval authority).
- Stale reviews are dismissed when new commits are pushed.
- Review conversations must be resolved.
- Required status checks must pass and the branch must be up to date.
- Force pushes and branch deletion are blocked.
- No bypass actors are configured; bypass is disabled.

## Required status checks

The following four checks are required:

1. `Restore test scratch database cleanup`
2. `Backup hook success marker test`
3. `Laravel feature tests (MariaDB)`
4. `Laravel feature tests (SQLite)`

The secret-scanning workflow is an additional CI check. It runs on pull requests, pushes to `main`, weekly schedule, and manual dispatch. It is not yet part of the ruleset's required-check list.

## Operating procedure

1. Create a focused branch from the latest `main`.
2. Push the change and open a pull request.
3. Wait for all required checks and review additional security scan results.
4. Resolve all review conversations.
5. Merge only when the checks pass and the PR is mergeable.

The repository owner is the only approval authority for project decisions. The required-review count is intentionally zero so a second reviewer is not needed.

## Verification record

- [x] Default branch is `main`.
- [x] Ruleset `28811324` is active for the default branch.
- [x] Pull request requirement is active.
- [x] Required checks and strict up-to-date behavior are configured.
- [x] Force-push and deletion protections are active.
- [x] No bypass actors are configured.
