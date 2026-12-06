<?php
declare(strict_types=1);

/**
 * Transactional accounting primitives. All amounts use DECIMAL storage and all mutations
 * are serialized with row locks. Payout execution is deliberately manual.
 */
final class AffiliateAccounting
{
    public function __construct(private PDO $pdo, private string $prefix) {}

    private function table(string $name): string { return '`' . $this->prefix . $name . '`'; }

    public function setting(string $key, string $default): string
    {
        $st=$this->pdo->prepare('SELECT setting_value FROM '.$this->table('settings').' WHERE setting_key=?');
        $st->execute([$key]); $v=$st->fetchColumn();
        return $v===false || $v===null ? $default : (string)$v;
    }

    /** Idempotent commission per invoice line and type; hold duration is snapshotted per row. */
    public function createCommission(array $x): int
    {
        foreach(['affiliate_id','referred_client_id','invoice_id','invoice_item_id','type','base_amount','currency'] as $k)
            if(!array_key_exists($k,$x)) throw new InvalidArgumentException("Missing {$k}");
        if(!in_array($x['type'],['first_purchase','renewal'],true)) throw new InvalidArgumentException('Invalid commission type');
        $productId=(int)($x['product_id']??0);
        $rule=$this->pdo->prepare('SELECT first_rate,renewal_rate,hold_days,is_active FROM '.$this->table('product_commission_rules').' WHERE whmcs_product_id=? LIMIT 1');
        $rule->execute([$productId ?: null]); $r=$rule->fetch();
        if($r && !(int)$r['is_active']) return 0;
        $rate=$r ? ($x['type']==='first_purchase'?$r['first_rate']:$r['renewal_rate']) : null;
        if($rate===null) $rate=$this->setting($x['type']==='first_purchase'?'commission_first_rate':'commission_renewal_rate',$x['type']==='first_purchase'?'50':'10');
        $hold=$r && $r['hold_days']!==null ? (int)$r['hold_days'] : (int)$this->setting('commission_hold_days','14');
        $base=round((float)$x['base_amount'],2);
        if($base<=0 || (float)$rate<=0) return 0;
        $amount=round($base*(float)$rate/100,2);
        $st=$this->pdo->prepare('INSERT IGNORE INTO '.$this->table('commissions').'
          (affiliate_id,referred_client_id,client_service_id,whmcs_invoice_id,whmcs_invoice_item_id,commission_type,base_amount,rate_percent,amount,currency,hold_days_snapshot,eligible_at,status)
          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $st->execute([(int)$x['affiliate_id'],(int)$x['referred_client_id'],$x['service_id']??null,(int)$x['invoice_id'],(int)$x['invoice_item_id'],$x['type'],$base,(float)$rate,$amount,strtoupper((string)$x['currency']),$hold,date('Y-m-d H:i:s',time()+$hold*86400),'on_hold']);
        return (int)$this->pdo->lastInsertId();
    }

    /** Only release after hold expiry AND an external WHMCS refund check was recorded. */
    public function releaseEligible(): int
    {
        $rows=$this->pdo->query('SELECT * FROM '.$this->table('commissions').' WHERE status="on_hold" AND eligible_at<=NOW() AND refund_checked_at IS NOT NULL ORDER BY id LIMIT 250')->fetchAll();
        $count=0;
        foreach($rows as $c) {
            $this->pdo->beginTransaction();
            try {
                $lock=$this->pdo->prepare('SELECT status FROM '.$this->table('commissions').' WHERE id=? FOR UPDATE');
                $lock->execute([$c['id']]);
                if($lock->fetchColumn()!=='on_hold') { $this->pdo->commit(); continue; }
                $this->pdo->prepare('UPDATE '.$this->table('commissions').' SET status="eligible",updated_at=NOW() WHERE id=?')->execute([$c['id']]);
                $this->ledger((int)$c['affiliate_id'],'commission_credit','commission',(int)$c['id'],(float)$c['amount'],$c['currency'],'commission:'.$c['id'],'Commission released');
                $this->pdo->commit(); $count++;
            } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack(); throw $e; }
        }
        return $count;
    }

    /**
     * Reverse commissions for a fully refunded WHMCS invoice.
     * Already requested/paid commissions require manual finance review and are
     * deliberately not mutated by this automatic path.
     */
    public function reverseFullyRefundedInvoice(int $invoiceId): array
    {
        if ($invoiceId < 1) throw new InvalidArgumentException('Invalid invoice ID');
        $this->pdo->beginTransaction();
        try {
            $st=$this->pdo->prepare('SELECT * FROM '.$this->table('commissions').' WHERE whmcs_invoice_id=? ORDER BY id FOR UPDATE');
            $st->execute([$invoiceId]); $rows=$st->fetchAll();
            foreach ($rows as $row) {
                if (in_array($row['status'], ['requested','paid'], true)) {
                    throw new DomainException('Invoice has a commission already requested or paid; manual finance review is required.');
                }
            }
            $reversed=0; $cancelled=0;
            foreach ($rows as $row) {
                if ($row['status']==='on_hold') {
                    $this->pdo->prepare('UPDATE '.$this->table('commissions').' SET status="cancelled",reversed_reason="WHMCS invoice fully refunded",updated_at=NOW() WHERE id=?')->execute([$row['id']]);
                    $cancelled++;
                } elseif ($row['status']==='eligible') {
                    $this->pdo->prepare('UPDATE '.$this->table('commissions').' SET status="reversed",reversed_reason="WHMCS invoice fully refunded",updated_at=NOW() WHERE id=?')->execute([$row['id']]);
                    $this->ledger((int)$row['affiliate_id'],'commission_reversal','commission',(int)$row['id'],-(float)$row['amount'],$row['currency'],'commission:'.$row['id'].':refund','Commission reversed after full invoice refund');
                    $reversed++;
                }
            }
            $this->pdo->commit();
            return ['reversed'=>$reversed,'cancelled'=>$cancelled,'unchanged'=>count($rows)-$reversed-$cancelled];
        } catch(Throwable $e) {
            if($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function balance(int $affiliateId, string $currency='BDT'): float
    {
        $st=$this->pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM '.$this->table('wallet_ledger').' WHERE affiliate_id=? AND currency=?');
        $st->execute([$affiliateId,$currency]); return round((float)$st->fetchColumn(),2);
    }

    public function requestWithdrawal(int $affiliateId,string $method,string $account,float $amount): int
    {
        if(!in_array($method,['bkash','nagad'],true)) throw new InvalidArgumentException('Unsupported payout method');
        $account=preg_replace('/\s+/','',trim($account));
        if(!preg_match('/^01[3-9][0-9]{8}$/',$account)) throw new InvalidArgumentException('Enter a valid Bangladesh mobile wallet number');
        $min=(float)$this->setting('withdrawal_minimum','500'); $max=(float)$this->setting('withdrawal_maximum','0');
        if($amount<$min || ($max>0 && $amount>$max)) throw new DomainException('Withdrawal amount is outside configured limits');
        $this->pdo->beginTransaction();
        try {
            // Serialize requests per affiliate so concurrent submissions cannot overspend the wallet.
            $accountLock=$this->pdo->prepare('SELECT id FROM '.$this->table('affiliates').' WHERE id=? FOR UPDATE');
            $accountLock->execute([$affiliateId]);
            if(!$accountLock->fetchColumn()) throw new DomainException('Affiliate account not found');
            if($amount>$this->balance($affiliateId)) throw new DomainException('Insufficient available balance');
            $st=$this->pdo->prepare('INSERT INTO '.$this->table('withdrawals').' (affiliate_id,method,account_number,amount,currency,status) VALUES (?,?,?,?, "BDT","pending")');
            $st->execute([$affiliateId,$method,$account,$amount]); $id=(int)$this->pdo->lastInsertId();
            $this->allocateEligibleCommissions($affiliateId,$id,$amount);
            $this->ledger($affiliateId,'withdrawal_hold','withdrawal',$id,-$amount,'BDT','withdrawal:'.$id.':hold','Withdrawal requested');
            $this->pdo->commit(); return $id;
        } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack(); throw $e; }
    }

    private function allocateEligibleCommissions(int $affiliateId,int $withdrawalId,float $amount): void
    {
        $st=$this->pdo->prepare('SELECT c.id,c.amount FROM '.$this->table('commissions').' c WHERE c.affiliate_id=? AND c.status="eligible" AND NOT EXISTS (SELECT 1 FROM '.$this->table('withdrawal_commissions').' w WHERE w.commission_id=c.id) ORDER BY c.id FOR UPDATE');
        $st->execute([$affiliateId]); $left=$amount;
        foreach($st->fetchAll() as $c) {
            if($left<=0.0001) break;
            $take=min($left,(float)$c['amount']);
            if(abs($take-(float)$c['amount'])>0.0001) throw new DomainException('Withdrawal must use whole commission credits; request a supported amount');
            $this->pdo->prepare('INSERT INTO '.$this->table('withdrawal_commissions').' (withdrawal_id,commission_id,amount) VALUES (?,?,?)')->execute([$withdrawalId,$c['id'],$take]);
            $this->pdo->prepare('UPDATE '.$this->table('commissions').' SET status="requested" WHERE id=?')->execute([$c['id']]);
            $left-=$take;
        }
        if($left>0.0001) throw new DomainException('Available balance does not match eligible commission credits');
    }

    public function adminReview(int $withdrawalId,int $adminId,string $decision,?string $note=null): void
    {
        if(!in_array($decision,['approved','rejected'],true)) throw new InvalidArgumentException('Invalid decision');
        $this->pdo->beginTransaction();
        try {
            $st=$this->pdo->prepare('SELECT * FROM '.$this->table('withdrawals').' WHERE id=? FOR UPDATE'); $st->execute([$withdrawalId]); $w=$st->fetch();
            if(!$w || $w['status']!=='pending') throw new DomainException('Withdrawal is no longer pending');
            $this->pdo->prepare('UPDATE '.$this->table('withdrawals').' SET status=?,admin_note=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?')->execute([$decision,$note,$adminId,$withdrawalId]);
            if($decision==='rejected') {
                $this->pdo->prepare('UPDATE '.$this->table('commissions').' c JOIN '.$this->table('withdrawal_commissions').' wc ON wc.commission_id=c.id SET c.status="eligible" WHERE wc.withdrawal_id=?')->execute([$withdrawalId]);
                $this->ledger((int)$w['affiliate_id'],'withdrawal_release','withdrawal',$withdrawalId,(float)$w['amount'],$w['currency'],'withdrawal:'.$withdrawalId.':release','Rejected withdrawal released');
            }
            $this->pdo->commit();
        } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack(); throw $e; }
    }

    /** Mark paid only after manual payment and transaction evidence are provided by admin. */
    public function markPaid(int $withdrawalId,int $adminId,string $transactionId,?string $proofPath): void
    {
        if(trim($transactionId)==='') throw new InvalidArgumentException('Transaction ID is required');
        $this->pdo->beginTransaction();
        try {
            $st=$this->pdo->prepare('SELECT * FROM '.$this->table('withdrawals').' WHERE id=? FOR UPDATE');
            $st->execute([$withdrawalId]); $w=$st->fetch();
            if(!$w || !in_array($w['status'],['approved','processing'],true)) throw new DomainException('Withdrawal must be approved/processing before marking paid');
            $this->pdo->prepare('UPDATE '.$this->table('withdrawals').' SET status="paid",transaction_id=?,proof_path=?,reviewed_by=?,paid_at=NOW(),updated_at=NOW() WHERE id=?')->execute([trim($transactionId),$proofPath,$adminId,$withdrawalId]);
            $this->pdo->prepare('UPDATE '.$this->table('commissions').' c JOIN '.$this->table('withdrawal_commissions').' wc ON wc.commission_id=c.id SET c.status="paid" WHERE wc.withdrawal_id=?')->execute([$withdrawalId]);
            $this->ledger((int)$w['affiliate_id'],'withdrawal_paid','withdrawal',$withdrawalId,0,$w['currency'],'withdrawal:'.$withdrawalId.':paid','Manual payout completed');
            $this->pdo->commit();
        } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack(); throw $e; }
    }

    private function ledger(int $affiliate,string $type,string $refType,int $ref,float $amount,string $currency,string $key,string $desc): void
    {
        $st=$this->pdo->prepare('INSERT IGNORE INTO '.$this->table('wallet_ledger').' (affiliate_id,entry_type,reference_type,reference_id,amount,currency,idempotency_key,description) VALUES (?,?,?,?,?,?,?,?)');
        $st->execute([$affiliate,$type,$refType,$ref,number_format($amount,2,'.',''),$currency,$key,$desc]);
    }
}
