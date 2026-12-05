<?php
declare(strict_types=1);
$checks=['PHP 8.2+'=>version_compare(PHP_VERSION,'8.2.0','>='),'PDO'=>extension_loaded('pdo'),'PDO MySQL'=>extension_loaded('pdo_mysql'),'cURL'=>extension_loaded('curl'),'OpenSSL'=>extension_loaded('openssl'),'JSON'=>extension_loaded('json'),'mbstring'=>extension_loaded('mbstring'),'storage writable'=>is_writable(BASE_PATH.'/storage'),'config writable'=>is_writable(BASE_PATH.'/config')];
$bad=array_keys(array_filter($checks,static fn($v)=>!$v));
if($_SERVER['REQUEST_METHOD']==='POST'&&install_csrf_ok()&& !$bad){header('Location: /install/database.php');exit;}
$body='<ul>';foreach($checks as $k=>$v)$body.='<li>'.install_h($k).': '.($v?'OK':'MISSING').'</li>';$body.='</ul>';
if($bad)$body.='<p class="alert err">Fix the missing requirements before continuing.</p>';
else $body.='<form method="post">'.install_csrf().'<button class="btn">Continue</button></form>';
install_page('Installation requirements',$body);
