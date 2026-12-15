-- Migration 001: Production Security, Session Revocation, DB Brute-Force Lockout,
-- RA 10173 Read-Access Audit Log, and Outbound Mail Metadata Ledger.
-- Safe and idempotent on both MariaDB 10.4+ and MySQL 8.0+.

SET @has_session_ver := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'session_version'
);
SET @add_session_ver_sql := IF(
  @has_session_ver = 0,
  'ALTER TABLE accounts ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER enabled',
  'DO 0'
);
PREPARE add_session_ver_stmt FROM @add_session_ver_sql;
EXECUTE add_session_ver_stmt;
DEALLOCATE PREPARE add_session_ver_stmt;

CREATE TABLE IF NOT EXISTS login_attempts (
  email VARCHAR(190) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  fail_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  first_fail_at INT UNSIGNED NOT NULL,
  locked_until INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (email, ip_hash),
  KEY idx_login_attempts_locked (locked_until),
  KEY idx_login_attempts_email (email, locked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS access_audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  actor_role VARCHAR(20) NOT NULL,
  action_name VARCHAR(40) NOT NULL,
  resource_kind VARCHAR(32) NOT NULL,
  resource_id INT UNSIGNED NOT NULL DEFAULT 0,
  subject_employee_id INT UNSIGNED NULL,
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_access_audit_actor (account_id, created_at),
  KEY idx_access_audit_subject (subject_employee_id, created_at),
  KEY idx_access_audit_resource (resource_kind, resource_id, created_at),
  CONSTRAINT fk_access_audit_actor FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mail_outbox_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  recipient_domain VARCHAR(120) NOT NULL DEFAULT '',
  purpose VARCHAR(40) NOT NULL,
  transport VARCHAR(24) NOT NULL,
  status ENUM('sent', 'failed', 'skipped_demo') NOT NULL,
  error_summary VARCHAR(240) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mail_outbox_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
