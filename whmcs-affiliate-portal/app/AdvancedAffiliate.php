<?php
declare(strict_types=1);

/**
 * Advanced affiliate programme screens and workflows.
 * Uses the existing portal session, database and manual payout controls.
 */
final class AdvancedAffiliate
{
    private static function db(array $cfg): PDO { return Db::connect($cfg['db']); }
    private static function p(array $cfg): string { return (string)$cfg['db']['prefix']; }
    private static function table(string $p,string $name): string { return '`'.$p.$name.'`'; }
    private static function csrf(): string {
        if (session_status() !== PHP_SESSION_ACTIVE) { app_start_session('aff_admin'); }
        if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
        return '<input type="hidden" name="_csrf" value="'.h((string)$_SESSION['csrf']).'">';
    }
    private static function validCsrf(): bool {
        return isset($_POST['_csrf'],$_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'],(string)$_POST['_csrf']);
    }
    private static function page(string $title,string $body,string $nav): void {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>'.h($title).'</title><link rel="stylesheet" href="/assets/admin.css"><link rel="stylesheet" href="/assets/affiliate.css"></head><body>'.$nav.'<main class="wrap"><div class="page-heading"><div><span class="eyebrow">RESELLNOM ADVANCED AFFILIATE</span><h1>'.h($title).'</h1></div></div>'.$body.'</main></body></html>';
    }
    private static function adminNav(string $active): string {
        $links=['/admin/advanced-affiliates'=>'Partners','/admin/affiliate-levels'=>'Levels','/admin/affiliate-coupons'=>'Coupons','/admin/affiliate-links'=>'Short links','/admin/affiliate-targets'=>'Targets','/admin/affiliate-tasks'=>'Tasks'];
        $out='<header class="top"><a class="brand" href="/admin"><span class="brand-mark">R</span><span>ResellNom <span class="brand-light">Partners</span></span></a><nav>';
        foreach($links as $url=>$label)$out.='<a href="'.$url.'"'.($url===$active?' aria-current="page"':'').'>'.h($label).'</a>';
        $out.='</nav><a class="logout" href="/admin">Main admin</a></header>'; return $out;
    }
    private static function memberNav(string $active): string {
        $links=['/affiliate/dashboard'=>'Overview','/affiliate/links'=>'My links','/affiliate/coupons'=>'My coupons','/affiliate/team'=>'My team','/affiliate/targets'=>'Targets','/affiliate/tasks'=>'Tasks'];
        $out='<header class="top"><a class="brand" href="/affiliate/dashboard"><span class="brand-mark">R</span><span>ResellNom <span class="brand-light">Partner</span></span></a><nav>';
        foreach($links as $url=>$label)$out.='<a href="'.$url.'"'.($url===$active?' aria-current="page"':'').'>'.h($label).'</a>';
        $out.='</nav><form method="post" action="/affiliate/logout"><input type="hidden" name="_csrf" value="'.h((string)($_SESSION['affiliate_csrf']??'')).'"><button class="logout">Sign out</button></form></header>'; return $out;
    }
    private static function alert(string $msg,bool $bad=false): string { return '<div class="alert'.($bad?' err':'').'">'.h($msg).'</div>'; }
    private static function rows(PDO $pdo,string $sql,array $args=[]): array { $s=$pdo->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC); }
    private static function cell(string $v): string { return h($v); }
    private static function tableHtml(array $headers,array $rows): string {
        $o='<div class="table-scroll"><table><thead><tr>';foreach($headers as $h1)$o.='<th>'.h($h1).'</th>';$o.='</tr></thead><tbody>';
        foreach($rows as $r){$o.='<tr>';foreach($r as $c)$o.='<td>'.$c.'</td>';$o.='</tr>';}
        if(!$rows)$o.='<tr><td class="empty" colspan="'.count($headers).'">No records yet.</td></tr>';
        return $o.'</tbody></table></div>';
    }

    public static function redirect(array $cfg,string $slug): void {
        if(!preg_match('/^[A-Za-z0-9_-]{3,80}$/',$slug)){http_response_code(404);exit('Link not found');}
        $pdo=self::db($cfg);$p=self::p($cfg);
        $st=$pdo->prepare('SELECT id,affiliate_id,destination_url,is_active FROM '.self::table($p,'affiliate_short_links').' WHERE slug=? LIMIT 1');
        $st->execute([$slug]);$link=$st->fetch(PDO::FETCH_ASSOC);
        if(!$link || !(int)$link['is_active']){http_response_code(404);exit('Link not found');}
        $url=(string)$link['destination_url'];
        $parts=parse_url($url);
        if(!$parts || !in_array(strtolower((string)($parts['scheme']??'')),['http','https'],true) || empty($parts['host'])){http_response_code(400);exit('Invalid destination');}
        $pdo->prepare('UPDATE '.self::table($p,'affiliate_short_links').' SET clicks=clicks+1 WHERE id=?')->execute([(int)$link['id']]);
        $base=Db::getSetting($pdo,$p,'whmcs_url')?:$url;
        $separator=str_contains($url,'?')?'&':'?';
        $target=$url.$separator.'ref='.rawurlencode((string)self::rows($pdo,'SELECT referral_code FROM '.self::table($p,'affiliates').' WHERE id=?',[(int)$link['affiliate_id']])[0]['referral_code']);
        header('Location: '.$target,true,302);exit;
    }

    public static function admin(array $cfg,array $admin,string $uri): void {
        $pdo=self::db($cfg);$p=self::p($cfg);$msg='';$bad=false;
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!self::validCsrf()){$msg='Session expired. Reload this page and try again.';$bad=true;}
            else try {
                $action=(string)($_POST['action']??'');
                if($uri==='/admin/advanced-affiliates' && $action==='assign_level'){
                    $affiliateId=(int)($_POST['affiliate_id']??0);$levelId=(int)($_POST['level_id']??0);
                    if($affiliateId<1||$levelId<1)throw new InvalidArgumentException('Choose an affiliate and level.');
                    $pdo->prepare('UPDATE '.self::table($p,'affiliates').' SET level_id=? WHERE id=?')->execute([$levelId,$affiliateId]);$msg='Affiliate level updated.';
                } elseif($uri==='/admin/affiliate-levels' && $action==='save_level'){
                    $name=trim((string)($_POST['name']??''));$slug=strtolower(trim((string)($_POST['slug']??'')));
                    $first=(string)($_POST['first_rate']??'');$renew=(string)($_POST['renewal_rate']??'');$parent=(string)($_POST['parent_rate']??'');
                    if($name===''||!preg_match('/^[a-z0-9-]{2,80}$/',$slug))throw new InvalidArgumentException('Enter a level name and valid slug.');
                    foreach([$first,$renew,$parent] as $v)if($v!==''&&(!is_numeric($v)||(float)$v<0||(float)$v>100))throw new InvalidArgumentException('Commission rates must be between 0 and 100.');
                    $st=$pdo->prepare('INSERT INTO '.self::table($p,'affiliate_levels').' (name,slug,sort_order,first_rate,renewal_rate,parent_override_rate,minimum_paid_sales,minimum_revenue,is_default,is_active) VALUES (?,?,?,?,?,?,?,?,0,1)');
                    $st->execute([$name,$slug,(int)($_POST['sort_order']??0),$first===''?null:$first,$renew===''?null:$renew,$parent===''?null:$parent,max(0,(int)($_POST['minimum_sales']??0)),max(0,(float)($_POST['minimum_revenue']??0))]);$msg='Affiliate level created.';
                } elseif($uri==='/admin/affiliate-coupons' && $action==='save_coupon'){
                    $affiliate=(int)($_POST['affiliate_id']??0);$code=strtoupper(trim((string)($_POST['code']??'')));$label=trim((string)($_POST['label']??''));
                    $type=(string)($_POST['discount_type']??'percent');$value=(float)($_POST['discount_value']??0);$rate=trim((string)($_POST['commission_rate']??''));
                    if($affiliate<1||!preg_match('/^[A-Z0-9_-]{3,40}$/',$code)||$label===''||!in_array($type,['percent','fixed'],true)||$value<=0)throw new InvalidArgumentException('Complete the coupon fields with valid values.');
                    if($type==='percent'&&$value>100)throw new InvalidArgumentException('Percentage discount cannot exceed 100%.');
                    if($rate!==''&&(!is_numeric($rate)||(float)$rate<0||(float)$rate>100))throw new InvalidArgumentException('Commission override must be between 0 and 100.');
                    $st=$pdo->prepare('INSERT INTO '.self::table($p,'affiliate_coupons').' (affiliate_id,code,label,discount_type,discount_value,commission_rate,starts_at,expires_at,max_uses,is_active) VALUES (?,?,?,?,?,?,?,?,?,1)');
                    $st->execute([$affiliate,$code,$label,$type,$value,$rate===''?null:$rate,(!empty($_POST['starts_at'])?date('Y-m-d H:i:s',strtotime((string)$_POST['starts_at'])):null),(!empty($_POST['expires_at'])?date('Y-m-d H:i:s',strtotime((string)$_POST['expires_at'])):null),($_POST['max_uses']??'')===''?null:max(1,(int)$_POST['max_uses'])]);$msg='Coupon created.';
                } elseif($uri==='/admin/affiliate-links' && $action==='save_link'){
                    $affiliate=(int)($_POST['affiliate_id']??0);$slug=trim((string)($_POST['slug']??''));$dest=trim((string)($_POST['destination_url']??''));$label=trim((string)($_POST['campaign_name']??''));
                    if($affiliate<1||!preg_match('/^[A-Za-z0-9_-]{3,80}$/',$slug)||!filter_var($dest,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($dest,PHP_URL_SCHEME)),['http','https'],true))throw new InvalidArgumentException('Enter a valid affiliate, slug and HTTP(S) destination URL.');
                    $pdo->prepare('INSERT INTO '.self::table($p,'affiliate_short_links').' (affiliate_id,slug,destination_url,campaign_name) VALUES (?,?,?,?)')->execute([$affiliate,$slug,$dest,$label?:null]);$msg='Short link created.';
                } elseif($uri==='/admin/affiliate-targets' && $action==='save_target'){
                    $name=trim((string)($_POST['name']??''));$metric=(string)($_POST['metric']??'paid_sales');$target=(float)($_POST['target_value']??0);$reward=(float)($_POST['reward_amount']??0);
                    if($name===''||!in_array($metric,['paid_sales','qualified_clicks','revenue','new_clients','active_services'],true)||$target<=0||$reward<0||strtoupper((string)($_POST['currency']??'BDT'))!=='BDT')throw new InvalidArgumentException('Enter a valid target and reward.');
                    $startRaw=(string)($_POST['starts_at']??'');$endRaw=(string)($_POST['ends_at']??'');if(!$startRaw||!$endRaw||strtotime($endRaw)<=strtotime($startRaw))throw new InvalidArgumentException('Choose a valid campaign date range.');$start=date('Y-m-d H:i:s',strtotime($startRaw));$end=date('Y-m-d H:i:s',strtotime($endRaw));
                    $pdo->prepare('INSERT INTO '.self::table($p,'affiliate_target_campaigns').' (name,description,metric,target_value,reward_amount,currency,starts_at,ends_at,status,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([$name,trim((string)($_POST['description']??''))?:null,$metric,$target,$reward,strtoupper((string)($_POST['currency']??'BDT')),$start,$end,'active',(int)$admin['id']]);$msg='Target campaign created and activated.';
                } elseif($uri==='/admin/affiliate-tasks' && $action==='save_task'){
                    $title=trim((string)($_POST['title']??''));$instructions=trim((string)($_POST['instructions']??''));$reward=(float)($_POST['reward_amount']??0);
                    if($title===''||$instructions===''||$reward<0||strtoupper((string)($_POST['currency']??'BDT'))!=='BDT')throw new InvalidArgumentException('Enter a task title, instructions and valid reward.');
                    $pdo->prepare('INSERT INTO '.self::table($p,'affiliate_tasks').' (title,instructions,reward_amount,currency,starts_at,ends_at,max_submissions,status,created_by) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$title,$instructions,$reward,strtoupper((string)($_POST['currency']??'BDT')),(!empty($_POST['starts_at'])?date('Y-m-d H:i:s',strtotime((string)$_POST['starts_at'])):null),(!empty($_POST['ends_at'])?date('Y-m-d H:i:s',strtotime((string)$_POST['ends_at'])):null),($_POST['max_submissions']??'')===''?null:max(1,(int)$_POST['max_submissions']),'active',(int)$admin['id']]);$msg='Task published.';
                } elseif($uri==='/admin/affiliate-targets' && $action==='approve_target_reward'){
                    $progressId=(int)($_POST['progress_id']??0); if($progressId<1) throw new InvalidArgumentException('Invalid target reward.');
                    $pdo->beginTransaction();
                    $st=$pdo->prepare('SELECT p.*,c.reward_amount,c.currency FROM '.self::table($p,'affiliate_target_progress').' p JOIN '.self::table($p,'affiliate_target_campaigns').' c ON c.id=p.campaign_id WHERE p.id=? FOR UPDATE');$st->execute([$progressId]);$pr=$st->fetch(PDO::FETCH_ASSOC);
                    if(!$pr||$pr['reward_status']!=='earned') throw new RuntimeException('Target reward is not awaiting approval.');
                    if((float)$pr['reward_amount']>0){
                        $ledger=$pdo->prepare('INSERT IGNORE INTO '.self::table($p,'wallet_ledger').' (affiliate_id,entry_type,reference_type,reference_id,amount,currency,idempotency_key,description) VALUES (?,\'target_reward\',\'target_reward\',?,?,?,?,?)');
                        $ledger->execute([(int)$pr['affiliate_id'],$progressId,(float)$pr['reward_amount'],$pr['currency'],'target-reward:'.$progressId,'Approved target campaign reward']);
                    }
                    $pdo->prepare('UPDATE '.self::table($p,'affiliate_target_progress').' SET reward_status="paid" WHERE id=? AND reward_status="earned"')->execute([$progressId]);
                    $pdo->commit();$msg='Target reward approved and credited to the affiliate wallet.';
                } elseif($uri==='/admin/affiliate-tasks' && $action==='review_task'){
                    $id=(int)($_POST['submission_id']??0);$status=(string)($_POST['status']??'');$note=trim((string)($_POST['review_note']??''));
                    if($id<1||!in_array($status,['approved','rejected'],true))throw new InvalidArgumentException('Invalid task review.');
                    $pdo->beginTransaction();
                    $st=$pdo->prepare('SELECT s.*,t.reward_amount,t.currency FROM '.self::table($p,'affiliate_task_submissions').' s JOIN '.self::table($p,'affiliate_tasks').' t ON t.id=s.task_id WHERE s.id=? FOR UPDATE');$st->execute([$id]);$sub=$st->fetch(PDO::FETCH_ASSOC);
                    if(!$sub||$sub['status']!=='submitted')throw new RuntimeException('Submission is no longer pending.');
                    $pdo->prepare('UPDATE '.self::table($p,'affiliate_task_submissions').' SET status=?,reviewed_by=?,review_note=?,reviewed_at=NOW() WHERE id=?')->execute([$status,(int)$admin['id'],$note?:null,$id]);
                    if($status==='approved'){
                        $pdo->prepare('INSERT INTO '.self::table($p,'wallet_ledger').' (affiliate_id,entry_type,reference_type,reference_id,amount,currency,idempotency_key,description) VALUES (?,?,?,?,?,?,?,?)')->execute([(int)$sub['affiliate_id'],'task_reward','task_submission',$id,(float)$sub['reward_amount'],$sub['currency'],'task-reward:'.$id,'Approved affiliate task reward']);
                        $pdo->prepare('UPDATE '.self::table($p,'affiliate_task_submissions').' SET status="paid" WHERE id=?')->execute([$id]);
                    }
                    $pdo->commit();$msg=$status==='approved'?'Task approved and reward credited to wallet.':'Task submission rejected.';
                } else throw new InvalidArgumentException('Unknown action.');
            } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$msg=$e->getMessage();$bad=true;}
        }
        $affiliates=self::rows($pdo,'SELECT id,full_name,email,referral_code FROM '.self::table($p,'affiliates').' ORDER BY full_name');
        $opts='';foreach($affiliates as $a)$opts.='<option value="'.(int)$a['id'].'">'.h($a['full_name'].' · '.$a['referral_code']).'</option>';
        $body=$msg!==''?self::alert($msg,$bad):'';
        if($uri==='/admin/advanced-affiliates'){
            $levelOpts='';$levels=self::rows($pdo,'SELECT id,name FROM '.self::table($p,'affiliate_levels').' WHERE is_active=1 ORDER BY sort_order,id');
            foreach($levels as $lv)$levelOpts.='<option value="'.(int)$lv['id'].'">'.h($lv['name']).'</option>';
            $body.='<section class="card form-card"><h3>Assign affiliate level</h3><form method="post">'.self::csrf().'<input type="hidden" name="action" value="assign_level"><div class="form-grid"><label>Affiliate<select name="affiliate_id" required>'.$opts.'</select></label><label>Level<select name="level_id" required>'.$levelOpts.'</select></label></div><button class="btn">Save level</button></form></section>';
            $counts=self::rows($pdo,'SELECT COUNT(*) total FROM '.self::table($p,'affiliates'))[0];
            $body.='<section class="stat-grid"><article class="stat-card"><span>Affiliate partners</span><strong>'.(int)$counts['total'].'</strong></article><article class="stat-card"><span>Levels configured</span><strong>'.count($levels).'</strong></article></section><section class="card"><h3>Programme management</h3><p class="muted">90-day hybrid attribution is enabled by configuration. Parent commission overrides are defined per affiliate level. Rewards are credited only after administrator approval.</p><div class="quick-links"><a href="/admin/affiliate-levels">Manage levels →</a><a href="/admin/affiliate-coupons">Manage coupons →</a><a href="/admin/affiliate-links">Manage short links →</a><a href="/admin/affiliate-targets">Manage targets →</a><a href="/admin/affiliate-tasks">Manage tasks →</a></div></section>';
        } elseif($uri==='/admin/affiliate-levels'){
            $body.='<section class="card form-card"><h3>Create affiliate level</h3><form method="post">'.self::csrf().'<input type="hidden" name="action" value="save_level"><div class="form-grid"><label>Name<input name="name" required></label><label>Slug<input name="slug" placeholder="gold-partner" required></label><label>Sort order<input type="number" name="sort_order" value="0"></label><label>First sale rate %<input type="number" name="first_rate" min="0" max="100" step=".01"></label><label>Renewal rate %<input type="number" name="renewal_rate" min="0" max="100" step=".01"></label><label>Parent override %<input type="number" name="parent_rate" min="0" max="100" step=".01"></label><label>Minimum paid sales<input type="number" min="0" name="minimum_sales" value="0"></label><label>Minimum revenue<input type="number" min="0" step=".01" name="minimum_revenue" value="0"></label></div><button class="btn">Create level</button></form></section>';
            $list=self::rows($pdo,'SELECT name,slug,first_rate,renewal_rate,parent_override_rate,minimum_paid_sales,minimum_revenue,is_active FROM '.self::table($p,'affiliate_levels').' ORDER BY sort_order,id');
            $rr=[];foreach($list as $r)$rr[]=[h($r['name']),'<code>'.h($r['slug']).'</code>',h($r['first_rate']===null?'Default':$r['first_rate'].'%'),h($r['renewal_rate']===null?'Default':$r['renewal_rate'].'%'),h($r['parent_override_rate']===null?'Off':$r['parent_override_rate'].'%'),(int)$r['minimum_paid_sales'],h((string)$r['minimum_revenue']),h($r['is_active']?'Active':'Disabled')];
            $body.='<section class="card table-card"><h3>Configured levels</h3>'.self::tableHtml(['Level','Slug','First sale','Renewal','Parent override','Sales target','Revenue target','Status'],$rr).'</section>';
        } elseif($uri==='/admin/affiliate-coupons'){
            $body.='<section class="card form-card"><h3>Create affiliate coupon</h3><form method="post">'.self::csrf().'<input type="hidden" name="action" value="save_coupon"><div class="form-grid"><label>Affiliate<select name="affiliate_id" required>'.$opts.'</select></label><label>Coupon code<input name="code" required></label><label>Display label<input name="label" required></label><label>Discount type<select name="discount_type"><option value="percent">Percent</option><option value="fixed">Fixed amount</option></select></label><label>Discount value<input type="number" name="discount_value" min=".01" step=".01" required></label><label>Commission override % (optional)<input type="number" name="commission_rate" min="0" max="100" step=".01"></label><label>Starts at<input type="datetime-local" name="starts_at"></label><label>Expires at<input type="datetime-local" name="expires_at"></label><label>Maximum uses<input type="number" min="1" name="max_uses"></label></div><button class="btn">Create coupon</button></form></section>';
            $list=self::rows($pdo,'SELECT c.code,c.label,a.full_name,c.discount_type,c.discount_value,c.used_count,c.max_uses,c.expires_at,c.is_active FROM '.self::table($p,'affiliate_coupons').' c JOIN '.self::table($p,'affiliates').' a ON a.id=c.affiliate_id ORDER BY c.id DESC LIMIT 200');
            $rr=[];foreach($list as $r)$rr[]=['<code>'.h($r['code']).'</code>',h($r['label']),h($r['full_name']),h($r['discount_value'].' '.$r['discount_type']),(int)$r['used_count'].' / '.h($r['max_uses']??'∞'),h($r['expires_at']??'Never'),h($r['is_active']?'Active':'Disabled')];
            $body.='<section class="card table-card"><h3>Coupons</h3>'.self::tableHtml(['Code','Label','Affiliate','Discount','Uses','Expires','Status'],$rr).'</section>';
        } elseif($uri==='/admin/affiliate-links'){
            $body.='<section class="card form-card"><h3>Create short referral link</h3><form method="post">'.self::csrf().'<input type="hidden" name="action" value="save_link"><div class="form-grid"><label>Affiliate<select name="affiliate_id" required>'.$opts.'</select></label><label>Short slug<input name="slug" placeholder="summer-hosting" required></label><label>Destination URL<input type="url" name="destination_url" placeholder="https://resellnom.com/hosting" required></label><label>Campaign label<input name="campaign_name"></label></div><button class="btn">Create link</button></form></section>';
            $list=self::rows($pdo,'SELECT l.slug,l.destination_url,l.campaign_name,l.clicks,l.is_active,a.full_name FROM '.self::table($p,'affiliate_short_links').' l JOIN '.self::table($p,'affiliates').' a ON a.id=l.affiliate_id ORDER BY l.id DESC LIMIT 200');
            $rr=[];foreach($list as $r)$rr[]=['<code>/go/'.h($r['slug']).'</code>',h($r['full_name']),h($r['campaign_name']??'—'),'<a href="'.h($r['destination_url']).'" rel="noopener" target="_blank">Destination</a>',(int)$r['clicks'],h($r['is_active']?'Active':'Disabled')];
            $body.='<section class="card table-card"><h3>Short links</h3>'.self::tableHtml(['Short URL','Affiliate','Campaign','Destination','Clicks','Status'],$rr).'</section>';
        } elseif($uri==='/admin/affiliate-targets'){
            $body.='<section class="card form-card"><h3>Create target campaign</h3><form method="post">'.self::csrf().'<input type="hidden" name="action" value="save_target"><div class="form-grid"><label>Campaign name<input name="name" required></label><label>Metric<select name="metric"><option value="paid_sales">Paid sales</option><option value="qualified_clicks">Qualified clicks</option><option value="revenue">Revenue</option><option value="new_clients">New clients</option><option value="active_services">Active services</option></select></label><label>Target value<input type="number" name="target_value" min=".01" step=".01" required></label><label>Reward amount<input type="number" name="reward_amount" min="0" step=".01" required></label><label>Currency<select name="currency"><option>BDT</option></select></label><label>Starts at<input type="datetime-local" name="starts_at" required></label><label>Ends at<input type="datetime-local" name="ends_at" required></label></div><label>Description<textarea name="description"></textarea></label><button class="btn">Publish target</button></form></section>';
            $list=self::rows($pdo,'SELECT name,metric,target_value,reward_amount,currency,starts_at,ends_at,status FROM '.self::table($p,'affiliate_target_campaigns').' ORDER BY id DESC LIMIT 100');
            $rr=[];foreach($list as $r)$rr[]=[h($r['name']),h($r['metric']),h($r['target_value']),h($r['reward_amount'].' '.$r['currency']),h($r['starts_at']),h($r['ends_at']),h($r['status'])];
            $body.='<section class="card table-card"><h3>Target campaigns</h3>'.self::tableHtml(['Campaign','Metric','Target','Reward','Starts','Ends','Status'],$rr).'</section>';
            $progress=self::rows($pdo,'SELECT p.id,p.progress_value,p.reward_status,a.full_name,c.name,c.target_value,c.reward_amount,c.currency FROM '.self::table($p,'affiliate_target_progress').' p JOIN '.self::table($p,'affiliate_target_campaigns').' c ON c.id=p.campaign_id JOIN '.self::table($p,'affiliates').' a ON a.id=p.affiliate_id ORDER BY p.id DESC LIMIT 150');
            $pr=[];foreach($progress as $r){$act=$r['reward_status']==='earned'?'<form method="post">'.self::csrf().'<input type="hidden" name="action" value="approve_target_reward"><input type="hidden" name="progress_id" value="'.(int)$r['id'].'"><button class="btn">Approve & credit</button></form>':'—';$pr[]=[h($r['full_name']),h($r['name']),h($r['progress_value'].' / '.$r['target_value']),h($r['reward_amount'].' '.$r['currency']),h($r['reward_status']),$act];}
            $body.='<section class="card table-card"><h3>Target reward approvals</h3>'.self::tableHtml(['Affiliate','Campaign','Progress','Reward','Status','Action'],$pr).'</section>';
        } elseif($uri==='/admin/affiliate-tasks'){
            $body.='<section class="card form-card"><h3>Publish affiliate task</h3><form method="post">'.self::csrf().'<input type="hidden" name="action" value="save_task"><div class="form-grid"><label>Task title<input name="title" required></label><label>Reward amount<input type="number" name="reward_amount" min="0" step=".01" required></label><label>Currency<select name="currency"><option>BDT</option></select></label><label>Starts at<input type="datetime-local" name="starts_at"></label><label>Ends at<input type="datetime-local" name="ends_at"></label><label>Maximum submissions<input type="number" min="1" name="max_submissions"></label></div><label>Instructions<textarea name="instructions" required></textarea></label><button class="btn">Publish task</button></form></section>';
            $list=self::rows($pdo,'SELECT id,title,reward_amount,currency,status FROM '.self::table($p,'affiliate_tasks').' ORDER BY id DESC LIMIT 100');
            $rr=[];foreach($list as $r)$rr[]=['#'.(int)$r['id'],h($r['title']),h($r['reward_amount'].' '.$r['currency']),h($r['status'])];
            $body.='<section class="card table-card"><h3>Tasks</h3>'.self::tableHtml(['ID','Task','Reward','Status'],$rr).'</section>';
            $subs=self::rows($pdo,'SELECT s.id,s.evidence_url,s.evidence_note,s.status,s.submitted_at,t.title,a.full_name FROM '.self::table($p,'affiliate_task_submissions').' s JOIN '.self::table($p,'affiliate_tasks').' t ON t.id=s.task_id JOIN '.self::table($p,'affiliates').' a ON a.id=s.affiliate_id ORDER BY s.id DESC LIMIT 100');
            $rr=[];foreach($subs as $r){$evidence=$r['evidence_url']?'<a href="'.h($r['evidence_url']).'" target="_blank" rel="noopener">Open evidence</a>':'—';$rr[]=['#'.(int)$r['id'],h($r['full_name']),h($r['title']),$evidence,h($r['evidence_note']??''),h($r['status']),$r['status']==='submitted'?'<form method="post">'.self::csrf().'<input type="hidden" name="action" value="review_task"><input type="hidden" name="submission_id" value="'.(int)$r['id'].'"><input type="hidden" name="status" value="approved"><button class="btn">Approve reward</button></form><form method="post">'.self::csrf().'<input type="hidden" name="action" value="review_task"><input type="hidden" name="submission_id" value="'.(int)$r['id'].'"><input type="hidden" name="status" value="rejected"><button class="btn btn-secondary">Reject</button></form>':'—'];}
            $body.='<section class="card table-card"><h3>Task submissions</h3>'.self::tableHtml(['ID','Affiliate','Task','Evidence','Note','Status','Review'],$rr).'</section>';
        }
        self::page('Affiliate programme · '.ucwords(str_replace('/admin/affiliate-','',$uri)),$body,self::adminNav($uri));
    }

    public static function member(array $cfg,array $affiliate,string $uri): void {
        $pdo=self::db($cfg);$p=self::p($cfg);$id=(int)$affiliate['id'];$msg='';$bad=false;
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!isset($_POST['_csrf'],$_SESSION['affiliate_csrf'])||!hash_equals((string)$_SESSION['affiliate_csrf'],(string)$_POST['_csrf'])){$msg='Session expired.';$bad=true;}
            else try {
                if($uri==='/affiliate/tasks'&&($_POST['action']??'')==='submit_task'){
                    $task=(int)($_POST['task_id']??0);$url=trim((string)($_POST['evidence_url']??''));$note=trim((string)($_POST['evidence_note']??''));
                    if($url!==''&&!filter_var($url,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Evidence URL must be valid.');
                    $t=self::rows($pdo,'SELECT id,max_submissions FROM '.self::table($p,'affiliate_tasks').' WHERE id=? AND status="active" AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW())',[$task])[0]??null;
                    if(!$t)throw new RuntimeException('Task is not currently available.');
                    $count=(int)self::rows($pdo,'SELECT COUNT(*) n FROM '.self::table($p,'affiliate_task_submissions').' WHERE task_id=?',[$task])[0]['n'];
                    if($t['max_submissions']!==null&&$count>=(int)$t['max_submissions'])throw new RuntimeException('This task has reached its submission limit.');
                    $pdo->prepare('INSERT INTO '.self::table($p,'affiliate_task_submissions').' (task_id,affiliate_id,evidence_url,evidence_note) VALUES (?,?,?,?)')->execute([$task,$id,$url?:null,$note?:null]);$msg='Task evidence submitted for review.';
                }
            }catch(Throwable $e){$msg=$e->getMessage();$bad=true;}
        }
        $body=$msg!==''?self::alert($msg,$bad):'';
        if($uri==='/affiliate/links'){
            $links=self::rows($pdo,'SELECT slug,destination_url,campaign_name,clicks FROM '.self::table($p,'affiliate_short_links').' WHERE affiliate_id=? AND is_active=1 ORDER BY id DESC',[$id]);$rr=[];
            foreach($links as $r)$rr[]=['<code>'.h(app_base_url().'/go/'.$r['slug']).'</code>',h($r['campaign_name']??'—'),(int)$r['clicks'],'<a href="'.h($r['destination_url']).'" target="_blank" rel="noopener">Destination</a>'];
            $body.='<section class="card table-card"><h3>Your short links</h3>'.self::tableHtml(['Referral URL','Campaign','Clicks','Destination'],$rr).'</section>';
        }elseif($uri==='/affiliate/coupons'){
            $list=self::rows($pdo,'SELECT code,label,discount_type,discount_value,used_count,expires_at FROM '.self::table($p,'affiliate_coupons').' WHERE affiliate_id=? AND is_active=1 ORDER BY id DESC',[$id]);$rr=[];
            foreach($list as $r)$rr[]=['<code>'.h($r['code']).'</code>',h($r['label']),h($r['discount_value'].' '.$r['discount_type']),(int)$r['used_count'],h($r['expires_at']??'Never')];
            $body.='<section class="card table-card"><h3>Your active coupons</h3>'.self::tableHtml(['Code','Label','Discount','Uses','Expires'],$rr).'</section>';
        }elseif($uri==='/affiliate/team'){
            $list=self::rows($pdo,'SELECT full_name,email,referral_code,status,created_at FROM '.self::table($p,'affiliates').' WHERE parent_affiliate_id=? ORDER BY id DESC',[$id]);$rr=[];
            foreach($list as $r)$rr[]=[h($r['full_name']),h($r['email']),'<code>'.h($r['referral_code']).'</code>',h($r['status']),h(date('d M Y',strtotime($r['created_at'])))];
            $body.='<section class="card form-card"><h3>Your partner invitation link</h3><p class="muted">Share this link. New partners will be placed under your affiliate account after registration and admin approval.</p><div class="referral-link"><code>'.h(app_base_url().'/affiliate/register?ref='.$affiliate['referral_code']).'</code></div></section><section class="card table-card"><h3>Your direct sub-affiliates</h3><p class="muted">Sub-affiliates must register through your invitation URL. Referral tree depth is unlimited by programme policy.</p>'.self::tableHtml(['Name','Email','Code','Status','Joined'],$rr).'</section>';
        }elseif($uri==='/affiliate/targets'){
            $list=self::rows($pdo,'SELECT c.name,c.metric,c.target_value,c.reward_amount,c.currency,c.starts_at,c.ends_at,COALESCE(p.progress_value,0) progress,COALESCE(p.reward_status,"not_earned") reward_status FROM '.self::table($p,'affiliate_target_campaigns').' c LEFT JOIN '.self::table($p,'affiliate_target_progress').' p ON p.campaign_id=c.id AND p.affiliate_id=? WHERE c.status="active" AND c.starts_at<=NOW() AND c.ends_at>=NOW() ORDER BY c.ends_at',[$id]);$rr=[];
            foreach($list as $r)$rr[]=[h($r['name']),h($r['metric']),h($r['progress'].' / '.$r['target_value']),h($r['reward_amount'].' '.$r['currency']),h($r['reward_status']),h($r['ends_at'])];
            $body.='<section class="card table-card"><h3>Active target campaigns</h3>'.self::tableHtml(['Campaign','Metric','Progress','Reward','Status','Ends'],$rr).'</section>';
        }elseif($uri==='/affiliate/tasks'){
            $list=self::rows($pdo,'SELECT t.id,t.title,t.instructions,t.reward_amount,t.currency,(SELECT status FROM '.self::table($p,'affiliate_task_submissions').' s WHERE s.task_id=t.id AND s.affiliate_id=? ORDER BY s.id DESC LIMIT 1) submission_status FROM '.self::table($p,'affiliate_tasks').' t WHERE t.status="active" AND (t.starts_at IS NULL OR t.starts_at<=NOW()) AND (t.ends_at IS NULL OR t.ends_at>=NOW()) ORDER BY t.id DESC',[$id]);
            foreach($list as $r){$body.='<section class="card form-card"><h3>'.h($r['title']).'</h3><p>'.nl2br(h($r['instructions'])).'</p><p><strong>Reward: '.h($r['reward_amount'].' '.$r['currency']).'</strong> · Status: '.h($r['submission_status']??'Not submitted').'</p>';if(!in_array($r['submission_status'],['submitted','approved','paid'],true))$body.='<form method="post">'.self::memberCsrf().'<input type="hidden" name="action" value="submit_task"><input type="hidden" name="task_id" value="'.(int)$r['id'].'"><label>Evidence URL<input type="url" name="evidence_url"></label><label>Evidence note<textarea name="evidence_note"></textarea></label><button class="btn">Submit task</button></form>';$body.='</section>';}
            if(!$list)$body.='<section class="card"><p>No active tasks at the moment.</p></section>';
        }
        self::page('Partner · '.ucwords(str_replace('/affiliate/','',$uri)),$body,self::memberNav($uri));
    }
    private static function memberCsrf(): string { return '<input type="hidden" name="_csrf" value="'.h((string)($_SESSION['affiliate_csrf']??'')).'">'; }
}
