# Product Update Manager — Requirements

## Product behavior

This is a self-hosted open-source product. A customer installs it on their own cPanel/server and controls when production code changes.

**Never deploy customer installations from the repository's `main` branch or from a GitHub push.** GitHub is the upstream source of releases only. Each installation checks for published, stable GitHub Releases and presents the available update in its own administrator dashboard. Only an authenticated administrator can start an update.

## Administrator experience

Add an **Updates** item to the administrator navigation and a dashboard notice when a newer stable release is available.

The Updates page must show:

- Installed version and current release channel (stable by default).
- Latest available version, release date, and compatibility status.
- Human-readable release notes/changelog, including Added, Improved, Fixed, Security, Breaking changes, and migration notes.
- Required PHP/database versions and minimum supported current version.
- Whether a database migration is included and exactly which migration files will run.
- Last check time, last update result, and actionable error messages.
- Actions: **Check for updates**, **View release notes**, and **Back up & update now**.

Checking for updates must be read-only. It must never modify application files or the database.

## Release source and trust

- Use GitHub Releases API for the configured upstream repository; do not consume arbitrary branch archives.
- Only published, non-draft, non-prerelease releases are offered on the stable channel.
- Every release must include a machine-readable manifest, a human-readable changelog, a versioned update package, SHA-256 checksum, and a cryptographic signature.
- The updater pins a trusted public verification key shipped with the installed application. It verifies the signed manifest and package checksum before extraction.
- Validate semantic version, package file list, path traversal, symlinks, file types, package size, and compatibility before writing anything.
- Never execute PHP, shell scripts, or remote instructions downloaded from a release as an installation step.

## Manual update transaction

1. Require an authenticated administrator with the super-admin role, recent password confirmation, CSRF token, and explicit confirmation of the target version.
2. Acquire an exclusive update lock; reject concurrent update attempts.
3. Check writable paths, free disk space, PHP extensions, and release compatibility.
4. Create a timestamped private backup of application files and database. Exclude sessions/cache/logs from the code archive where appropriate, but preserve user uploads and other persistent data in a separate backup.
5. Verify the backup exists and is readable before proceeding.
6. Download the selected release package over HTTPS to a private temporary directory.
7. Verify the signed manifest and SHA-256 checksum; reject mismatches.
8. Validate every archive entry and ensure extraction cannot escape the application directory.
9. Put the application into maintenance mode for the short replacement/migration window.
10. Stage the package, preserve local configuration, storage, uploads, and customer-owned files, then replace only release-managed files.
11. Run only versioned SQL migrations included in the verified release, in order, with migration tracking and a pre-migration database backup. Never re-run an applied migration.
12. Run post-update health checks and PHP syntax checks. If any step fails, restore the previous code and database backup where safe, then clear maintenance mode.
13. Record the actor, from/to versions, release ID, backup location, migration results, outcome, and timestamp in a private audit log.
14. Clear temporary package files and release the lock.

Database DDL may auto-commit on MySQL/MariaDB, so database rollback must use the verified backup restore procedure rather than assuming SQL transactions can undo schema changes.

## Compatibility and safety

- Support cPanel/shared hosting without requiring Git or shell access; the updater must use PHP/cURL and the ZipArchive extension, and clearly report missing requirements.
- Do not require GitHub credentials for public releases. Support a configurable upstream owner/repository, but do not allow arbitrary package URLs from admin input.
- Never overwrite `config/config.php`, environment overrides, `storage/`, `uploads/`, local branding, or other explicitly customer-owned files.
- Never send customer data, credentials, license data, or server identifiers to GitHub.
- Rate-limit update checks and cache release metadata.
- Do not install prereleases automatically; make alternate channels an explicit advanced setting.
- If the current version is too old for a direct upgrade, show the supported upgrade path and block unsafe updates.
- Keep the updater disabled when signature verification, backup, disk-space, or compatibility checks fail.

## Release author workflow

For each stable release, maintainers publish:
- A GitHub Release tag matching the semantic version.
- `manifest.json` containing product ID, version, release date, minimum updater version, PHP/database requirements, package asset name, SHA-256, signature, and migration list.
- `CHANGELOG.md` with customer-facing changes and breaking-change warnings.
- A versioned ZIP containing only distributable application files (no secrets, production config, logs, backups, or user data).
- A detached signature for the manifest using the project's release signing key. The private signing key must remain outside the repository and CI logs.

## Current implementation status

This document is the implementation contract, not a claim that the updater is already available. The current application version constant is defined in `app/bootstrap.php`; the administrator router and navigation are in `app/Web.php`. The update checker, dashboard notice, secure package verifier, backup/restore workflow, and manual update action still need to be implemented and tested on staging before being advertised to customers.
