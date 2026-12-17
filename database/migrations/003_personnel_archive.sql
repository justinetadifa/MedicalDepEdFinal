-- Migration 003: ICT Personnel Archive & Separation Tracking on Employees.
-- Safe and idempotent on both MariaDB 10.4+ and MySQL 8.0+.
-- Preserves 100% of historical clinical and audit records while marking separated/retired staff inactive.

SET @has_arch_reason := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'archive_reason'
);
SET @sql_arch_reason := IF(
  @has_arch_reason = 0,
  'ALTER TABLE employees ADD COLUMN archive_reason VARCHAR(32) NOT NULL DEFAULT '''' AFTER active',
  'DO 0'
);
PREPARE st_arch_reason FROM @sql_arch_reason;
EXECUTE st_arch_reason;
DEALLOCATE PREPARE st_arch_reason;

SET @has_sep_date := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'separation_date'
);
SET @sql_sep_date := IF(
  @has_sep_date = 0,
  'ALTER TABLE employees ADD COLUMN separation_date DATE NULL AFTER archive_reason',
  'DO 0'
);
PREPARE st_sep_date FROM @sql_sep_date;
EXECUTE st_sep_date;
DEALLOCATE PREPARE st_sep_date;

SET @has_arch_at := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'archived_at'
);
SET @sql_arch_at := IF(
  @has_arch_at = 0,
  'ALTER TABLE employees ADD COLUMN archived_at DATETIME NULL AFTER separation_date',
  'DO 0'
);
PREPARE st_arch_at FROM @sql_arch_at;
EXECUTE st_arch_at;
DEALLOCATE PREPARE st_arch_at;

SET @has_arch_by := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'archived_by'
);
SET @sql_arch_by := IF(
  @has_arch_by = 0,
  'ALTER TABLE employees ADD COLUMN archived_by INT UNSIGNED NULL AFTER archived_at',
  'DO 0'
);
PREPARE st_arch_by FROM @sql_arch_by;
EXECUTE st_arch_by;
DEALLOCATE PREPARE st_arch_by;

SET @has_arch_note := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'archive_note'
);
SET @sql_arch_note := IF(
  @has_arch_note = 0,
  'ALTER TABLE employees ADD COLUMN archive_note VARCHAR(255) NOT NULL DEFAULT '''' AFTER archived_by',
  'DO 0'
);
PREPARE st_arch_note FROM @sql_arch_note;
EXECUTE st_arch_note;
DEALLOCATE PREPARE st_arch_note;

SET @has_arch_idx := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND INDEX_NAME = 'employee_active_office'
);
SET @sql_arch_idx := IF(
  @has_arch_idx = 0,
  'ALTER TABLE employees ADD INDEX employee_active_office (active, office, full_name)',
  'DO 0'
);
PREPARE st_arch_idx FROM @sql_arch_idx;
EXECUTE st_arch_idx;
DEALLOCATE PREPARE st_arch_idx;
