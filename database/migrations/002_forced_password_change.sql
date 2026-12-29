-- FreelanceOS Phase 1 / Migration 002
-- Require newly created team accounts to replace their one-time temporary password.
-- Take a database backup before running. MySQL 8.0+ / InnoDB.

USE freelanceos;

ALTER TABLE users
    ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password;

INSERT INTO schema_migrations (version)
VALUES ('002_forced_password_change');
