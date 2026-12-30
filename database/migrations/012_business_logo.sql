-- FreelanceOS Phase 7 / Migration 012
-- Workspace business logo storage. Image files are stored separately in uploads/business-logos.
-- Back up the database before applying. MySQL 8.0+ / InnoDB.
USE freelanceos;
ALTER TABLE business_profiles
    ADD COLUMN logo_path VARCHAR(255) DEFAULT NULL AFTER display_name;
