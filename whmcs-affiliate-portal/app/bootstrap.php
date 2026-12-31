<?php
declare(strict_types=1);

/** Shared bootstrap used by web, installer, cron and CLI entry points. */
defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__));
const APP_NAME = 'WHMCS Affiliate Portal';
const APP_VERSION = '1.2.1';
const MIN_PHP = '8.2.0';
foreach (['Logger','Crypto','Db','Migrator','WhmcsClient','AffiliateAccounting','UpdateManager','UpdatePackageVerifier','AdminWorkflow','LandingPage','BrandingAdmin','AdvancedAffiliate'] as $class) {
    $file = __DIR__ . '/' . $class . '.php';
    if (is_file($file)) require_once $file;
}
function app_path(string $relative = ''): string { return BASE_PATH . ($relative !== '' ? '/' . ltrim($relative, '/') : ''); }
function app_lock_path(): string { return app_path('storage/installer.lock'); }
function app_config_path(): string { $override = getenv('AFFILIATE_CONFIG'); return ($override !== false && $override !== '') ? $override : app_path('config/config.php'); }
function app_is_installed(): bool { return is_file(app_lock_path()) || is_file(app_config_path()); }
function app_config(): array {
    static $config = null;
    if ($config === null) { $file = app_config_path(); $loaded = is_file($file) ? (static fn(string $f) => include $f)($file) : []; $config = is_array($loaded) ? $loaded : []; }
    return $config;
}
function app_is_https(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
    if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') return true;
    return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}
function app_base_path(): string {
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($script), '/');
    if (str_ends_with($dir, '/install')) $dir = substr($dir, 0, -8);
    return ($dir === '.' || $dir === '/') ? '' : $dir;
}
function app_origin(): string {
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.\\-]+(:[0-9]{1,5})?$/', $host)) $host = preg_replace('/[^A-Za-z0-9.\\-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
    return (app_is_https() ? 'https' : 'http') . '://' . $host;
}
function app_base_url(): string { return app_origin() . app_base_path(); }
function app_ensure_dir(string $dir, int $mode = 0755): bool { return is_dir($dir) || @mkdir($dir, $mode, true) || is_dir($dir); }
function app_write_file(string $path, string $contents, int $mode = 0640): bool {
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $contents, LOCK_EX) === false) { @unlink($tmp); return false; }
    @chmod($tmp, $mode);
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    return true;
}
function app_start_session(string $name): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = app_path('storage/sessions'); app_ensure_dir($dir, 0700);
    if (is_dir($dir) && is_writable($dir)) session_save_path($dir);
    session_name($name); ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(['lifetime'=>0,'path'=>(app_base_path() ?: '').'/','secure'=>app_is_https(),'httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
function app_send_security_headers(): void {
    header('X-Frame-Options: DENY'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    header('Cache-Control: no-store, no-cache, must-revalidate'); header('Pragma: no-cache');
    if (app_is_https()) header('Strict-Transport-Security: max-age=15552000');
}
function app_currencies(): array { return ['BDT'=>'৳','USD'=>'$','EUR'=>'€','GBP'=>'£','INR'=>'₹','AED'=>'AED','SAR'=>'SAR','MYR'=>'RM','PKR'=>'₨','SGD'=>'S$']; }
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
