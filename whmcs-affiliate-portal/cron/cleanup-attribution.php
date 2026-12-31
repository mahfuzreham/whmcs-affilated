<?php
declare(strict_types=1);

/**
 * CLI-only privacy retention job.
 * Removes visitor-level click/touch records after the configured retention window.
 * Aggregated target progress and financial idempotency records are retained.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/bootstrap.php';
$config = app_config();
if (!$config || empty($config['db']['prefix']) || !Db::validPrefix((string)$config['db']['prefix'])) {
    fwrite(STDERR, "Affiliate portal configuration is missing or invalid.\n");
    exit(1);
}
$pdo = Db::connect($config['db']);
$prefix = (string)$config['db']['prefix'];
$days = (int)(Db::getSetting($pdo, $prefix, 'tracking_retention_days') ?? '90');
$days = max(30, min(365, $days));
$visits = $pdo->prepare('DELETE FROM `' . $prefix . 'referral_visits` WHERE created_at < DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)');
$visits->execute();
$visitCount = $visits->rowCount();
$touches = $pdo->prepare('DELETE FROM `' . $prefix . 'affiliate_attribution_touches` WHERE touched_at < DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)');
$touches->execute();
$touchCount = $touches->rowCount();
echo "Retention cleanup complete ({$days} days): {$visitCount} visits and {$touchCount} attribution touches deleted.\n";
