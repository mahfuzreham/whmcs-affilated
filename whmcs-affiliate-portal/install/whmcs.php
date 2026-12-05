<?php
declare(strict_types=1);
if(empty($_SESSION['install_admin'])||empty($_SESSION['install_db'])){header('Location: /install');exit;}
if($_SERVER['REQUEST_METHOD']==='POST'&&install_csrf_ok()){
 $_SESSION['install_whmcs']=['url'=>WhmcsClient::normalizeUrl((string)($_POST['url']??'')),'identifier'=>trim($_POST['identifier']??''),'secret'=>(string)($_POST['secret']??''),'access_key'=>(string)($_POST['access_key']??'')];
 if(!empty($_SESSION['install_whmcs']['url'])&&!empty($_SESSION['install_whmcs']['identifier'])&&!empty($_SESSION['install_whmcs']['secret'])){try{$v=(new WhmcsClient($_SESSION['install_whmcs']['url'],$_SESSION['install_whmcs']['identifier'],$_SESSION['install_whmcs']['secret'],$_SESSION['install_whmcs']['access_key']?:null))->verify();if(!$v['connected'])throw new RuntimeException($v['message']);$_SESSION['install_whmcs']['status']='connected';}catch(Throwable $e){$error=$e->getMessage();}}
 if(empty($error)){header('Location: /install/finish.php');exit;}
}
$body=isset($error)?'<p class="alert err">'.install_h($error).'</p>':'';
$body.='<p>Use five read-only actions: GetClients, GetClientsProducts, GetClientsDomains, GetInvoices, GetProducts. You may leave credentials blank and configure them later.</p><form method="post" class="card">'.install_csrf().'<label>WHMCS URL<input name="url" placeholder="https://billing.example.com"></label><label>API Identifier<input name="identifier"></label><label>API Secret<input type="password" name="secret"></label><label>API Access Key (optional)<input type="password" name="access_key"></label><button class="btn">Verify and continue</button><button class="link" name="skip" value="1">Skip for now</button></form>';
install_page('WHMCS API settings',$body);
