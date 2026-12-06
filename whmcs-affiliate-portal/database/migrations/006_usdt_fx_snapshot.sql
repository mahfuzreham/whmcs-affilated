ALTER TABLE `{{prefix}}commissions`
  ADD COLUMN source_amount DECIMAL(14,2) NULL AFTER base_amount,
  ADD COLUMN source_currency CHAR(3) NULL AFTER source_amount,
  ADD COLUMN fx_rate DECIMAL(18,8) NULL AFTER source_currency,
  ADD COLUMN fx_provider VARCHAR(80) NULL AFTER fx_rate,
  ADD COLUMN fx_fetched_at DATETIME NULL AFTER fx_provider;
