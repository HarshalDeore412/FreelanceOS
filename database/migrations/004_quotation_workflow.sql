-- FreelanceOS Migration 004: quotation workflow foundation
-- Apply once after a verified database backup.
USE freelanceos;

CREATE TABLE quotations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    quotation_number VARCHAR(50) NOT NULL,
    status ENUM('draft','sent','accepted','rejected','expired','cancelled') NOT NULL DEFAULT 'draft',
    currency CHAR(3) NOT NULL,
    issue_date DATE NOT NULL,
    valid_until DATE DEFAULT NULL,
    subtotal DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    discount_total DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    tax_total DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    grand_total DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    terms TEXT DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    business_snapshot JSON NOT NULL,
    client_snapshot JSON NOT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_quotation_number (workspace_id, quotation_number),
    INDEX idx_quotations_workspace_status (workspace_id, status, issue_date),
    INDEX idx_quotations_client (workspace_id, client_id),
    CONSTRAINT fk_quotations_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
    CONSTRAINT fk_quotations_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE RESTRICT,
    CONSTRAINT fk_quotations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_quotation_totals CHECK (subtotal >= 0 AND discount_total >= 0 AND tax_total >= 0 AND grand_total >= 0)
) ENGINE=InnoDB;

CREATE TABLE quotation_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quotation_id BIGINT UNSIGNED NOT NULL,
    description VARCHAR(500) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    unit VARCHAR(40) NOT NULL DEFAULT 'unit',
    unit_price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    discount_percent DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
    discount_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    tax_rate DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
    taxable_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX idx_quotation_items_parent (quotation_id, sort_order),
    CONSTRAINT fk_quotation_items_quotation FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE CASCADE,
    CONSTRAINT chk_quotation_item_values CHECK (quantity > 0 AND unit_price >= 0 AND discount_percent BETWEEN 0 AND 100 AND tax_rate BETWEEN 0 AND 100)
) ENGINE=InnoDB;

INSERT INTO schema_migrations (version) VALUES ('004_quotation_workflow');
