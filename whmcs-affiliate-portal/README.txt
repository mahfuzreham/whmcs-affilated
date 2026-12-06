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

Current build: v1.2.1.
The repository includes affiliate registration/login/dashboard screens, administrator
screens for affiliates, services, commissions, withdrawals, WHMCS settings and release checks,
plus WHMCS referral, invoice, refund and hosting lifecycle hooks. Some finance workflows still
require staging verification. The UI has responsive styling, but must be checked in a real browser
on your target hosting environment. Do not enable real payouts until end-to-end staging tests pass.


WHMCS referral hook: see `integrations/whmcs/README.md`. It captures active referral codes in client-area/cart requests and attributes newly created WHMCS clients using first-touch cookies. It does not calculate commissions or reconcile invoices/refunds.
