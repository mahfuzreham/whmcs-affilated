# cPanel production auto-deployment

The `main` branch can deploy the contents of `whmcs-affiliate-portal/` to a cPanel account over SSH whenever a matching change is pushed to `main`. The deployment workflow first runs PHP 8.3 syntax checks, creates a timestamped server-side archive of the current release, syncs the code, and checks deployed PHP syntax.

## Required GitHub configuration

In **Settings → Secrets and variables → Actions**, add these repository secrets:

| Secret | Value |
|---|---|
| `SSH_HOST` | cPanel server hostname |
| `SSH_USER` | cPanel SSH account username |
| `SSH_PORT` | SSH port, usually `22` |
| `SSH_PRIVATE_KEY` | Private key for a dedicated deployment SSH key |
| `SSH_KNOWN_HOSTS` | Verified host-key line for the server |
| `DEPLOY_PATH` | Absolute path to the affiliate portal installation directory |

Use a dedicated SSH key restricted to the deployment account. Add its public key to that cPanel account's SSH authorized keys and authorize it in cPanel. Verify the server host key out-of-band before saving `SSH_KNOWN_HOSTS`; do not blindly trust an unverified `ssh-keyscan` result.

Set up a GitHub Actions environment named `production`. Protect it with required reviewers if you want a human approval before each production deployment.

## What is preserved

The sync deliberately preserves production-specific files and data:

- `.env` and `config.php`
- `.htaccess`
- `storage/`, `uploads/`, `backups/`
- `installer.lock`

The workflow does not connect to MySQL and does not run migrations, cron jobs, installers, or WHMCS hook changes.

## Deployment behavior

- Push/merge to `main` affecting `whmcs-affiliate-portal/` starts deployment.
- GitHub Actions can also be started manually using **Run workflow**.
- A server-side archive is written under `~/affiliate-deploy-backups/` before syncing.
- The deployment sync removes obsolete tracked release files but excludes the production files/directories listed above.
- PHP 8.3 syntax is checked before deployment and PHP syntax is checked again on the server.

## First-time setup checklist

1. Confirm SSH access works for the cPanel account.
2. Confirm the target path is the exact live affiliate portal directory.
3. Add and verify all repository secrets.
4. Create/protect the `production` environment.
5. Run the workflow manually once and inspect the Actions log.
6. Test the portal login, admin pages, referral tracking, and WHMCS hook behavior.

Do not set `DEPLOY_PATH` to the whole WHMCS installation or the account home directory. It must be the affiliate portal's own installation directory.

## Database releases

Database migrations remain a separate, reviewed operation. Take a database backup, validate the migration on staging, and apply it manually during a planned release window. This workflow intentionally never executes migration 005.
