WHMCS Affiliate Portal
=====================

Standalone affiliate portal for WHMCS 9.0.1.
Requirements: PHP 8.2+, MySQL 8+ (MariaDB 10.4+), PDO MySQL, cURL, OpenSSL.

Install:
1. Point the affiliate subdomain document root to public/ (recommended).
2. Create an empty MySQL database/user with privileges.
3. Open /install and follow the installation wizard.
4. Configure WHMCS API credentials using read-only role permissions:
   GetClients, GetClientsProducts, GetClientsDomains, GetInvoices, GetProducts.
5. Add cron/run.php every five minutes.

Read docs/INSTALL.md before deploying.

Current build: v1.2.0 accounting database foundation.
Important: WHMCS hook ingestion, full invoice/refund reconciliation, service synchronization,
complete affiliate/admin interfaces and live integration tests are not complete. Do not enable
real payouts until these are implemented and tested.
