<?php
declare(strict_types=1);
if(empty($_SESSION['install_db'])){header('Location: /install/database.php');exit;}
$db=$_SESSION['install_db'];$m=new Migrator(Db::connect($db),$db['prefix'],BASE_PATH.'/database/migrations');$r=$m->run();
install_page('Database migrations','<p>Applied: '.install_h(implode(', ',$r['applied'])).'</p><p>Skipped: '.install_h(implode(', ',$r['skipped'])).'</p>');
