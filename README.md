# WHMCS Affiliate Portal

Standalone PHP 8.2+ / MySQL affiliate portal for WHMCS 9.0.1.

## Current release

Version: 1.2.0 — accounting database foundation.

See `docs/INSTALL.md`, `CHANGELOG-ACCOUNTING.md`, and `README.txt` for installation and implementation notes.

## Important status

This release includes migrations and accounting primitives, but is not yet a fully production-ready affiliate platform. WHMCS hook ingestion, invoice/refund reconciliation, service synchronization, complete affiliate/admin screens, secure proof upload UI, and live WHMCS integration testing remain to be completed. Do not enable live payouts until these are finished and tested.


## Product updates

Customer installations are not deployed from Git pushes. The admin Updates page checks published stable GitHub Releases and displays release notes. Update installation is not enabled in this build: signed package verification, customer-controlled backup/restore, migrations and end-to-end staging validation must be completed before applying updates. The release workflow requires the repository secret `RELEASE_SIGNING_PRIVATE_KEY_B64`; never commit a private signing key.
