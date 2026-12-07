<?php
declare(strict_types=1);
final class LandingPage {

 public static function brandCss(array $cfg): void {
  $pdo=Db::connect($cfg['db']); $p=$cfg['db']['prefix'];
  $color=Db::getSetting($pdo,$p,'brand_primary_color')??'#5548e8';
  if(!preg_match('/^#[0-9a-fA-F]{6}$/',$color))$color='#5548e8';
  header('Content-Type: text/css; charset=utf-8'); header('Cache-Control: public, max-age=300'); echo ':root{--brand:'.$color.'}';
 }
 public static function render(array $cfg): void {
  $pdo=Db::connect($cfg['db']); $p=$cfg['db']['prefix'];
  $g=static fn($k,$d)=>Db::getSetting($pdo,$p,'brand_'.$k)??$d;
  $name=$g('name','HostPartner'); $logo=$g('logo_url',''); $color=$g('primary_color','#5548e8');
  if(!preg_match('/^#[0-9a-fA-F]{6}$/',$color))$color='#5548e8';
  $title=$g('hero_title','Turn hosting recommendations into recurring income.');
  $desc=$g('hero_subtitle','Join our hosting partner programme and earn by referring customers to hosting, domains and server services.');
  $cta=$g('cta_text','Join the partner programme'); $login=$g('login_text','Affiliate login'); $email=$g('contact_email','');
  $e=static fn($v)=>h((string)$v);
  $services=[['SH','Shared Hosting','Fast, secure hosting for websites and business sites'],['RH','Reseller Hosting','Start your own hosting business with white-label services'],['VPS','VPS Hosting','Flexible virtual servers for growing applications'],['DS','Dedicated Servers','Powerful resources for demanding workloads'],['SSL','Domains & SSL','Everything customers need to launch securely']];
  $cards=''; foreach($services as [$icon,$label,$copy])$cards.='<article class="service"><span>'.$e($icon).'</span><h3>'.$e($label).'</h3><p>'.$e($copy).'</p></article>';
  $brand=$logo!==''?'<img src="'.$e($logo).'" alt="'.$e($name).'">':'<b class="mark">H</b>';
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="description" content="'.$e($desc).'"><title>'.$e($name).' | Hosting Partner Programme</title><link rel="stylesheet" href="/assets/landing.css"><link rel="stylesheet" href="/brand.css"></head><body>
  <header><a class="brand" href="/">'.$brand.'<span>'.$e($name).'<small>HOSTING PARTNER PROGRAMME</small></span></a><nav><a href="#services">Services</a><a href="#steps">How it works</a><a href="#commission">Commission</a></nav><div><a class="login" href="/affiliate/login">'.$e($login).'</a><a class="button small" href="/affiliate/register">Join now</a></div></header>
  <main><section class="hero"><div><label>● HOSTING PARTNER PROGRAMME</label><h1>'.$e($title).'</h1><p>'.$e($desc).'</p><div class="actions"><a class="button" href="/affiliate/register">'.$e($cta).' →</a><a class="outline" href="/affiliate/login">'.$e($login).'</a></div><aside>✓ Referral tracking　 ✓ Transparent commissions　 ✓ Local payouts</aside></div><div class="visual"><div class="server"><small>HOSTING NETWORK</small><div>🟢　Shared Hosting <b>Online</b></div><div>🟢　Cloud VPS <b>Online</b></div><div>🟢　Dedicated Server <b>Online</b></div><section><small>FIRST QUALIFYING SALE</small><strong>50%</strong><span>Partner commission</span></section></div><i class="bubble one">⚡ Reliable hosting</i><i class="bubble two">↗ Recurring rewards</i></div></section>
  <section class="stats"><div><strong>50%</strong><span>First qualifying purchase</span></div><div><strong>10%</strong><span>Eligible renewals</span></div><div><strong>৳500</strong><span>Minimum withdrawal</span></div><div><strong>24/7</strong><span>Dashboard access</span></div></section>
  <section class="content" id="services"><label>WHAT YOU CAN PROMOTE</label><h2>Hosting products people need</h2><p>Recommend the right service for every website, business and growing project.</p><div class="services">'.$cards.'</div></section>
  <section class="steps" id="steps"><label>GET STARTED IN MINUTES</label><h2>Your referrals. Your rewards.</h2><div class="stepgrid"><article><b>01</b><h3>Create your account</h3><p>Register and get your unique referral link.</p></article><article><b>02</b><h3>Share hosting services</h3><p>Promote hosting, domains, VPS and servers.</p></article><article><b>03</b><h3>Track and earn</h3><p>Monitor referred clients and commissions.</p></article><article><b>04</b><h3>Request payout</h3><p>Submit eligible withdrawals through local methods.</p></article></div></section>
  <section class="commission" id="commission"><div><label>REWARDING PARTNERSHIPS</label><h2>Earn from first orders and eligible renewals.</h2><p>Commission rates follow active product rules configured by the administrator.</p><a class="button" href="/affiliate/register">'.$e($cta).' →</a></div><div class="rates"><div><small>FIRST PURCHASE</small><strong>50%</strong></div><div><small>ELIGIBLE RENEWALS</small><strong>10%</strong></div><p>Commission eligibility is subject to programme terms.</p></div></section>
  <section class="last"><div><label>READY TO GROW TOGETHER?</label><h2>Start sharing. Start earning.</h2></div><a class="button" href="/affiliate/register">'.$e($cta).' →</a></section></main>
  <footer><a class="brand" href="/">'.$brand.'<span>'.$e($name).'<small>HOSTING PARTNER PROGRAMME</small></span></a><span>© '.date('Y').' '.$e($name).'</span><div><a href="/affiliate/login">Affiliate login</a><a href="/admin/login">Admin</a>'.($email!==''?'<a href="mailto:'.$e($email).'">'.$e($email).'</a>':'').'</div></footer></body></html>';
 }
}