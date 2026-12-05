# WHMCS Referral Hook Integration

1. Copy `includes/hooks/affiliate_referral.php` from this folder into your WHMCS `includes/hooks/` directory.
2. Edit `AFFILIATE_PORTAL_CONFIG` in the hook to the absolute path of the portal's private `config/config.php` file.
3. Ensure the WHMCS PHP user can read that file and the configured DB user can SELECT/INSERT the portal's affiliate tables.
4. Test an active affiliate referral URL on a WHMCS client-area/cart page, then register a test client. Verify `referral_visits` and `referred_clients`.

The hook validates active affiliate codes, keeps first-touch attribution for 30 days, records at most one visit per browser cookie per 30 minutes, stores an HMAC IP hash rather than raw IP, and never overwrites an existing client attribution. Errors are logged in WHMCS Activity Log.

Scope: ClientAreaPage and ClientAreaPageCart capture, plus ClientAdd client attribution. It does not calculate commissions, reconcile invoices/refunds, or synchronize services. Test on staging first; do not enable payouts based on this hook alone.
