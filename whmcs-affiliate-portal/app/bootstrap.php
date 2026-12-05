<?php
declare(strict_types=1);
defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__));
const APP_NAME = 'WHMCS Affiliate Portal';
const APP_VERSION = '1.2.0';
const MIN_PHP = '8.2.0';
foreach (['Logger','Crypto','Db','Migrator','WhmcsClient','AffiliateAccounting'] as $class) require_once __DIR__.'/'.$class.'.php';
function app_path(string $relative=''): string { return BASE_PATH.($relative!==''?'/'.ltrim($relative,'/'):''); }
function app_lock_path(): string { return app_path('storage/installer.lock'); }
function app_config_path(): string { $o=getenv('AFFILIATE_CONFIG'); return ($o!==false&&$o!=='')?$o:app_path('config/config.php'); }
function app_is_installed(): bool { return is_file(app_lock_path())||is_file(app_config_path()); }
function app_config(): array { static $c=null; if($c===null){$f=app_config_path();$v=is_file($f)?(static fn($x)=>include $x)($f):[];$c=is_array($v)?$v:[];} return $c; }
function app_is_https(): bool { return (!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off')||($_SERVER['SERVER_PORT']??'')==='443'||strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))==='https'; }
function app_base_path(): string { $s=str_replace('\\','/',(string)($_SERVER['SCRIPT_NAME']??'/index.php'));$d=rtrim(dirname($s),'/');if(str_ends_with($d,'/install'))$d=substr($d,0,-8);return ($d==='.'||$d==='/')?'':$d; }
function app_origin(): string { $h=(string)($_SERVER['HTTP_HOST']??'');if(!preg_match('/^[A-Za-z0-9.\\-]+(:[0-9]{1,5})?$/',$h))$h=preg_replace('/[^A-Za-z0-9.\\-]/','',(string)($_SERVER['SERVER_NAME']??'localhost'))?:'localhost';return (app_is_https()?'https':'http').'://'.$h; }
function app_base_url(): string { return app_origin().app_base_path(); }
