<?php
declare(strict_types=1);
if (!defined('AFFILIATE_PORTAL_CONFIG')) {
    define('AFFILIATE_PORTAL_CONFIG', '/absolute/private/path/to/whmcs-affiliate-portal/config/config.php');
}
if (!is_file(AFFILIATE_PORTAL_CONFIG)) {
    logActivity('Affiliate hook: portal config missing; referral tracking skipped.');
    return;
}
$config = require AFFILIATE_PORTAL_CONFIG;
if (!is_array($config) || empty($config['db']) || empty($config['db']['prefix']) || empty($config['app']['key'])) {
    logActivity('Affiliate hook: invalid portal config; tracking skipped.');
    return;
}
$portalRoot = dirname(dirname(AFFILIATE_PORTAL_CONFIG));
require_once $portalRoot . '/app/Db.php';
if (!class_exists('Db') || !Db::validPrefix((string)$config['db']['prefix'])) {
    logActivity('Affiliate hook: database helper/prefix invalid; tracking skipped.');
    return;
}
$prefix = (string)$config['db']['prefix'];
$pdo = null;
$db = static function() use (&$pdo, $config): PDO {
    if (!$pdo instanceof PDO) $pdo = Db::connect($config['db']);
    return $pdo;
};
$secure = static function(): bool {
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
};
$capture = static function() use ($db, $prefix, $config, $secure): void {
    $code = strtoupper(trim((string)($_GET['ref'] ?? '')));
    if ($code === '' || !preg_match('/^[A-Z0-9]{6,32}$/', $code)) return;
    $pdo = $db();
    $q = $pdo->prepare('SELECT id FROM ' . $prefix . 'affiliates WHERE referral_code=? AND status="active" LIMIT 1');
    $q->execute([$code]);
    $affiliateId = (int)$q->fetchColumn();
    if ($affiliateId < 1) return;
    $existing = strtoupper(trim((string)($_COOKIE['rn_aff_ref'] ?? '')));
    if ($existing !== '' && preg_match('/^[A-Z0-9]{6,32}$/', $existing)) {
        $check = $pdo->prepare('SELECT id FROM ' . $prefix . 'affiliates WHERE referral_code=? AND status="active" LIMIT 1');
        $check->execute([$existing]);
        if ($check->fetchColumn()) return;
    }
    setcookie('rn_aff_ref', $code, ['expires'=>time()+2592000,'path'=>'/','secure'=>$secure(),'httponly'=>true,'samesite'=>'Lax']);
    $_COOKIE['rn_aff_ref'] = $code;
    if (empty($_COOKIE['rn_aff_visit'])) {
        $ipHash = hash_hmac('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? ''), (string)$config['app']['key']);
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        $visit = $pdo->prepare('INSERT INTO ' . $prefix . 'referral_visits (affiliate_id,ip_hash,user_agent,landing_url) VALUES (?,?,?,?)');
        $visit->execute([$affiliateId,$ipHash,$ua,substr($path,0,500)]);
        setcookie('rn_aff_visit','1',['expires'=>time()+1800,'path'=>'/','secure'=>$secure(),'httponly'=>true,'samesite'=>'Lax']);
    }
};
$attach = static function(array $vars) use ($db, $prefix): void {
    $clientId = (int)($vars['client_id'] ?? $vars['userid'] ?? $vars['clientid'] ?? 0);
    $code = strtoupper(trim((string)($_COOKIE['rn_aff_ref'] ?? '')));
    if ($clientId < 1 || $code === '' || !preg_match('/^[A-Z0-9]{6,32}$/',$code)) return;
    $pdo = $db();
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT id FROM ' . $prefix . 'affiliates WHERE referral_code=? AND status="active" LIMIT 1 FOR UPDATE');
        $q->execute([$code]);
        $affiliateId = (int)$q->fetchColumn();
        if ($affiliateId < 1) { $pdo->commit(); return; }
        $exists = $pdo->prepare('SELECT id FROM ' . $prefix . 'referred_clients WHERE whmcs_client_id=? LIMIT 1');
        $exists->execute([$clientId]);
        if (!$exists->fetchColumn()) {
            $ref = 'CL' . strtoupper(bin2hex(random_bytes(8)));
            $insert = $pdo->prepare('INSERT INTO ' . $prefix . 'referred_clients (affiliate_id,whmcs_client_id,client_ref,referred_at) VALUES (?,?,?,NOW())');
            $insert->execute([$affiliateId,$clientId,$ref]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logActivity('Affiliate client attribution failed: ' . $e->getMessage());
    }
};
add_hook('ClientAreaPage', 1, static function(array $vars) use ($capture): void {
    try { $capture(); } catch (Throwable $e) { logActivity('Affiliate referral capture failed: ' . $e->getMessage()); }
});
add_hook('ClientAreaPageCart', 1, static function(array $vars) use ($capture): void {
    try { $capture(); } catch (Throwable $e) { logActivity('Affiliate cart referral capture failed: ' . $e->getMessage()); }
});
add_hook('ClientAdd', 1, static function(array $vars) use ($attach): void {
    try { $attach($vars); } catch (Throwable $e) { logActivity('Affiliate client hook failed: ' . $e->getMessage()); }
});
