-- FreelanceOS Migration 008: tax-document and recipient tax details
-- Back up the database before applying. Apply exactly once after migration 007.
-- Existing issued documents are left NULL for document classification: do not infer
-- their historical legal document type or place of supply from incomplete records.
USE freelanceos;

ALTER TABLE clients
    ADD COLUMN gstin VARCHAR(20) DEFAULT NULL AFTER address,
    ADD COLUMN country_code CHAR(2) DEFAULT NULL AFTER gstin,
    ADD COLUMN state_region VARCHAR(100) DEFAULT NULL AFTER country_code,
    ADD COLUMN state_code VARCHAR(10) DEFAULT NULL AFTER state_region;

ALTER TABLE quotations
    ADD COLUMN document_type ENUM('commercial_invoice','tax_invoice','bill_of_supply','export_invoice') DEFAULT NULL AFTER tax_inclusive,
    ADD COLUMN supply_type ENUM('domestic','export','exempt','nil_rated','non_gst') DEFAULT NULL AFTER document_type,
    ADD COLUMN place_of_supply VARCHAR(160) DEFAULT NULL AFTER supply_type,
    ADD COLUMN place_of_supply_code VARCHAR(10) DEFAULT NULL AFTER place_of_supply,
    ADD COLUMN reverse_charge TINYINT(1) DEFAULT NULL AFTER place_of_supply_code;

ALTER TABLE invoices
    ADD COLUMN document_type ENUM('commercial_invoice','tax_invoice','bill_of_supply','export_invoice') DEFAULT NULL AFTER tax_inclusive,
    ADD COLUMN supply_type ENUM('domestic','export','exempt','nil_rated','non_gst') DEFAULT NULL AFTER document_type,
    ADD COLUMN place_of_supply VARCHAR(160) DEFAULT NULL AFTER supply_type,
    ADD COLUMN place_of_supply_code VARCHAR(10) DEFAULT NULL AFTER place_of_supply,
    ADD COLUMN reverse_charge TINYINT(1) DEFAULT NULL AFTER place_of_supply_code;

ALTER TABLE quotation_items
    ADD COLUMN hsn_sac VARCHAR(20) DEFAULT NULL AFTER description;

ALTER TABLE invoice_items
    ADD COLUMN hsn_sac VARCHAR(20) DEFAULT NULL AFTER description;

INSERT INTO schema_migrations (version) VALUES ('008_tax_document_foundation');
