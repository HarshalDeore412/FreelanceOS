-- FreelanceOS Phase 1 / Migration 001
-- Run once, after taking a verified database backup and after at least one admin user exists.
-- This migration creates one default workspace and assigns all existing records to it.
-- MySQL 8.0+ / InnoDB.

USE freelanceos;

CREATE TABLE IF NOT EXISTS workspaces (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    owner_user_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_workspaces_owner
        FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS workspace_memberships (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    role ENUM('owner','administrator','manager','member','read_only') NOT NULL DEFAULT 'member',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_workspace_membership (workspace_id, user_id),
    INDEX idx_memberships_user_status (user_id, status),
    CONSTRAINT fk_memberships_workspace
        FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
    CONSTRAINT fk_memberships_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    actor_user_id INT UNSIGNED DEFAULT NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id BIGINT UNSIGNED DEFAULT NULL,
    description VARCHAR(500) DEFAULT NULL,
    metadata JSON DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_workspace_created (workspace_id, created_at),
    INDEX idx_activity_entity (workspace_id, entity_type, entity_id),
    CONSTRAINT fk_activity_workspace
        FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
    CONSTRAINT fk_activity_actor
        FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Create one default workspace for the existing administrator, only if none exists.
INSERT INTO workspaces (name, owner_user_id)
SELECT CONCAT(u.name, '''s Workspace'), u.id
FROM users u
WHERE NOT EXISTS (SELECT 1 FROM workspaces)
ORDER BY u.id
LIMIT 1;

-- Existing users become owners of the workspace they own.
INSERT INTO workspace_memberships (workspace_id, user_id, role, status)
SELECT w.id, w.owner_user_id, 'owner', 'active'
FROM workspaces w
WHERE NOT EXISTS (
    SELECT 1
    FROM workspace_memberships wm
    WHERE wm.workspace_id = w.id AND wm.user_id = w.owner_user_id
);

-- Add nullable workspace keys first so existing rows can be backfilled safely.
ALTER TABLE leads ADD COLUMN workspace_id INT UNSIGNED NULL AFTER id;
ALTER TABLE clients ADD COLUMN workspace_id INT UNSIGNED NULL AFTER id;
ALTER TABLE projects ADD COLUMN workspace_id INT UNSIGNED NULL AFTER id;
ALTER TABLE tasks ADD COLUMN workspace_id INT UNSIGNED NULL AFTER id;
ALTER TABLE invoices ADD COLUMN workspace_id INT UNSIGNED NULL AFTER id;
ALTER TABLE payments ADD COLUMN workspace_id INT UNSIGNED NULL AFTER id;
ALTER TABLE expenses ADD COLUMN workspace_id INT UNSIGNED NULL AFTER id;

-- Preserve all existing data by assigning it to the default workspace.
UPDATE leads SET workspace_id = (SELECT MIN(id) FROM workspaces) WHERE workspace_id IS NULL;
UPDATE clients SET workspace_id = (SELECT MIN(id) FROM workspaces) WHERE workspace_id IS NULL;
UPDATE projects SET workspace_id = (SELECT MIN(id) FROM workspaces) WHERE workspace_id IS NULL;
UPDATE tasks SET workspace_id = (SELECT MIN(id) FROM workspaces) WHERE workspace_id IS NULL;
UPDATE invoices SET workspace_id = (SELECT MIN(id) FROM workspaces) WHERE workspace_id IS NULL;
UPDATE payments SET workspace_id = (SELECT MIN(id) FROM workspaces) WHERE workspace_id IS NULL;
UPDATE expenses SET workspace_id = (SELECT MIN(id) FROM workspaces) WHERE workspace_id IS NULL;

-- Enforce workspace ownership at the database layer.
ALTER TABLE leads
    MODIFY workspace_id INT UNSIGNED NOT NULL,
    ADD INDEX idx_leads_workspace_status (workspace_id, status),
    ADD CONSTRAINT fk_leads_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT;

ALTER TABLE clients
    MODIFY workspace_id INT UNSIGNED NOT NULL,
    ADD INDEX idx_clients_workspace (workspace_id),
    ADD CONSTRAINT fk_clients_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT;

ALTER TABLE projects
    MODIFY workspace_id INT UNSIGNED NOT NULL,
    ADD INDEX idx_projects_workspace_status (workspace_id, status),
    ADD CONSTRAINT fk_projects_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT;

ALTER TABLE tasks
    MODIFY workspace_id INT UNSIGNED NOT NULL,
    ADD INDEX idx_tasks_workspace_status (workspace_id, status),
    ADD CONSTRAINT fk_tasks_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT;

ALTER TABLE invoices
    MODIFY workspace_id INT UNSIGNED NOT NULL,
    ADD INDEX idx_invoices_workspace_status (workspace_id, status),
    ADD CONSTRAINT fk_invoices_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT;

ALTER TABLE payments
    MODIFY workspace_id INT UNSIGNED NOT NULL,
    ADD INDEX idx_payments_workspace (workspace_id),
    ADD CONSTRAINT fk_payments_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT;

ALTER TABLE expenses
    MODIFY workspace_id INT UNSIGNED NOT NULL,
    ADD INDEX idx_expenses_workspace (workspace_id),
    ADD CONSTRAINT fk_expenses_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT;

-- Record the applied migration. The migration is intentionally one-time, not rerunnable.
CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(120) PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO schema_migrations (version) VALUES ('001_workspace_foundation');
