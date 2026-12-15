-- Migration 002: RA 10173 Data Privacy Consent Tracking on Accounts.
-- Safe and idempotent on both MariaDB 10.4+ and MySQL 8.0+.

SET @has_priv_at := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'privacy_consent_at'
);
SET @add_priv_at_sql := IF(
  @has_priv_at = 0,
  'ALTER TABLE accounts ADD COLUMN privacy_consent_at DATETIME NULL AFTER session_version',
  'DO 0'
);
PREPARE add_priv_at_stmt FROM @add_priv_at_sql;
EXECUTE add_priv_at_stmt;
DEALLOCATE PREPARE add_priv_at_stmt;

SET @has_priv_ver := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'privacy_consent_version'
);
SET @add_priv_ver_sql := IF(
  @has_priv_ver = 0,
  'ALTER TABLE accounts ADD COLUMN privacy_consent_version VARCHAR(24) NOT NULL DEFAULT '''' AFTER privacy_consent_at',
  'DO 0'
);
PREPARE add_priv_ver_stmt FROM @add_priv_ver_sql;
EXECUTE add_priv_ver_stmt;
DEALLOCATE PREPARE add_priv_ver_stmt;
