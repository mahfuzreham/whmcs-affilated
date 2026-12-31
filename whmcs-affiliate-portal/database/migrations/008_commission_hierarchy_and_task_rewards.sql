-- Required for multi-level commission line items and task reward ledger credits.
ALTER TABLE `{{prefix}}commissions` DROP INDEX uq_commission_line, ADD UNIQUE KEY uq_commission_line_affiliate (whmcs_invoice_id,whmcs_invoice_item_id,commission_type,affiliate_id);
ALTER TABLE `{{prefix}}wallet_ledger` MODIFY entry_type ENUM('commission_credit','withdrawal_hold','withdrawal_release','withdrawal_paid','commission_reversal','adjustment','task_reward','target_reward') NOT NULL;
INSERT INTO `{{prefix}}affiliate_levels` (name,slug,sort_order,first_rate,renewal_rate,parent_override_rate,minimum_paid_sales,minimum_revenue,is_default,is_active)
VALUES ('Basic Affiliate','basic',0,NULL,NULL,NULL,0,0,1,1)
ON DUPLICATE KEY UPDATE name=VALUES(name),is_default=1,is_active=1;
UPDATE `{{prefix}}affiliates` SET level_id=(SELECT id FROM `{{prefix}}affiliate_levels` WHERE slug='basic' LIMIT 1) WHERE level_id IS NULL;

CREATE TABLE IF NOT EXISTS `{{prefix}}affiliate_target_events` (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 campaign_id BIGINT UNSIGNED NOT NULL,
 affiliate_id INT UNSIGNED NOT NULL,
 event_key VARCHAR(180) NOT NULL,
 metric_value DECIMAL(14,2) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_target_event(event_key),
 KEY idx_target_event_campaign(campaign_id,affiliate_id),
 CONSTRAINT fk_{{prefix}}target_event_campaign FOREIGN KEY(campaign_id) REFERENCES `{{prefix}}affiliate_target_campaigns`(id) ON DELETE CASCADE,
 CONSTRAINT fk_{{prefix}}target_event_aff FOREIGN KEY(affiliate_id) REFERENCES `{{prefix}}affiliates`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
