-- FreelanceOS Migration 006: explicit tax treatment for quotations and invoices
-- Back up the database before applying. Apply exactly once.
USE freelanceos;

ALTER TABLE quotations
    ADD COLUMN tax_inclusive TINYINT(1) NULL DEFAULT NULL AFTER currency;

ALTER TABLE invoices
    ADD COLUMN tax_inclusive TINYINT(1) NOT NULL DEFAULT 0 AFTER currency;

-- Preserve a tax-inclusive setting already captured in older JSON snapshots.
-- If no historical setting exists, leave it tax-exclusive rather than guessing.
UPDATE quotations
SET tax_inclusive = CASE
    WHEN JSON_VALID(business_snapshot) AND JSON_CONTAINS_PATH(business_snapshot, 'one', '$.tax_inclusive')
    THEN IF(JSON_UNQUOTE(JSON_EXTRACT(business_snapshot, '$.tax_inclusive')) IN ('1','true'), 1, 0)
    ELSE NULL
END;

UPDATE invoices
SET tax_inclusive = CASE
    WHEN business_snapshot IS NOT NULL
         AND JSON_VALID(business_snapshot)
         AND JSON_CONTAINS_PATH(business_snapshot, 'one', '$.tax_inclusive')
    THEN IF(JSON_UNQUOTE(JSON_EXTRACT(business_snapshot, '$.tax_inclusive')) IN ('1','true'), 1, 0)
    ELSE 0
END;

ALTER TABLE quotation_items
    ADD COLUMN tax_component ENUM('NONE','CGST_SGST','IGST','VAT','OTHER') NOT NULL DEFAULT 'OTHER' AFTER tax_rate;

ALTER TABLE invoice_items
    ADD COLUMN tax_component ENUM('NONE','CGST_SGST','IGST','VAT','OTHER') NOT NULL DEFAULT 'OTHER' AFTER tax_rate;

INSERT INTO schema_migrations (version) VALUES ('006_explicit_tax_treatment');
