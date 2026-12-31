<?php
declare(strict_types=1);

/**
 * ResellNom hybrid affiliate attribution.
 * Captures first touch, last touch and coupon evidence for a 90-day window.
 * The commission owner defaults to first touch; coupon priority is configurable.
 */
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
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
};
$setting = static function(PDO $pdo, string $key, string $default) use ($prefix): string {
    $st = $pdo->prepare('SELECT setting_value FROM ' . $prefix . 'settings WHERE setting_key=? LIMIT 1');
    $st->execute([$key]);
    $value = $st->fetchColumn();
    return $value === false || $value === null ? $default : (string)$value;
};
$capture = static function() use ($db, $prefix, $config, $secure, $setting): void {
    $cookieDomain = strtolower(trim($setting($db(), 'tracking_cookie_domain', '.resellnom.com')));
    $host = strtolower(preg_replace('/:\\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    $baseCookieDomain = ltrim($cookieDomain, '.');
    if (!preg_match('/^\\.[a-z0-9.-]+$/', $cookieDomain) || !($host === $baseCookieDomain || str_ends_with($host, '.' . $baseCookieDomain))) {
        $cookieDomain = '';
    }
    $cookieOptions = static function(int $expires) use ($secure, $cookieDomain): array {
        $options = ['expires'=>$expires,'path'=>'/','secure'=>$secure(),'httponly'=>true,'samesite'=>'Lax'];
        if ($cookieDomain !== '') $options['domain'] = $cookieDomain;
        return $options;
    };
    $code = strtoupper(trim((string)($_GET['ref'] ?? '')));
    $couponCode = strtoupper(trim((string)($_GET['coupon'] ?? $_GET['promocode'] ?? $_POST['promocode'] ?? $_REQUEST['promocode'] ?? '')));
    if ($couponCode !== '' && preg_match('/^[A-Z0-9_-]{3,40}$/', $couponCode)) {
        $days = max(1, min(365, (int)$setting($db(), 'attribution_window_days', '90')));
        setcookie('rn_aff_coupon', $couponCode, $cookieOptions(time()+$days*86400));
        $_COOKIE['rn_aff_coupon'] = $couponCode;
    }
    if ($code === '' || !preg_match('/^[A-Z0-9]{6,32}$/', $code)) return;

    $pdo = $db();
    $q = $pdo->prepare('SELECT id FROM ' . $prefix . 'affiliates WHERE referral_code=? AND status="active" LIMIT 1');
    $q->execute([$code]);
    $affiliateId = (int)$q->fetchColumn();
    if ($affiliateId < 1) return;

    $days = max(1, min(365, (int)$setting($pdo, 'attribution_window_days', '90')));
    $expires = time() + $days * 86400;
    $first = strtoupper(trim((string)($_COOKIE['rn_aff_first'] ?? $_COOKIE['rn_aff_ref'] ?? '')));
    if ($first === '' || !preg_match('/^[A-Z0-9]{6,32}$/', $first)) {
        $first = $code;
        setcookie('rn_aff_first', $first, $cookieOptions($expires));
    }
    setcookie('rn_aff_last', $code, $cookieOptions($expires));
    setcookie('rn_aff_ref', $first, $cookieOptions($expires));
    $_COOKIE['rn_aff_first'] = $first;
    $_COOKIE['rn_aff_last'] = $code;
    $_COOKIE['rn_aff_ref'] = $first;

    $visitorToken = (string)($_COOKIE['rn_aff_visitor'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $visitorToken)) {
        $visitorToken = bin2hex(random_bytes(32));
        setcookie('rn_aff_visitor', $visitorToken, $cookieOptions($expires));
        $_COOKIE['rn_aff_visitor'] = $visitorToken;
    }
    $visitorId = hash_hmac('sha256', $visitorToken, (string)$config['app']['key']);
    $campaignId = max(0, (int)($_GET['campaign'] ?? 0));
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $ipHash = hash_hmac('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? ''), (string)$config['app']['key']);

    $touch = $pdo->prepare('INSERT INTO ' . $prefix . 'affiliate_attribution_touches (visitor_id,affiliate_id,referral_code,campaign_id,landing_url,source) VALUES (?,?,?,?,?,?)');
    $touch->execute([$visitorId,$affiliateId,$code,$campaignId ?: null,substr($path,0,500),substr((string)($_GET['utm_source'] ?? ''),0,80) ?: null]);
    $visit = $pdo->prepare('INSERT INTO ' . $prefix . 'referral_visits (affiliate_id,visitor_id,referral_code,campaign_id,ip_hash,user_agent,landing_url) VALUES (?,?,?,?,?,?,?)');
    $visit->execute([$affiliateId,$visitorId,$code,$campaignId ?: null,$ipHash,$ua,substr($path,0,500)]);

    // Count one qualified click per unique visitor per active campaign.
    $campaigns=$pdo->query('SELECT id,target_value FROM ' . $prefix . 'affiliate_target_campaigns WHERE metric="qualified_clicks" AND status="active" AND starts_at<=NOW() AND ends_at>=NOW()')->fetchAll(PDO::FETCH_ASSOC);
    foreach($campaigns as $campaign) {
        $eventKey='click:'.hash('sha256',$visitorId.':'.(int)$campaign['id'].':'.$affiliateId);
        $event=$pdo->prepare('INSERT IGNORE INTO ' . $prefix . 'affiliate_target_events (campaign_id,affiliate_id,event_key,metric_value) VALUES (?,?,?,1)');
        $event->execute([(int)$campaign['id'],$affiliateId,$eventKey]);
        if($event->rowCount()>0) {
            $progress=$pdo->prepare('INSERT INTO ' . $prefix . 'affiliate_target_progress (campaign_id,affiliate_id,progress_value,reward_status) VALUES (?,?,1,"not_earned") ON DUPLICATE KEY UPDATE progress_value=progress_value+1');
            $progress->execute([(int)$campaign['id'],$affiliateId]);
            $qualify=$pdo->prepare('UPDATE ' . $prefix . 'affiliate_target_progress SET reward_status=IF(progress_value>=?,IF(reward_status="paid",reward_status,"earned"),reward_status),achieved_at=IF(progress_value>=?,COALESCE(achieved_at,NOW()),achieved_at) WHERE campaign_id=? AND affiliate_id=?');
            $qualify->execute([(float)$campaign['target_value'],(float)$campaign['target_value'],(int)$campaign['id'],$affiliateId]);
        }
    }
};
$attach = static function(array $vars) use ($db, $prefix, $config, $setting): void {
    $clientId = (int)($vars['client_id'] ?? $vars['userid'] ?? $vars['clientid'] ?? 0);
    $firstCode = strtoupper(trim((string)($_COOKIE['rn_aff_first'] ?? $_COOKIE['rn_aff_ref'] ?? '')));
    $lastCode = strtoupper(trim((string)($_COOKIE['rn_aff_last'] ?? $firstCode)));
    $couponCode = strtoupper(trim((string)($_COOKIE['rn_aff_coupon'] ?? '')));
    if ($clientId < 1) return;
    if (($firstCode === '' || !preg_match('/^[A-Z0-9]{6,32}$/',$firstCode)) && ($lastCode === '' || !preg_match('/^[A-Z0-9]{6,32}$/',$lastCode)) && $couponCode === '') return;

    $pdo = $db();
    $pdo->beginTransaction();
    try {
        $exists = $pdo->prepare('SELECT id FROM ' . $prefix . 'referred_clients WHERE whmcs_client_id=? LIMIT 1 FOR UPDATE');
        $exists->execute([$clientId]);
        if ($exists->fetchColumn()) { $pdo->commit(); return; }

        $lookup = $pdo->prepare('SELECT id FROM ' . $prefix . 'affiliates WHERE referral_code=? AND status="active" LIMIT 1');
        $firstId = 0; $lastId = 0;
        if ($firstCode !== '' && preg_match('/^[A-Z0-9]{6,32}$/',$firstCode)) {
            $lookup->execute([$firstCode]); $firstId = (int)$lookup->fetchColumn();
        }
        if ($lastCode !== '' && preg_match('/^[A-Z0-9]{6,32}$/',$lastCode)) {
            $lookup->execute([$lastCode]); $lastId = (int)$lookup->fetchColumn();
        }

        $couponId = 0; $couponAffiliateId = 0;
        if ($couponCode !== '' && preg_match('/^[A-Z0-9_-]{3,40}$/',$couponCode)) {
            $coupon = $pdo->prepare('SELECT c.id,c.affiliate_id FROM ' . $prefix . 'affiliate_coupons c JOIN ' . $prefix . 'affiliates a ON a.id=c.affiliate_id WHERE c.code=? AND c.is_active=1 AND a.status=\'active\' AND (starts_at IS NULL OR starts_at<=NOW()) AND (expires_at IS NULL OR expires_at>=NOW()) AND (max_uses IS NULL OR used_count<max_uses) LIMIT 1 FOR UPDATE');
            $coupon->execute([$couponCode]);
            $row = $coupon->fetch(PDO::FETCH_ASSOC);
            if ($row) { $couponId = (int)$row['id']; $couponAffiliateId = (int)$row['affiliate_id']; }
        }
        $priority = $setting($pdo, 'coupon_attribution_priority', '1') === '1';
        $ownerMode = $setting($pdo, 'hybrid_commission_owner', 'first_touch');
        $ownerId = ($priority && $couponAffiliateId > 0) ? $couponAffiliateId : ($ownerMode === 'last_touch' ? $lastId : $firstId);
        if ($ownerId < 1) $ownerId = $lastId ?: $firstId;
        if ($ownerId < 1) { $pdo->commit(); return; }

        $ref = 'CL' . strtoupper(bin2hex(random_bytes(8)));
        $model = ($priority && $couponAffiliateId > 0) ? 'coupon' : 'hybrid';
        $insert = $pdo->prepare('INSERT INTO ' . $prefix . 'referred_clients (affiliate_id,first_touch_affiliate_id,last_touch_affiliate_id,attribution_model,coupon_id,whmcs_client_id,client_ref,referred_at,first_touch_at,last_touch_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW(),NOW())');
        $insert->execute([$ownerId,$firstId ?: null,$lastId ?: null,$model,$couponId ?: null,$clientId,$ref]);
        if ($couponId > 0) $pdo->prepare('UPDATE ' . $prefix . 'affiliate_coupons SET used_count=used_count+1 WHERE id=? AND (max_uses IS NULL OR used_count<max_uses)')->execute([$couponId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logActivity('Affiliate hybrid client attribution failed: ' . $e->getMessage());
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
