<?php
declare(strict_types=1);

/**
 * WHMCS invoice-paid synchronizer.
 *
 * Install beside affiliate_referral.php in WHMCS/includes/hooks/.
 * Requires portal migration 005 and the referral hook. This hook creates idempotent direct and upline commissions from paid invoice lines and records target progress; refunds/chargebacks remain manual review.
 */
if (!defined('AFFILIATE_PORTAL_CONFIG')) {
    define('AFFILIATE_PORTAL_CONFIG', '/absolute/private/path/to/whmcs-affiliate-portal/config/config.php');
}
if (!is_file(AFFILIATE_PORTAL_CONFIG)) {
    logActivity('Affiliate invoice sync: portal config missing; sync skipped.');
    return;
}
$config = require AFFILIATE_PORTAL_CONFIG;
if (!is_array($config) || empty($config['db']) || empty($config['db']['prefix'])) {
    logActivity('Affiliate invoice sync: invalid portal config; sync skipped.');
    return;
}
$portalRoot = dirname(dirname(AFFILIATE_PORTAL_CONFIG));
require_once $portalRoot . '/app/Db.php';
require_once $portalRoot . '/app/AffiliateAccounting.php';
$prefix = (string) $config['db']['prefix'];
if (!Db::validPrefix($prefix)) {
    logActivity('Affiliate invoice sync: invalid portal database prefix.');
    return;
}

$syncPaidInvoice = static function (array $vars) use ($config, $prefix, $portalRoot): void {
    $invoiceId = (int) ($vars['invoiceid'] ?? $vars['invoice_id'] ?? 0);
    if ($invoiceId < 1) return;

    try {
        if (!class_exists('\\Illuminate\\Database\\Capsule\\Manager')) {
            throw new RuntimeException('WHMCS Capsule database layer is unavailable.');
        }
        $capsule = '\\Illuminate\\Database\\Capsule\\Manager';
        $invoice = $capsule::table('tblinvoices')->where('id', $invoiceId)->first();
        if (!$invoice || strtolower((string) $invoice->status) !== 'paid') return;

        $pdo = Db::connect($config['db']);
        $eventKey = 'invoice-paid:' . $invoiceId;
        $event = $pdo->prepare('INSERT IGNORE INTO `' . $prefix . 'whmcs_event_log` (event_key,event_type,whmcs_client_id,whmcs_invoice_id,payload_hash,processing_status) VALUES (?,?,?,?,?,"received")');
        $payloadHash = hash('sha256', json_encode(['invoice_id'=>$invoiceId,'client_id'=>(int)$invoice->userid], JSON_THROW_ON_ERROR));
        $event->execute([$eventKey,'InvoicePaid',(int)$invoice->userid,$invoiceId,$payloadHash]);
        if ($event->rowCount() === 0) {
            // Recover failed runs and events abandoned by a PHP timeout/crash.
            // The guarded update prevents two concurrent callbacks from both
            // taking over a recently received event.
            $retry = $pdo->prepare('UPDATE `' . $prefix . 'whmcs_event_log`
                SET processing_status="received",error_message=NULL,received_at=NOW(),processed_at=NULL
                WHERE event_key=? AND (processing_status="failed"
                    OR (processing_status="received" AND received_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)))');
            $retry->execute([$eventKey]);
            if ($retry->rowCount() === 0) return;
        }

        $client = $capsule::table('tblclients')->where('id', (int)$invoice->userid)->first();
        if (!$client) throw new RuntimeException('WHMCS invoice client was not found.');
        $ref = $pdo->prepare('SELECT id,affiliate_id,first_purchase_at,coupon_id FROM `' . $prefix . 'referred_clients` WHERE whmcs_client_id=? LIMIT 1');
        $ref->execute([(int)$invoice->userid]);
        $referred = $ref->fetch(PDO::FETCH_ASSOC);
        if (!$referred) {
            $pdo->prepare('UPDATE `' . $prefix . 'whmcs_event_log` SET processing_status="ignored",processed_at=NOW() WHERE event_key=?')->execute([$eventKey]);
            return;
        }

        $currency = 'USD';
        if (!empty($client->currency)) {
            $currencyRow = $capsule::table('tblcurrencies')->where('id', (int)$client->currency)->first();
            if ($currencyRow && !empty($currencyRow->code)) $currency = strtoupper((string)$currencyRow->code);
        }
        $items = $capsule::table('tblinvoiceitems')->where('invoiceid', $invoiceId)->orderBy('id')->get();
        $accounting = new AffiliateAccounting($pdo, $prefix);
        $firstPurchase = empty($referred['first_purchase_at']);
        $clientCurrency = $currency;
        $created = 0;
        $currencySkipped = 0;
        $targetRevenueBdt = 0.0;

        foreach ($items as $item) {
            $kind = strtolower((string)$item->type);
            $serviceId = (int)$item->relid;
            if ($serviceId < 1 || !in_array($kind, ['hosting','domain'], true)) continue;
            $amount = round((float)$item->amount, 2);
            if ($amount <= 0) continue;

            if ($kind === 'hosting') {
                $service = $capsule::table('tblhosting')->where('id', $serviceId)->where('userid', (int)$invoice->userid)->first();
                if (!$service) continue;
                $productId = (int)$service->packageid;
                $domain = (string)($service->domain ?? '');
                $product = $capsule::table('tblproducts')->where('id', $productId)->first();
                $serviceName = $product ? (string)$product->name : ((string)$item->description ?: 'Hosting service');
                $status = (string)$service->domainstatus;
                $registration = !empty($service->regdate) && $service->regdate !== '0000-00-00' ? $service->regdate : null;
                $due = !empty($service->nextduedate) && $service->nextduedate !== '0000-00-00' ? $service->nextduedate : null;
                $serviceKind = 'service';
                $serviceType = 'hosting';
            } else {
                $service = $capsule::table('tbldomains')->where('id', $serviceId)->where('userid', (int)$invoice->userid)->first();
                if (!$service) continue;
                $productId = 0;
                $domain = (string)$service->domain;
                $serviceName = 'Domain registration';
                $status = (string)$service->status;
                $registration = !empty($service->registrationdate) && $service->registrationdate !== '0000-00-00' ? $service->registrationdate : null;
                $due = !empty($service->nextduedate) && $service->nextduedate !== '0000-00-00' ? $service->nextduedate : null;
                $serviceKind = 'domain';
                $serviceType = 'domain';
            }

            $display = match (strtolower($status)) {
                'active' => 'active',
                'suspended' => 'suspended',
                'terminated' => 'terminated',
                'cancelled' => 'cancelled',
                'expired' => 'expired',
                default => 'pending',
            };
            $serviceExistsQuery = $pdo->prepare('SELECT id FROM `' . $prefix . 'client_services` WHERE service_kind=? AND whmcs_service_id=? LIMIT 1');
            $serviceExistsQuery->execute([$serviceKind,$serviceId]);
            $isNewActiveService = !$serviceExistsQuery->fetchColumn() && $display === 'active';
            $upsert = $pdo->prepare('INSERT INTO `' . $prefix . 'client_services`
                (referred_client_id,affiliate_id,whmcs_service_id,service_kind,service_type,whmcs_product_id,service_name,domain_name,registration_date,next_due_date,whmcs_status,display_status,last_synced_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())
                ON DUPLICATE KEY UPDATE referred_client_id=VALUES(referred_client_id),affiliate_id=VALUES(affiliate_id),service_type=VALUES(service_type),whmcs_product_id=VALUES(whmcs_product_id),service_name=VALUES(service_name),domain_name=VALUES(domain_name),registration_date=COALESCE(VALUES(registration_date),registration_date),last_renewal_date=IF(next_due_date IS NOT NULL AND VALUES(next_due_date)>next_due_date,CURDATE(),last_renewal_date),renewal_count=renewal_count+IF(next_due_date IS NOT NULL AND VALUES(next_due_date)>next_due_date,1,0),next_due_date=COALESCE(VALUES(next_due_date),next_due_date),whmcs_status=VALUES(whmcs_status),display_status=VALUES(display_status),last_synced_at=NOW()');
            $upsert->execute([(int)$referred['id'],(int)$referred['affiliate_id'],$serviceId,$serviceKind,$serviceType,$productId ?: null,$serviceName,$domain ?: null,$registration,$due,$status,$display]);
            $serviceLookup = $pdo->prepare('SELECT id FROM `' . $prefix . 'client_services` WHERE service_kind=? AND whmcs_service_id=?');
            $serviceLookup->execute([$serviceKind,$serviceId]);
            $portalServiceId = (int)$serviceLookup->fetchColumn();
            if ($display === 'active') {
                $activeCampaigns=$pdo->query('SELECT id,target_value FROM `' . $prefix . 'affiliate_target_campaigns` WHERE metric="active_services" AND status="active" AND starts_at<=NOW() AND ends_at>=NOW()')->fetchAll(PDO::FETCH_ASSOC);
                foreach($activeCampaigns as $campaign) {
                    $eventKey='active-service:'.$serviceKind.':'.$serviceId.':campaign:'.(int)$campaign['id'].':affiliate:'.(int)$referred['affiliate_id'];
                    $eventInsert=$pdo->prepare('INSERT IGNORE INTO `'.$prefix.'affiliate_target_events` (campaign_id,affiliate_id,event_key,metric_value) VALUES (?,?,?,1)');
                    $eventInsert->execute([(int)$campaign['id'],(int)$referred['affiliate_id'],$eventKey]);
                    if($eventInsert->rowCount()>0) {
                        $progress=$pdo->prepare('INSERT INTO `'.$prefix.'affiliate_target_progress` (campaign_id,affiliate_id,progress_value,reward_status) VALUES (?,?,1,"not_earned") ON DUPLICATE KEY UPDATE progress_value=progress_value+1');
                        $progress->execute([(int)$campaign['id'],(int)$referred['affiliate_id']]);
                        $qualify=$pdo->prepare('UPDATE `'.$prefix.'affiliate_target_progress` SET reward_status=IF(progress_value>=?,IF(reward_status="paid",reward_status,"earned"),reward_status),achieved_at=IF(progress_value>=?,COALESCE(achieved_at,NOW()),achieved_at) WHERE campaign_id=? AND affiliate_id=?');
                        $qualify->execute([(float)$campaign['target_value'],(float)$campaign['target_value'],(int)$campaign['id'],(int)$referred['affiliate_id']]);
                    }
                }
            }

            $sourceAmount = $amount;
            $lineCurrency = $clientCurrency;
            $fxRate = 1.0;
            $fxProvider = 'WHMCS';
            $fxFetchedAt = date('Y-m-d H:i:s');
            $sourceCurrency = $lineCurrency;
            if ($lineCurrency === 'USD') {
                require_once $portalRoot . '/app/UsdtRateProvider.php';
                $rate = (new UsdtRateProvider($portalRoot . '/storage/cache'))->getBdtRate();
                $fxRate = $rate['rate'];
                $fxProvider = $rate['provider'];
                $fxFetchedAt = date('Y-m-d H:i:s', $rate['updated_at']);
                $amount = round($sourceAmount * $fxRate, 2);
                $lineCurrency = 'BDT';
            } elseif ($lineCurrency !== 'BDT') {
                $currencySkipped++;
                continue;
            }
            $targetRevenueBdt += $amount;
            $couponRate = null;
            if (!empty($referred['coupon_id'])) {
                $couponRateQuery = $pdo->prepare('SELECT commission_rate FROM `' . $prefix . 'affiliate_coupons` WHERE id=? LIMIT 1');
                $couponRateQuery->execute([(int)$referred['coupon_id']]);
                $couponRateValue = $couponRateQuery->fetchColumn();
                if ($couponRateValue !== false && $couponRateValue !== null) $couponRate = (float)$couponRateValue;
            }
            $commissionInput = [
                'affiliate_id'=>(int)$referred['affiliate_id'],
                'referred_client_id'=>(int)$referred['id'],
                'service_id'=>$portalServiceId ?: null,
                'product_id'=>$productId,
                'invoice_id'=>$invoiceId,
                'invoice_item_id'=>(int)$item->id,
                'type'=>$firstPurchase ? 'first_purchase' : 'renewal',
                'base_amount'=>$amount,
                'currency'=>'BDT',
                'source_amount'=>$sourceAmount,
                'source_currency'=>$sourceCurrency,
                'fx_rate'=>$fxRate,
                'fx_provider'=>$fxProvider,
                'fx_fetched_at'=>$fxFetchedAt,
            ];
            if ($couponRate !== null) $commissionInput['rate_override'] = $couponRate;
            $commissionIds = $accounting->createCommissionWithUpline($commissionInput);
            $created += count($commissionIds);
        }

        // Update target progress using invoice-scoped idempotency keys.
        $targetDeltas = [
            'paid_sales' => ($targetRevenueBdt > 0 ? 1.0 : 0.0),
            'new_clients' => ($firstPurchase ? 1.0 : 0.0),
            'revenue' => $targetRevenueBdt,
        ];
        foreach ($targetDeltas as $metric=>$delta) {
            if ($delta<=0) continue;
            $campaigns=$pdo->prepare('SELECT id,target_value FROM `' . $prefix . 'affiliate_target_campaigns` WHERE metric=? AND status="active" AND starts_at<=NOW() AND ends_at>=NOW()');
            $campaigns->execute([$metric]);
            foreach($campaigns->fetchAll(PDO::FETCH_ASSOC) as $campaign) {
                $eventKey='invoice:'.$invoiceId.':'.$metric.':campaign:'.(int)$campaign['id'].':affiliate:'.(int)$referred['affiliate_id'];
                $eventInsert=$pdo->prepare('INSERT IGNORE INTO `'.$prefix.'affiliate_target_events` (campaign_id,affiliate_id,event_key,metric_value) VALUES (?,?,?,?)');
                $eventInsert->execute([(int)$campaign['id'],(int)$referred['affiliate_id'],$eventKey,$delta]);
                if($eventInsert->rowCount()>0) {
                    $progress=$pdo->prepare('INSERT INTO `'.$prefix.'affiliate_target_progress` (campaign_id,affiliate_id,progress_value,reward_status) VALUES (?,?,?,"not_earned") ON DUPLICATE KEY UPDATE progress_value=progress_value+VALUES(progress_value)');
                    $progress->execute([(int)$campaign['id'],(int)$referred['affiliate_id'],$delta]);
                    $qualify=$pdo->prepare('UPDATE `'.$prefix.'affiliate_target_progress` SET reward_status=IF(progress_value>=?,IF(reward_status="paid",reward_status,"earned"),reward_status),achieved_at=IF(progress_value>=?,COALESCE(achieved_at,NOW()),achieved_at) WHERE campaign_id=? AND affiliate_id=?');
                    $qualify->execute([(float)$campaign['target_value'],(float)$campaign['target_value'],(int)$campaign['id'],(int)$referred['affiliate_id']]);
                }
            }
        }

        if ($firstPurchase && $created > 0) {
            $pdo->prepare('UPDATE `' . $prefix . 'referred_clients` SET first_purchase_at=COALESCE(first_purchase_at,NOW()) WHERE id=?')->execute([(int)$referred['id']]);
        }
        $pdo->prepare('UPDATE `' . $prefix . 'whmcs_event_log` SET processing_status="processed",processed_at=NOW() WHERE event_key=?')->execute([$eventKey]);
        logActivity('Affiliate invoice sync completed for invoice #' . $invoiceId . '; commissions created: ' . $created . '; non-BDT lines skipped: ' . $currencySkipped . '.');
    } catch (Throwable $e) {
        try {
            if (isset($pdo) && $pdo instanceof PDO) {
                $pdo->prepare('UPDATE `' . $prefix . 'whmcs_event_log` SET processing_status="failed",error_message=?,processed_at=NOW() WHERE event_key=?')->execute([substr($e->getMessage(),0,500),'invoice-paid:' . $invoiceId]);
            }
        } catch (Throwable $ignored) {}
        logActivity('Affiliate invoice sync failed for invoice #' . $invoiceId . ': ' . $e->getMessage());
    }
};
add_hook('InvoicePaid', 1, static function (array $vars) use ($syncPaidInvoice): void {
    $syncPaidInvoice($vars);
});
