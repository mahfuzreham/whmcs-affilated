<?php
declare(strict_types=1);
final class BrandingAdmin {
 public static function run(array $cfg,array $admin):void {
  $pdo=Db::connect($cfg['db']);$p=$cfg['db']['prefix'];
  if(session_status()!==PHP_SESSION_ACTIVE)app_start_session('aff_admin');
  if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
  $fields=['name'=>'Brand / company name','logo_url'=>'Logo image URL (HTTPS)','primary_color'=>'Primary HEX color','hero_title'=>'Homepage hero title','hero_subtitle'=>'Homepage hero description','cta_text'=>'Join button text','login_text'=>'Login button text','contact_email'=>'Contact email'];
  $defaults=['name'=>'HostPartner','logo_url'=>'','primary_color'=>'#5548e8','hero_title'=>'Turn hosting recommendations into recurring income.','hero_subtitle'=>'Join our hosting partner programme and earn by referring customers to hosting, domains and server services.','cta_text'=>'Join the partner programme','login_text'=>'Affiliate login','contact_email'=>''];
  $v=[];foreach($fields as $k=>$label)$v[$k]=Db::getSetting($pdo,$p,'brand_'.$k)??$defaults[$k];$ok='';$err='';
  if($_SERVER['REQUEST_METHOD']==='POST'){
   if(!isset($_POST['_csrf'],$_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],(string)$_POST['_csrf']))$err='Session expired. Reload and try again.';
   elseif(!in_array($admin['role'],['super_admin','admin'],true))$err='Administrator permission required.';
   else{
    foreach($fields as $k=>$label)$v[$k]=trim((string)($_POST[$k]??''));
    $limits=['name'=>80,'logo_url'=>500,'primary_color'=>7,'hero_title'=>150,'hero_subtitle'=>320,'cta_text'=>60,'login_text'=>40,'contact_email'=>190];
    foreach($limits as $k=>$n)$v[$k]=mb_substr($v[$k],0,$n);
    if($v['name']===''||!preg_match('/^#[0-9a-fA-F]{6}$/',$v['primary_color']))$err='Brand name and valid HEX color are required.';
    elseif($v['logo_url']!==''&&(!filter_var($v['logo_url'],FILTER_VALIDATE_URL)||strtolower((string)parse_url($v['logo_url'],PHP_URL_SCHEME))!=='https'))$err='Logo must be a valid HTTPS URL.';
    elseif($v['contact_email']!==''&&!filter_var($v['contact_email'],FILTER_VALIDATE_EMAIL))$err='Enter a valid contact email.';
    else{foreach($v as $k=>$value)Db::upsertSetting($pdo,$p,'brand_'.$k,$value);$ok='Homepage branding saved successfully.';}
   }
  }
  $e=static fn($x)=>h((string)$x);$body='<section class="card form-card"><span class="eyebrow">PUBLIC WEBSITE</span><h3>Brand identity & homepage content</h3><p class="muted">Update the public landing page without editing source code.</p>';
  if($ok!=='')$body.='<div class="alert">'.$e($ok).'</div>';if($err!=='')$body.='<div class="alert err">'.$e($err).'</div>';
  $body.='<form method="post"><input type="hidden" name="_csrf" value="'.$e($_SESSION['csrf']).'"><div class="form-grid">';
  foreach($fields as $k=>$label){$body.='<label>'.$e($label);if($k==='hero_subtitle')$body.='<textarea name="'.$k.'" rows="3">'.$e($v[$k]).'</textarea>';else $body.='<input name="'.$k.'" value="'.$e($v[$k]).'" '.(in_array($k,['name','primary_color'],true)?'required':'').'>'; $body.='</label>';}
  $body.='</div><button class="btn">Save homepage branding</button> <a class="btn btn-secondary" href="/" target="_blank" rel="noopener">Preview homepage ↗</a></form></section>';
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Branding settings</title><link rel="stylesheet" href="/assets/admin.css"></head><body><header class="top"><a class="brand" href="/admin">Affiliate Portal</a><nav><a href="/admin">Overview</a><a href="/admin/branding" aria-current="page">Branding</a><a href="/admin/manage">Manage</a><a href="/admin/whmcs">WHMCS</a></nav><form method="post" action="/admin/logout"><input type="hidden" name="_csrf" value="'.$e($_SESSION['csrf']).'"><button class="logout">Sign out</button></form></header><main class="wrap"><div class="page-heading"><div><span class="eyebrow">SITE CONFIGURATION</span><h1>Branding settings</h1></div></div>'.$body.'</main></body></html>';
 }
}