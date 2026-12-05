<?php
declare(strict_types=1);
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
if(empty($_SESSION['install_db'])||empty($_SESSION['install_admin'])){header('Location: /install');exit;}
try{
 $db=$_SESSION['install_db'];$pdo=Db::connect($db);$m=new Migrator($pdo,$db['prefix'],BASE_PATH.'/database/migrations');$m->run();
 if(Db::hasCompletedInstall($pdo,$db['prefix']))throw new RuntimeException('This database prefix is already installed. Use an empty prefix/database for a new install.');
 $cfg=['app'=>['name'=>'WHMCS Affiliate Portal','url'=>app_base_url(),'version'=>APP_VERSION,'timezone'=>'Asia/Dhaka','key'=>'base64:'.base64_encode(random_bytes(32)),'debug'=>false],'db'=>$db];
 $a=$_SESSION['install_admin'];$s=$pdo->prepare('INSERT INTO `'.$db['prefix'].'admins` (full_name,email,username,password_hash,role,status) VALUES (?,?,?,?,"super_admin","active")');$s->execute([$a['name'],$a['email'],$a['username'],$a['password_hash']]);
 Db::upsertSetting($pdo,$db['prefix'],'installed_at',date('Y-m-d H:i:s'));
 $w=$_SESSION['install_whmcs']??[];if(!empty($w['url'])){Db::upsertSetting($pdo,$db['prefix'],'whmcs_url',$w['url']);Db::upsertSetting($pdo,$db['prefix'],'whmcs_api_identifier',$w['identifier']);Db::upsertSetting($pdo,$db['prefix'],'whmcs_api_secret',Crypto::encrypt($w['secret'],$cfg['app']['key']),true);Db::upsertSetting($pdo,$db['prefix'],'whmcs_status',$w['status']??'saved_untested');}
 $file=BASE_PATH.'/config/config.php';if(file_exists($file))throw new RuntimeException('Config already exists; not overwriting.');
 $tmp=$file.'.tmp';file_put_contents($tmp,'<?php return '.var_export($cfg,true).';',LOCK_EX);@chmod($tmp,0640);if(!rename($tmp,$file))throw new RuntimeException('Could not write config file.');
 file_put_contents(BASE_PATH.'/storage/installer.lock',date('c'),LOCK_EX);@chmod(BASE_PATH.'/storage/installer.lock',0640);
 unset($_SESSION['install_db'],$_SESSION['install_admin'],$_SESSION['install_whmcs']);
 install_page('Installation complete','<p class="alert">Portal installed. Sign in to the administrator area.</p><a class="btn" href="/admin/login">Administrator login</a>');
}catch(Throwable $e){Logger::log('installer','error',$e->getMessage());install_page('Installation failed','<p class="alert err">'.install_h($e->getMessage()).'</p><a href="/install">Retry</a>');}
