-- FreelanceOS Migration 005: invoice and payment workflow foundation
-- Take a verified database backup before applying. Apply exactly once.
-- Extends the original invoices/payments tables; does not replace existing records.
USE freelanceos;

ALTER TABLE invoices
    ADD COLUMN quotation_id BIGINT UNSIGNED DEFAULT NULL AFTER client_id,
    ADD COLUMN currency CHAR(3) NOT NULL DEFAULT 'INR' AFTER invoice_no,
    ADD COLUMN discount_total DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER subtotal,
    ADD COLUMN grand_total DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER tax,
    ADD COLUMN terms TEXT DEFAULT NULL AFTER notes,
    ADD COLUMN business_snapshot JSON DEFAULT NULL AFTER terms,
    ADD COLUMN client_snapshot JSON DEFAULT NULL AFTER business_snapshot,
    ADD COLUMN created_by INT UNSIGNED DEFAULT NULL AFTER client_snapshot,
    ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    ADD UNIQUE KEY uq_invoice_quotation (quotation_id),
    ADD INDEX idx_invoices_workspace_due (workspace_id, due_date),
    ADD CONSTRAINT fk_invoices_quotation FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_invoices_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE invoices
    MODIFY status ENUM('draft','sent','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'draft';

-- Preserve historical invoice totals and assign the workspace's configured default currency.
UPDATE invoices i
LEFT JOIN business_profiles bp ON bp.workspace_id = i.workspace_id
SET i.grand_total = ROUND(i.subtotal + i.tax, 2),
    i.currency = COALESCE(bp.default_currency, 'INR')
WHERE i.grand_total = 0.00;

CREATE TABLE invoice_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT UNSIGNED NOT NULL,
    description VARCHAR(500) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    unit VARCHAR(40) NOT NULL DEFAULT 'unit',
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_percent DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tax_rate DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
    taxable_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX idx_invoice_items_parent (invoice_id, sort_order),
    CONSTRAINT fk_invoice_items_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    CONSTRAINT chk_invoice_item_values CHECK (quantity > 0 AND unit_price >= 0 AND discount_percent BETWEEN 0 AND 100 AND tax_rate BETWEEN 0 AND 100)
) ENGINE=InnoDB;

INSERT INTO schema_migrations (version) VALUES ('005_invoice_payment_workflow');
