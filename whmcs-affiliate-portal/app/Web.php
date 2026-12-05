<?php
declare(strict_types=1);
final class Web {
    private static ?PDO $pdo=null; private static string $prefix='';
    public static function run(): void {
        $uri='/'.trim((string)(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/'),'/'); if($uri==='//')$uri='/';
        if($uri==='/install'||str_starts_with($uri,'/install/')){require BASE_PATH.'/install/index.php';return;}
        if(!app_is_installed()){header('Location: /install');return;}
        $cfg=app_config(); if(!$cfg){http_response_code(500);exit('Missing config');}
        date_default_timezone_set($cfg['app']['timezone']??'Asia/Dhaka');
        try {
            if($uri==='/') { self::page('WHMCS Affiliate Portal','<p>Standalone affiliate portal is installed.</p><a class="btn" href="/admin/login">Admin login</a>'); return; }
            if($uri==='/admin/login'){self::login($cfg);return;}
            if($uri==='/admin/logout'){self::logout();return;}
            if($uri==='/admin'){ $a=self::admin($cfg);$pdo=self::db($cfg);$body='<div class="grid"><section class="card"><h2>Portal</h2><p>Version '.h(APP_VERSION).'</p></section><section class="card"><h2>WHMCS</h2><p>'.h(Db::getSetting($pdo,self::$prefix,'whmcs_status')??'Not configured').'</p><a class="btn" href="/admin/whmcs">WHMCS settings</a></section></div>';self::page('Welcome, '.h($a['full_name']),$body,self::nav($a));return;}
            if($uri==='/admin/whmcs'){self::whmcs($cfg);return;}
            http_response_code(404);self::page('Not found','<p>Page not found.</p>');
        } catch(Throwable $e){Logger::log('app','error',$e->getMessage());http_response_code(500);self::page('Error','<p>Unexpected error. Check private logs.</p>');}
    }
    private static function db(array $c): PDO { if(self::$pdo===null){self::$pdo=Db::connect($c['db']);self::$prefix=$c['db']['prefix'];}return self::$pdo; }
    private static function session(): void { if(session_status()!==PHP_SESSION_ACTIVE){session_name('aff_admin');session_set_cookie_params(['httponly'=>true,'secure'=>app_is_https(),'samesite'=>'Lax']);session_start();}if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32)); }
    private static function csrf(): string { return '<input type="hidden" name="_csrf" value="'.h($_SESSION['csrf']).'">'; }
    private static function ok(): bool { return isset($_POST['_csrf'],$_SESSION['csrf'])&&hash_equals($_SESSION['csrf'],(string)$_POST['_csrf']); }
    private static function page(string $title,string $body,string $nav=''): void { header('Content-Type: text/html; charset=utf-8');echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).'</title><link rel="stylesheet" href="/assets/admin.css"></head><body>'.$nav.'<main class="wrap"><h1>'.$title.'</h1>'.$body.'</main></body></html>'; }
    private static function nav(array $a): string { return '<header class="top"><a class="brand" href="/admin">Affiliate Portal</a><nav><a href="/admin">Dashboard</a> <a href="/admin/whmcs">WHMCS</a></nav><form method="post" action="/admin/logout">'.self::csrf().'<button class="link">Sign out</button></form></header>'; }
    private static function login(array $cfg): void {
        self::session();$pdo=self::db($cfg);$err='';
        if($_SERVER['REQUEST_METHOD']==='POST'){if(!self::ok())$err='Session expired';else{$id=trim((string)($_POST['username']??''));$p=(string)($_POST['password']??'');$s=$pdo->prepare('SELECT * FROM `'.self::$prefix.'admins` WHERE (username=? OR email=?) AND status="active"');$s->execute([$id,$id]);$a=$s->fetch();if($a&&password_verify($p,$a['password_hash'])){session_regenerate_id(true);$_SESSION['admin_id']=(int)$a['id'];$_SESSION['csrf']=bin2hex(random_bytes(32));header('Location: /admin');return;}$err='Invalid login';}}
        self::page('Administrator login',($err?'<div class="alert err">'.h($err).'</div>':'').'<form method="post" class="card narrow">'.self::csrf().'<label>Username or email<input name="username" required></label><label>Password<input type="password" name="password" required></label><button class="btn">Sign in</button></form>');
    }
    private static function logout(): void { self::session();if($_SERVER['REQUEST_METHOD']==='POST'&&self::ok()){$_SESSION=[];session_destroy();}header('Location: /admin/login'); }
    private static function admin(array $cfg): array { self::session();$id=(int)($_SESSION['admin_id']??0);$s=self::db($cfg)->prepare('SELECT id,full_name,role,status FROM `'.self::$prefix.'admins` WHERE id=?');$s->execute([$id]);$a=$s->fetch();if(!$a||$a['status']!=='active'){header('Location: /admin/login');exit;}return $a; }
    private static function whmcs(array $cfg): void {
        $a=self::admin($cfg);$pdo=self::db($cfg);$p=self::$prefix;$url=Db::getSetting($pdo,$p,'whmcs_url')??'';$id=Db::getSetting($pdo,$p,'whmcs_api_identifier')??'';$msg='';
        if($_SERVER['REQUEST_METHOD']==='POST'){if(!self::ok())$msg='Session expired';else{$url=WhmcsClient::normalizeUrl((string)($_POST['url']??''))??'';$id=trim((string)($_POST['identifier']??''));$sec=(string)($_POST['secret']??'');if($url&&$id&&$sec){$c=new WhmcsClient($url,$id,$sec);$v=$c->verify();if($v['connected']){$pdo->beginTransaction();Db::upsertSetting($pdo,$p,'whmcs_url',$url);Db::upsertSetting($pdo,$p,'whmcs_api_identifier',$id);Db::upsertSetting($pdo,$p,'whmcs_api_secret',Crypto::encrypt($sec,$cfg['app']['key']),true);Db::upsertSetting($pdo,$p,'whmcs_status','connected');$pdo->commit();$msg='Connection verified and saved';}else$msg=$v['message'];}else$msg='Fill URL, identifier and secret';}}
        self::page('WHMCS integration','<p>'.h($msg).'</p><form class="card" method="post">'.self::csrf().'<label>WHMCS URL<input name="url" value="'.h($url).'" required></label><label>API Identifier<input name="identifier" value="'.h($id).'" required></label><label>API Secret<input type="password" name="secret" required></label><button class="btn">Test and save</button></form>',self::nav($a));
    }
}