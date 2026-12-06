<?php
declare(strict_types=1);

/**
 * Keep portal service status snapshots aligned with WHMCS module lifecycle events.
 * Copy to WHMCS/includes/hooks/ beside affiliate_invoice_paid.php.
 */
if (!defined('AFFILIATE_PORTAL_CONFIG')) {
    define('AFFILIATE_PORTAL_CONFIG', '/absolute/private/path/to/whmcs-affiliate-portal/config/config.php');
}
if (!is_file(AFFILIATE_PORTAL_CONFIG)) {
    logActivity('Affiliate service sync: portal config missing; sync skipped.');
    return;
}
$config = require AFFILIATE_PORTAL_CONFIG;
if (!is_array($config) || empty($config['db']) || empty($config['db']['prefix'])) {
    logActivity('Affiliate service sync: invalid portal config; sync skipped.');
    return;
}
$portalRoot = dirname(dirname(AFFILIATE_PORTAL_CONFIG));
require_once $portalRoot . '/app/Db.php';
$prefix = (string)$config['db']['prefix'];
if (!Db::validPrefix($prefix)) {
    logActivity('Affiliate service sync: invalid portal database prefix.');
    return;
}

$syncHostingStatus = static function (array $vars) use ($config, $prefix): void {
    $serviceId = (int)($vars['params']['serviceid'] ?? $vars['serviceid'] ?? 0);
    if ($serviceId < 1) return;
    try {
        if (!class_exists('\\Illuminate\\Database\\Capsule\\Manager')) {
            throw new RuntimeException('WHMCS Capsule database layer is unavailable.');
        }
        $capsule = '\\Illuminate\\Database\\Capsule\\Manager';
        $service = $capsule::table('tblhosting')->where('id', $serviceId)->first();
        if (!$service) return;
        $pdo = Db::connect($config['db']);
        $ref = $pdo->prepare('SELECT id,affiliate_id FROM `'.$prefix.'referred_clients` WHERE whmcs_client_id=? LIMIT 1');
        $ref->execute([(int)$service->userid]);
        $referred = $ref->fetch(PDO::FETCH_ASSOC);
        if (!$referred) return;

        $product = $capsule::table('tblproducts')->where('id', (int)$service->packageid)->first();
        $serviceName = $product ? (string)$product->name : 'Hosting service';
        $status = (string)$service->domainstatus;
        $display = match (strtolower($status)) {
            'active' => 'active',
            'suspended' => 'suspended',
            'terminated' => 'terminated',
            'cancelled' => 'cancelled',
            'expired' => 'expired',
            default => 'pending',
        };
        $registration = !empty($service->regdate) && $service->regdate !== '0000-00-00' ? $service->regdate : null;
        $due = !empty($service->nextduedate) && $service->nextduedate !== '0000-00-00' ? $service->nextduedate : null;
        $st = $pdo->prepare('UPDATE `'.$prefix.'client_services`
            SET service_name=?,domain_name=?,registration_date=COALESCE(?,registration_date),
                next_due_date=COALESCE(?,next_due_date),whmcs_status=?,display_status=?,last_synced_at=NOW()
            WHERE service_kind="service" AND whmcs_service_id=? AND referred_client_id=?');
        $st->execute([$serviceName,(string)($service->domain ?? '') ?: null,$registration,$due,$status,$display,$serviceId,(int)$referred['id']]);
        logActivity('Affiliate service status sync completed for WHMCS hosting service #' . $serviceId . '.');
    } catch (Throwable $e) {
        logActivity('Affiliate service sync failed for hosting service #' . $serviceId . ': ' . $e->getMessage());
    }
};

foreach (['AfterModuleCreate','AfterModuleSuspend','AfterModuleUnsuspend','AfterModuleTerminate','AfterModuleChangePackage'] as $hookName) {
    add_hook($hookName, 1, static function (array $vars) use ($syncHostingStatus): void {
        $syncHostingStatus($vars);
    });
}
