<?php
declare(strict_types=1);

/** Small, CSRF-protected admin workflows for affiliate and payout operations. */
final class AdminWorkflow
{
    public static function run(array $cfg, array $admin): void
    {
        $pdo = Db::connect($cfg['db']);
        $p = $cfg['db']['prefix'];
        if (!preg_match('/^[a-z][a-z0-9]{0,14}_$/', $p)) throw new RuntimeException('Invalid database prefix.');
        if (session_status() !== PHP_SESSION_ACTIVE) app_start_session('aff_admin');
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $notice = ''; $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_POST['_csrf'], $_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)$_POST['_csrf'])) {
                $error = 'Session expired. Reload the page and try again.';
            } else {
                try {
                    $action = (string)($_POST['action'] ?? '');
                    if ($action === 'affiliate_status') {
                        if (!in_array($admin['role'], ['super_admin','admin'], true)) throw new RuntimeException('You do not have permission to manage affiliates.');
                        $id = filter_input(INPUT_POST, 'affiliate_id', FILTER_VALIDATE_INT);
                        $status = (string)($_POST['status'] ?? '');
                        if (!$id || !in_array($status, ['active','suspended','banned'], true)) throw new InvalidArgumentException('Invalid affiliate or status.');
                        $st = $pdo->prepare("UPDATE `{$p}affiliates` SET status=? WHERE id=? AND status<>?");
                        $st->execute([$status,$id,$status]);
                        if (!$st->rowCount()) throw new RuntimeException('Affiliate was not changed; check its current status.');
                        self::audit($pdo,$p,(int)$admin['id'],'affiliate.status_changed','affiliate',(string)$id,['status'=>$status]);
                        $notice = 'Affiliate status updated.';
                    } elseif ($action === 'save_rule') {
                        if (!in_array($admin['role'], ['super_admin','admin'], true)) throw new RuntimeException('You do not have permission to manage commission rules.');
                        $product = (int)($_POST['product_id'] ?? 0);
                        $first = self::rate($_POST['first_rate'] ?? '');
                        $renewal = self::rate($_POST['renewal_rate'] ?? '');
                        $hold = filter_var($_POST['hold_days'] ?? 14, FILTER_VALIDATE_INT);
                        $type = (string)($_POST['service_type'] ?? 'other');
                        if ($product < 1 || $hold === false || $hold < 0 || $hold > 365 || !in_array($type,['hosting','domain','vps','dedicated','ssl','other'],true)) throw new InvalidArgumentException('Enter a valid product ID, service type and hold period (0–365 days).');
                        $st = $pdo->prepare("INSERT INTO `{$p}product_commission_rules` (whmcs_product_id,service_type,first_rate,renewal_rate,hold_days,is_active) VALUES (?,?,?,?,?,1) ON DUPLICATE KEY UPDATE service_type=VALUES(service_type),first_rate=VALUES(first_rate),renewal_rate=VALUES(renewal_rate),hold_days=VALUES(hold_days),is_active=1");
                        $st->execute([$product,$type,$first,$renewal,$hold]);
                        self::audit($pdo,$p,(int)$admin['id'],'commission_rule.saved','product',(string)$product,['first_rate'=>$first,'renewal_rate'=>$renewal,'hold_days'=>$hold]);
                        $notice = 'Commission rule saved.';
                    } elseif ($action === 'toggle_rule') {
                        if (!in_array($admin['role'], ['super_admin','admin'], true)) throw new RuntimeException('You do not have permission to manage commission rules.');
                        $id = filter_var($_POST['rule_id'] ?? null,FILTER_VALIDATE_INT);
                        if (!$id) throw new InvalidArgumentException('Invalid rule.');
                        $pdo->prepare("UPDATE `{$p}product_commission_rules` SET is_active=1-is_active WHERE id=?")->execute([$id]);
                        self::audit($pdo,$p,(int)$admin['id'],'commission_rule.toggled','rule',(string)$id,[]);
                        $notice = 'Commission rule status changed.';
                    } elseif ($action === 'withdrawal_review') {
                        if (!in_array($admin['role'], ['super_admin','admin','finance'], true)) throw new RuntimeException('Finance permission is required.');
                        $id = filter_var($_POST['withdrawal_id'] ?? null,FILTER_VALIDATE_INT);
                        $decision = (string)($_POST['decision'] ?? '');
                        if (!$id) throw new InvalidArgumentException('Invalid withdrawal.');
                        (new AffiliateAccounting($pdo,$p))->adminReview($id,(int)$admin['id'],$decision,trim((string)($_POST['note'] ?? '')) ?: null);
                        self::audit($pdo,$p,(int)$admin['id'],'withdrawal.reviewed','withdrawal',(string)$id,['decision'=>$decision]);
                        $notice = 'Withdrawal review saved.';
                    } elseif ($action === 'withdrawal_paid') {
                        if (!in_array($admin['role'], ['super_admin','admin','finance'], true)) throw new RuntimeException('Finance permission is required.');
                        $id = filter_var($_POST['withdrawal_id'] ?? null,FILTER_VALIDATE_INT);
                        $tx = trim((string)($_POST['transaction_id'] ?? ''));
                        if (!$id || $tx === '' || strlen($tx)>80) throw new InvalidArgumentException('A valid transaction ID is required.');
                        $proofPath = self::storePaymentProof();
                        (new AffiliateAccounting($pdo,$p))->markPaid($id,(int)$admin['id'],$tx,$proofPath);
                        self::audit($pdo,$p,(int)$admin['id'],'withdrawal.marked_paid','withdrawal',(string)$id,['transaction_id'=>$tx,'proof_attached'=>$proofPath!==null]);
                        $notice = 'Withdrawal marked paid. Keep the transaction record for reconciliation.';
                    } else throw new InvalidArgumentException('Unknown action.');
                } catch (Throwable $e) { $error = $e->getMessage(); }
            }
        }
        $e = static fn($v): string => h((string)$v);
        $csrf = '<input type="hidden" name="_csrf" value="'.$e($_SESSION['csrf']).'">';
        $body = '';
        if ($notice !== '') $body .= '<div class="alert">'.$e($notice).'</div>';
        if ($error !== '') $body .= '<div class="alert err">'.$e($error).'</div>';
        $body .= '<section class="card table-card"><div class="card-heading"><div><span class="eyebrow">PARTNER ACCESS</span><h3>Affiliate approvals and status</h3></div></div><div class="table-scroll"><table><thead><tr><th>Affiliate</th><th>Reference</th><th>Status</th><th>Action</th></tr></thead><tbody>';
        $rows=$pdo->query("SELECT id,full_name,email,public_ref,status FROM `{$p}affiliates` ORDER BY id DESC LIMIT 100")->fetchAll();
        foreach($rows as $r) {
            $body.='<tr><td><strong>'.$e($r['full_name']).'</strong><small class="subline">'.$e($r['email']).'</small></td><td><code>'.$e($r['public_ref']).'</code></td><td>'.$e($r['status']).'</td><td><form method="post" class="inline-form">'.$csrf.'<input type="hidden" name="action" value="affiliate_status"><input type="hidden" name="affiliate_id" value="'.(int)$r['id'].'"><select name="status"><option value="active">Approve / Activate</option><option value="suspended">Suspend</option><option value="banned">Ban</option></select><button class="btn btn-small">Save</button></form></td></tr>';
        }
        if (!$rows) $body.='<tr><td colspan="4" class="empty">No affiliates yet.</td></tr>';
        $body.='</tbody></table></div></section>';
        $body.='<section class="card form-card"><span class="eyebrow">COMMISSION CONFIGURATION</span><h3>Product commission rule</h3><p class="muted">Rates apply to future commission entries. Existing commissions retain their saved rate and hold period.</p><form method="post">'.$csrf.'<input type="hidden" name="action" value="save_rule"><div class="form-grid"><label>WHMCS Product ID<input type="number" min="1" name="product_id" required></label><label>Service type<select name="service_type"><option>hosting</option><option>domain</option><option>vps</option><option>dedicated</option><option>ssl</option><option value="other">Other</option></select></label><label>First purchase rate (%)<input type="number" min="0" max="100" step="0.01" name="first_rate" value="50" required></label><label>Renewal rate (%)<input type="number" min="0" max="100" step="0.01" name="renewal_rate" value="10" required></label><label>Hold days<input type="number" min="0" max="365" name="hold_days" value="14" required></label></div><button class="btn">Save commission rule</button></form><div class="table-scroll"><table><thead><tr><th>Product ID</th><th>Type</th><th>First</th><th>Renewal</th><th>Hold</th><th>Status</th><th></th></tr></thead><tbody>';
        $rules=$pdo->query("SELECT * FROM `{$p}product_commission_rules` ORDER BY whmcs_product_id LIMIT 200")->fetchAll();
        foreach($rules as $r) $body.='<tr><td>'.(int)$r['whmcs_product_id'].'</td><td>'.$e($r['service_type']).'</td><td>'.$e($r['first_rate']).'%</td><td>'.$e($r['renewal_rate']).'%</td><td>'.(int)$r['hold_days'].' days</td><td>'.$e((int)$r['is_active']?'Active':'Disabled').'</td><td><form method="post">'.$csrf.'<input type="hidden" name="action" value="toggle_rule"><input type="hidden" name="rule_id" value="'.(int)$r['id'].'"><button class="btn btn-small btn-secondary">Toggle</button></form></td></tr>';
        if (!$rules) $body.='<tr><td colspan="7" class="empty">No product-specific rules configured.</td></tr>';
        $body.='</tbody></table></div></section>';
        $body.='<section class="card table-card"><span class="eyebrow">MANUAL PAYOUT CONTROL</span><h3>Withdrawal review</h3><p class="muted">Approve or reject pending requests. Mark paid only after sending the payment and obtaining its transaction ID.</p><div class="table-scroll"><table><thead><tr><th>Affiliate</th><th>Method / Account</th><th>Amount</th><th>Status</th><th>Review</th></tr></thead><tbody>';
        $wds=$pdo->query("SELECT w.*,a.full_name FROM `{$p}withdrawals` w JOIN `{$p}affiliates` a ON a.id=w.affiliate_id ORDER BY w.id DESC LIMIT 100")->fetchAll();
        foreach($wds as $w) {
            $body.='<tr><td>'.$e($w['full_name']).'</td><td>'.$e(strtoupper($w['method'])).' <code>'.$e($w['account_number']).'</code></td><td><strong>'.$e(number_format((float)$w['amount'],2).' '.$w['currency']).'</strong></td><td>'.$e($w['status']).'</td><td>';
            if($w['status']==='pending') $body.='<form method="post" class="inline-form">'.$csrf.'<input type="hidden" name="action" value="withdrawal_review"><input type="hidden" name="withdrawal_id" value="'.(int)$w['id'].'"><input name="note" placeholder="Optional note"><button class="btn btn-small" name="decision" value="approved">Approve</button><button class="btn btn-small btn-secondary" name="decision" value="rejected">Reject</button></form>';
            elseif(in_array($w['status'],['approved','processing'],true)) $body.='<form method="post" enctype="multipart/form-data" class="inline-form">'.$csrf.'<input type="hidden" name="action" value="withdrawal_paid"><input type="hidden" name="withdrawal_id" value="'.(int)$w['id'].'"><input name="transaction_id" maxlength="80" placeholder="Payment transaction ID" required><input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.pdf"><button class="btn btn-small">Mark paid</button></form>';
            else $body.=$e($w['transaction_id'] ?? '—');
            if(!empty($w['proof_path'])) $body.=' <a class="text-link" href="/admin/proof?id='.(int)$w['id'].'">View proof</a>';
            $body.='</td></tr>';
        }
        if (!$wds) $body.='<tr><td colspan="5" class="empty">No withdrawal requests yet.</td></tr>';
        $body.='</tbody></table></div></section>';
        $nav='<header class="top"><a class="brand" href="/admin"><span class="brand-mark">R</span><span>Affiliate<span class="brand-light">Portal</span></span></a><nav><a href="/admin">Overview</a><a href="/admin/affiliates">Affiliates</a><a href="/admin/manage" aria-current="page">Manage workflows</a><a href="/admin/commissions">Commissions</a><a href="/admin/withdrawals">Withdrawals</a><a href="/admin/whmcs">WHMCS settings</a><a href="/admin/updates">Updates</a></nav><form method="post" action="/admin/logout"><input type="hidden" name="_csrf" value="'.$e($_SESSION['csrf']).'"><button class="logout">Sign out</button></form></header>';
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Manage workflows</title><link rel="stylesheet" href="/assets/admin.css"></head><body>'.$nav.'<main class="wrap"><div class="page-heading"><div><span class="eyebrow">WHMCS AFFILIATE PORTAL</span><h1>Manage workflows</h1></div></div>'.$body.'</main></body></html>';
    }



    public static function servePaymentProof(array $cfg, int $adminId, int $withdrawalId): void
    {
        if($withdrawalId<1) { http_response_code(404); exit; }
        $pdo=Db::connect($cfg['db']); $p=$cfg['db']['prefix'];
        $st=$pdo->prepare('SELECT proof_path FROM `'.$p.'withdrawals` WHERE id=? LIMIT 1');
        $st->execute([$withdrawalId]); $relative=$st->fetchColumn();
        if(!is_string($relative) || !preg_match('#^storage/withdrawal-proofs/[a-f0-9]{40}\\.(jpg|png|pdf)$#',$relative)) { http_response_code(404); exit; }
        $path=app_path($relative);
        if(!is_file($path) || !is_readable($path)) { http_response_code(404); exit; }
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
        if(!in_array($mime,['image/jpeg','image/png','application/pdf'],true)) { http_response_code(404); exit; }
        header('Content-Type: '.$mime); header('Content-Length: '.(string)filesize($path));
        header('Content-Disposition: inline; filename="withdrawal-proof-'.$withdrawalId.'.'.pathinfo($path,PATHINFO_EXTENSION).'"');
        header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
        readfile($path); exit;
    }

    private static function storePaymentProof(): ?string
    {
        $file=$_FILES['payment_proof']??null;
        if(!is_array($file) || (int)($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return null;
        if((int)$file['error']!==UPLOAD_ERR_OK) throw new RuntimeException('Payment proof upload failed.');
        if((int)$file['size']<1 || (int)$file['size']>5*1024*1024) throw new RuntimeException('Payment proof must be smaller than 5 MB.');
        $tmp=(string)($file['tmp_name']??'');
        if(!is_uploaded_file($tmp)) throw new RuntimeException('Invalid payment proof upload.');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $extensions=['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf'];
        if(!isset($extensions[$mime])) throw new RuntimeException('Payment proof must be a JPG, PNG or PDF file.');
        $dir=app_path('storage/withdrawal-proofs');
        if(!app_ensure_dir($dir,0700) || !is_writable($dir)) throw new RuntimeException('Private proof storage is not writable.');
        @chmod($dir,0700);
        $name=bin2hex(random_bytes(20)).'.'.$extensions[$mime];
        $target=$dir.'/'.$name;
        if(!move_uploaded_file($tmp,$target)) throw new RuntimeException('Could not store payment proof.');
        @chmod($target,0600);
        return 'storage/withdrawal-proofs/'.$name;
    }

    private static function rate(mixed $value): string
    {
        if (!is_numeric($value) || (float)$value < 0 || (float)$value > 100) throw new InvalidArgumentException('Commission rates must be between 0 and 100.');
        return number_format((float)$value,2,'.','');
    }

    private static function audit(PDO $pdo,string $p,int $admin,string $action,string $type,string $id,array $details): void
    {
        $st=$pdo->prepare("INSERT INTO `{$p}audit_logs` (actor_type,actor_id,action,entity_type,entity_id,details,ip_address) VALUES ('admin',?,?,?,?,?,?)");
        $st->execute([$admin,$action,$type,$id,json_encode($details,JSON_THROW_ON_ERROR),(string)($_SERVER['REMOTE_ADDR']??'')]);
    }
}
