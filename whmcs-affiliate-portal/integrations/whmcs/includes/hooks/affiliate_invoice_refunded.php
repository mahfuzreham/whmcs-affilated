<?php
declare(strict_types=1);

/**
 * Automatically reverses commissions only when WHMCS marks an invoice fully
 * Refunded. Partial refunds/transaction reversals require manual reconciliation.
 */
if (!defined('AFFILIATE_PORTAL_CONFIG')) {
    define('AFFILIATE_PORTAL_CONFIG', '/absolute/private/path/to/whmcs-affiliate-portal/config/config.php');
}
if (!is_file(AFFILIATE_PORTAL_CONFIG)) {
    logActivity('Affiliate refund sync: portal config missing; reversal skipped.');
    return;
}
$config = require AFFILIATE_PORTAL_CONFIG;
if (!is_array($config) || empty($config['db']) || empty($config['db']['prefix'])) {
    logActivity('Affiliate refund sync: invalid portal config; reversal skipped.');
    return;
}
$portalRoot = dirname(dirname(AFFILIATE_PORTAL_CONFIG));
require_once $portalRoot . '/app/Db.php';
require_once $portalRoot . '/app/AffiliateAccounting.php';
$prefix = (string)$config['db']['prefix'];
if (!Db::validPrefix($prefix)) {
    logActivity('Affiliate refund sync: invalid database prefix.');
    return;
}

add_hook('InvoiceRefunded', 1, static function (array $vars) use ($config, $prefix): void {
    $invoiceId = (int)($vars['invoiceid'] ?? 0);
    if ($invoiceId < 1) return;
    try {
        $pdo = Db::connect($config['db']);
        $eventKey = 'invoice-refunded:' . $invoiceId;
        $payloadHash = hash('sha256', (string)$invoiceId . ':fully-refunded');
        $event = $pdo->prepare('INSERT IGNORE INTO `' . $prefix . 'whmcs_event_log`
            (event_key,event_type,whmcs_invoice_id,payload_hash,processing_status)
            VALUES (?,?,?,?,"received")');
        $event->execute([$eventKey,'InvoiceRefunded',$invoiceId,$payloadHash]);
        if ($event->rowCount() === 0) {
            $retry = $pdo->prepare('UPDATE `' . $prefix . 'whmcs_event_log`
                SET processing_status="received",error_message=NULL,received_at=NOW(),processed_at=NULL
                WHERE event_key=? AND (processing_status="failed"
                    OR (processing_status="received" AND received_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)))');
            $retry->execute([$eventKey]);
            if ($retry->rowCount() === 0) return;
        }
        $result = (new AffiliateAccounting($pdo,$prefix))->reverseFullyRefundedInvoice($invoiceId);
        $pdo->prepare('UPDATE `' . $prefix . 'whmcs_event_log`
            SET processing_status="processed",processed_at=NOW(),error_message=NULL WHERE event_key=?')->execute([$eventKey]);
        logActivity('Affiliate refund sync completed for fully refunded invoice #' . $invoiceId
            . '; reversed=' . $result['reversed'] . ', cancelled=' . $result['cancelled']
            . ', unchanged=' . $result['unchanged'] . '.');
    } catch (Throwable $e) {
        try {
            if (isset($pdo) && $pdo instanceof PDO) {
                $pdo->prepare('UPDATE `' . $prefix . 'whmcs_event_log`
                    SET processing_status="failed",error_message=?,processed_at=NOW() WHERE event_key=?')
                    ->execute([substr($e->getMessage(),0,500),'invoice-refunded:' . $invoiceId]);
            }
        } catch (Throwable $ignored) {}
        logActivity('Affiliate refund sync requires review for invoice #' . $invoiceId . ': ' . $e->getMessage());
    }
});
