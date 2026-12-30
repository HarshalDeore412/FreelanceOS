-- FreelanceOS Migration 009: lead-to-client conversion tracking
-- Back up the database before applying. Apply exactly once after migration 008.
USE freelanceos;

ALTER TABLE leads
    ADD COLUMN converted_client_id INT UNSIGNED DEFAULT NULL AFTER notes,
    ADD COLUMN converted_at DATETIME DEFAULT NULL AFTER converted_client_id,
    ADD INDEX idx_leads_converted_client (workspace_id, converted_client_id),
    ADD CONSTRAINT fk_leads_converted_client
        FOREIGN KEY (converted_client_id) REFERENCES clients(id) ON DELETE SET NULL;

INSERT INTO schema_migrations (version) VALUES ('009_lead_client_conversion');
