-- FreelanceOS Migration 011: make SMTP the workspace default email transport
-- Back up the database before applying. Apply exactly once after migration 010.
USE freelanceos;

ALTER TABLE workspace_email_settings
    MODIFY COLUMN transport ENUM('mail','smtp') NOT NULL DEFAULT 'smtp';

UPDATE workspace_email_settings
SET transport = 'smtp';

INSERT INTO schema_migrations (version) VALUES ('011_default_smtp_transport');
