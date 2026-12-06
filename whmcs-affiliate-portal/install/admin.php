<?php
declare(strict_types=1);
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
if(empty($_SESSION['install_db'])){header('Location: /install/database.php');exit;}
if($_SERVER['REQUEST_METHOD']==='POST'&&install_csrf_ok()){
 $n=trim((string)($_POST['name']??''));$e=trim((string)($_POST['email']??''));$u=trim((string)($_POST['username']??''));$p=(string)($_POST['password']??'');
 if($n&&filter_var($e,FILTER_VALIDATE_EMAIL)&&preg_match('/^[A-Za-z0-9_.-]{3,40}$/',$u)&&strlen($p)>=12){$_SESSION['install_admin']=['name'=>$n,'email'=>$e,'username'=>$u,'password_hash'=>password_hash($p,PASSWORD_DEFAULT)];header('Location: /install/whmcs.php');exit;} $error='Check the form; password must have at least 12 characters.';
}
$body=isset($error)?'<p class="alert err">'.install_h($error).'</p>':'';
$body.='<form method="post" class="card">'.install_csrf().'<label>Full name<input name="name" required></label><label>Email<input type="email" name="email" required></label><label>Username<input name="username" required></label><label>Password (12+ characters)<input type="password" name="password" minlength="12" required></label><button class="btn">Continue</button></form>';
install_page('Create administrator',$body);
