-- FreelanceOS Phase 2 / Migration 003
-- Single-organization business profile and billing configuration foundation.
-- Take a verified database backup before applying. MySQL 8.0+ / InnoDB.
-- This migration does not create additional workspaces or change existing financial records.

USE freelanceos;

CREATE TABLE business_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    legal_name VARCHAR(180) NOT NULL DEFAULT '',
    display_name VARCHAR(180) NOT NULL DEFAULT '',
    email VARCHAR(190) DEFAULT NULL,
    phone VARCHAR(40) DEFAULT NULL,
    website VARCHAR(190) DEFAULT NULL,
    address_line1 VARCHAR(190) DEFAULT NULL,
    address_line2 VARCHAR(190) DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    state_region VARCHAR(100) DEFAULT NULL,
    state_code VARCHAR(10) DEFAULT NULL,
    postal_code VARCHAR(20) DEFAULT NULL,
    country_code CHAR(2) NOT NULL DEFAULT 'IN',
    gstin VARCHAR(20) DEFAULT NULL,
    pan VARCHAR(10) DEFAULT NULL,
    tax_registration_type ENUM('unregistered','regular','composition','other') NOT NULL DEFAULT 'unregistered',
    default_currency CHAR(3) NOT NULL DEFAULT 'INR',
    reporting_currency CHAR(3) NOT NULL DEFAULT 'INR',
    timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata',
    financial_year_start_month TINYINT UNSIGNED NOT NULL DEFAULT 4,
    financial_year_start_day TINYINT UNSIGNED NOT NULL DEFAULT 1,
    invoice_prefix VARCHAR(20) NOT NULL DEFAULT 'INV',
    next_invoice_number INT UNSIGNED NOT NULL DEFAULT 1,
    quotation_prefix VARCHAR(20) NOT NULL DEFAULT 'QUO',
    next_quotation_number INT UNSIGNED NOT NULL DEFAULT 1,
    default_payment_terms_days SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    default_tax_inclusive TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_business_profiles_workspace (workspace_id),
    CONSTRAINT fk_business_profiles_workspace
        FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
    CONSTRAINT chk_business_fy_month CHECK (financial_year_start_month BETWEEN 1 AND 12),
    CONSTRAINT chk_business_fy_day CHECK (financial_year_start_day BETWEEN 1 AND 31),
    CONSTRAINT chk_business_invoice_sequence CHECK (next_invoice_number >= 1),
    CONSTRAINT chk_business_quote_sequence CHECK (next_quotation_number >= 1)
) ENGINE=InnoDB;

CREATE TABLE business_tax_rates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    component_code VARCHAR(20) NOT NULL,
    label VARCHAR(80) NOT NULL,
    rate DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_business_tax_component (workspace_id, component_code),
    INDEX idx_business_tax_active (workspace_id, is_active),
    CONSTRAINT fk_business_tax_workspace
        FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
    CONSTRAINT chk_business_tax_rate CHECK (rate >= 0 AND rate <= 100)
) ENGINE=InnoDB;

-- Create one blank business profile for each existing workspace.
INSERT INTO business_profiles (workspace_id, display_name, legal_name)
SELECT id, name, name FROM workspaces;

INSERT INTO schema_migrations (version)
VALUES ('003_business_billing_foundation');
