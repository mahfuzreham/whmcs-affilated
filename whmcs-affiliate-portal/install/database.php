<?php
declare(strict_types=1);
if($_SERVER['REQUEST_METHOD']==='POST'&&install_csrf_ok()){
 $c=['host'=>trim($_POST['host']??'localhost'),'port'=>(int)($_POST['port']??3306),'name'=>trim($_POST['name']??''),'user'=>trim($_POST['user']??''),'pass'=>(string)($_POST['pass']??''),'prefix'=>trim($_POST['prefix']??'aff_'),'charset'=>'utf8mb4'];
 try{if(!Db::validPrefix($c['prefix']))throw new RuntimeException('Invalid table prefix');$pdo=Db::connect($c);$_SESSION['install_db']=$c;header('Location: /install/admin.php');exit;}catch(Throwable $e){$error='Database connection failed: '.install_h($e->getMessage());}
}
$body=isset($error)?'<p class="alert err">'.$error.'</p>':'';
$body.='<form method="post" class="card">'.install_csrf().'<label>Database host<input name="host" value="localhost" required></label><label>Port<input name="port" value="3306" required></label><label>Database name<input name="name" required></label><label>Database username<input name="user" required></label><label>Database password<input type="password" name="pass"></label><label>Table prefix<input name="prefix" value="aff_" required></label><button class="btn">Connect database</button></form>';
install_page('Database connection',$body);
