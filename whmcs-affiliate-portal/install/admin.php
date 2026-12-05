<?php
declare(strict_types=1);
if(empty($_SESSION['install_db'])){header('Location: /install/database.php');exit;}
if($_SERVER['REQUEST_METHOD']==='POST'&&install_csrf_ok()){
 $name=trim($_POST['name']??'');$email=trim($_POST['email']??'');$user=trim($_POST['username']??'');$pass=(string)($_POST['password']??'');
 if($name&&filter_var($email,FILTER_VALIDATE_EMAIL)&&preg_match('/^[A-Za-z0-9_.-]{3,40}$/',$user)&&strlen($pass)>=12){
  $_SESSION['install_admin']=['name'=>$name,'email'=>$email,'username'=>$user,'password_hash'=>password_hash($pass,PASSWORD_DEFAULT)];
  header('Location: /install/whmcs.php');exit;
 }$error='Enter valid admin details and a password of at least 12 characters.';
}
$body=isset($error)?'<p class="alert err">'.install_h($error).'</p>':'';
$body.='<form method="post" class="card">'.install_csrf().'<label>Full name<input name="name" required></label><label>Email<input type="email" name="email" required></label><label>Username<input name="username" required></label><label>Password (12+ characters)<input type="password" name="password" minlength="12" required></label><button class="btn">Continue</button></form>';
install_page('Create administrator',$body);
