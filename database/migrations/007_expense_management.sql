-- FreelanceOS Migration 007: expense management foundation
-- Back up the database before applying. Apply exactly once.
USE freelanceos;

ALTER TABLE expenses
    ADD COLUMN workspace_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
    ADD COLUMN vendor VARCHAR(180) DEFAULT NULL AFTER title,
    ADD COLUMN currency CHAR(3) NOT NULL DEFAULT 'INR' AFTER amount,
    ADD COLUMN tax_component ENUM('NONE','CGST_SGST','IGST','VAT','OTHER') NOT NULL DEFAULT 'NONE' AFTER category,
    ADD COLUMN tax_rate DECIMAL(7,4) NOT NULL DEFAULT 0.0000 AFTER tax_component,
    ADD COLUMN tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER tax_rate,
    ADD COLUMN payment_method VARCHAR(60) DEFAULT NULL AFTER tax_amount,
    ADD COLUMN reference VARCHAR(120) DEFAULT NULL AFTER payment_method,
    ADD COLUMN status ENUM('paid','unpaid','cancelled') NOT NULL DEFAULT 'paid' AFTER reference,
    ADD COLUMN created_by INT UNSIGNED DEFAULT NULL AFTER status,
    ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    ADD INDEX idx_expenses_workspace_date (workspace_id, spent_on),
    ADD INDEX idx_expenses_workspace_status (workspace_id, status),
    ADD CONSTRAINT fk_expenses_workspace_v2 FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_expenses_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

-- Existing expense records were already assigned to the default workspace by migration 001.
-- Existing amounts and dates are preserved; historical rows remain marked paid because
-- the original table represented amounts already spent.
INSERT INTO schema_migrations (version) VALUES ('007_expense_management');
