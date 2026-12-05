# NAV-007 — Main Branch Protection

> Status: Prepared; GitHub repository settings still require an administrator-level change.
> Repository: `mertugurlutan/Navira`
> Target branch: `main`
> Prepared from main commit: `f9a39dec2e739d03205248ff3012aae83c20643b`

## Finding

The GitHub branch metadata reports `main.protected = false`. The repository rulesets endpoint currently returns an empty list. The connected GitHub integration can read repository metadata and files, but its permissions do not allow reading or changing the branch-protection endpoint (HTTP 403). No protection settings have been changed by this PR.

## Recommended protection policy

Configure a branch protection rule for `main` with:

- Require a pull request before merging.
- Require 1 approval (where a separate reviewer is available).
- Dismiss stale approvals when new commits are pushed.
- Require conversation resolution before merging.
- Require status checks to pass before merging.
- Require branches to be up to date before merging.
- Block force pushes.
- Block branch deletion.
- Do not allow bypassing the above rules for routine changes.

### Required status checks

Select the checks produced by `.github/workflows/backend-tests.yml`:

1. `Restore test scratch database cleanup`
2. `Backup hook success marker test`
3. `Laravel feature tests (SQLite)`
4. `Laravel feature tests (MariaDB)`

GitHub may display these as check-run names exactly as above. Select the checks after a PR has run the workflow at least once if they are not yet offered in the settings UI.

## Workflow notes

- Pull requests touching `backend/**`, `scripts/**`, `docs/**`, or the backend workflow run the backend test workflow.
- The workflow currently has four independent jobs listed above.
- A push to `main` runs backend and script checks; documentation-only pushes do not trigger the push event path filter. Pull requests touching `docs/**` do trigger the workflow.
- The branch-protection configuration is a repository setting and cannot be enforced by committing a documentation file alone.

## Administrator action required

1. Open **Settings → Branches** in the GitHub repository.
2. Add a branch protection rule for `main` (or an equivalent repository ruleset).
3. Apply the policy and required checks above.
4. Save, then verify that GitHub reports the branch as protected and that a test PR cannot merge with failed or missing required checks.

## Verification status

- [x] Confirmed current default branch is `main`.
- [x] Confirmed current main commit.
- [x] Reviewed backend CI workflow and identified its four check names.
- [x] Confirmed no repository rulesets are currently listed.
- [ ] Enable main branch protection in GitHub repository settings.
- [ ] Verify protection is enabled and required checks are enforced.

This document records the proposed policy; it does not claim that GitHub settings have already been changed.
