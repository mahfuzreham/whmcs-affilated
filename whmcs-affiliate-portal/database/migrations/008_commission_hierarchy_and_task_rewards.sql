-- Required for multi-level commission line items and task reward ledger credits.
ALTER TABLE `{{prefix}}commissions` DROP INDEX uq_commission_line, ADD UNIQUE KEY uq_commission_line_affiliate (whmcs_invoice_id,whmcs_invoice_item_id,commission_type,affiliate_id);
ALTER TABLE `{{prefix}}wallet_ledger` MODIFY entry_type ENUM('commission_credit','withdrawal_hold','withdrawal_release','withdrawal_paid','commission_reversal','adjustment','task_reward') NOT NULL;
INSERT INTO `{{prefix}}affiliate_levels` (name,slug,sort_order,first_rate,renewal_rate,parent_override_rate,minimum_paid_sales,minimum_revenue,is_default,is_active)
VALUES ('Basic Affiliate','basic',0,NULL,NULL,NULL,0,0,1,1)
ON DUPLICATE KEY UPDATE name=VALUES(name),is_default=1,is_active=1;
UPDATE `{{prefix}}affiliates` SET level_id=(SELECT id FROM `{{prefix}}affiliate_levels` WHERE slug='basic' LIMIT 1) WHERE level_id IS NULL;
