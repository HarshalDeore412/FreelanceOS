-- FreelanceOS Migration 010: workspace email delivery and message history
-- Back up the database before applying. Apply exactly once after migration 009.
USE freelanceos;

CREATE TABLE workspace_email_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    transport ENUM('mail','smtp') NOT NULL DEFAULT 'smtp',
    from_name VARCHAR(160) NOT NULL,
    from_email VARCHAR(190) NOT NULL,
    reply_to VARCHAR(190) DEFAULT NULL,
    smtp_host VARCHAR(190) DEFAULT NULL,
    smtp_port SMALLINT UNSIGNED NOT NULL DEFAULT 587,
    smtp_security ENUM('none','ssl','tls') NOT NULL DEFAULT 'tls',
    smtp_username VARCHAR(190) DEFAULT NULL,
    smtp_password_encrypted TEXT DEFAULT NULL,
    smtp_auth TINYINT(1) NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_workspace_email_settings (workspace_id),
    CONSTRAINT fk_email_settings_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
    CONSTRAINT fk_email_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE email_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    template_key VARCHAR(60) NOT NULL,
    name VARCHAR(120) NOT NULL,
    subject VARCHAR(220) NOT NULL,
    html_body MEDIUMTEXT NOT NULL,
    text_body MEDIUMTEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_email_template_workspace_key (workspace_id, template_key),
    CONSTRAINT fk_email_templates_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE email_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    recipient_email VARCHAR(190) NOT NULL,
    recipient_name VARCHAR(160) DEFAULT NULL,
    subject VARCHAR(220) NOT NULL,
    template_key VARCHAR(60) DEFAULT NULL,
    related_type ENUM('lead','quotation','invoice','general') NOT NULL DEFAULT 'general',
    related_id INT UNSIGNED DEFAULT NULL,
    transport ENUM('mail','smtp') NOT NULL,
    status ENUM('accepted','failed','suppressed') NOT NULL,
    error_message VARCHAR(500) DEFAULT NULL,
    sent_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email_logs_workspace_date (workspace_id, created_at),
    INDEX idx_email_logs_workspace_recipient (workspace_id, recipient_email),
    CONSTRAINT fk_email_logs_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
    CONSTRAINT fk_email_logs_user FOREIGN KEY (sent_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE email_suppressions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workspace_id INT UNSIGNED NOT NULL,
    email VARCHAR(190) NOT NULL,
    reason VARCHAR(120) NOT NULL DEFAULT 'Unsubscribed',
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_email_suppression (workspace_id, email),
    CONSTRAINT fk_email_suppressions_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
    CONSTRAINT fk_email_suppressions_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO schema_migrations (version) VALUES ('010_workspace_email_system');
