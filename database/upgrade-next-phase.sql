-- Additive migration for DepEd Employee Health Next Phase:
-- 1. Field-level OCR/parser review reasons on report_results.
-- 2. Traceable online consultations & pre-consultation employee check-ins.
-- 3. Consultation conversation messages with strict internal-note separation.
-- 4. Transactional 1:1 linkage between consultations and official clinic visits.
--
-- Safe to rerun against existing databases; preserves all existing records.

SET @db_name = DATABASE();

-- 1. Add review_reasons column to report_results if missing.
SET @has_rr := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'report_results' AND COLUMN_NAME = 'review_reasons'
);
SET @sql_rr := IF(@has_rr = 0,
  'ALTER TABLE report_results ADD COLUMN review_reasons TEXT NULL AFTER remark',
  'SELECT 1'
);
PREPARE stmt_rr FROM @sql_rr;
EXECUTE stmt_rr;
DEALLOCATE PREPARE stmt_rr;

-- 2. Create consultations table (immutable triggering snapshot + independent priority/status/assignment + check-in answers).
CREATE TABLE IF NOT EXISTS consultations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(64) NOT NULL UNIQUE,
  source_kind ENUM('lab_result','visit_bp','visit_bmi','general') NOT NULL DEFAULT 'lab_result',
  source_record_id INT UNSIGNED NULL,
  source_item_key VARCHAR(40) NOT NULL DEFAULT '',
  trigger_metric VARCHAR(120) NOT NULL,
  trigger_value VARCHAR(80) NOT NULL,
  trigger_unit VARCHAR(40) NOT NULL DEFAULT '',
  trigger_measured_at DATE NULL,
  trigger_range VARCHAR(200) NOT NULL DEFAULT '',
  trigger_printed_flag VARCHAR(60) NOT NULL DEFAULT '',
  trigger_comparison VARCHAR(32) NOT NULL DEFAULT '',
  trigger_rule_version VARCHAR(80) NOT NULL DEFAULT '',
  priority ENUM('routine','elevated','urgent') NOT NULL DEFAULT 'routine',
  status ENUM('open','waiting_employee','escalated_doctor','resolved') NOT NULL DEFAULT 'open',
  assigned_role ENUM('nurse','doctor') NOT NULL DEFAULT 'nurse',
  assigned_account_id INT UNSIGNED NULL,
  symptoms_state ENUM('unanswered','none','reported') NOT NULL DEFAULT 'unanswered',
  symptoms_json TEXT NULL,
  red_flag_triggered TINYINT NOT NULL DEFAULT 0,
  mood_state ENUM('unanswered','none','reported') NOT NULL DEFAULT 'unanswered',
  mood_json TEXT NULL,
  sleep_hours VARCHAR(32) NOT NULL DEFAULT '',
  med_adherence VARCHAR(40) NOT NULL DEFAULT '',
  employee_note VARCHAR(1500) NOT NULL DEFAULT '',
  linked_visit_id INT UNSIGNED NULL UNIQUE,
  followup_date DATE NULL,
  last_activity_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  FOREIGN KEY (employee_id) REFERENCES employees (id),
  FOREIGN KEY (assigned_account_id) REFERENCES accounts (id),
  FOREIGN KEY (linked_visit_id) REFERENCES visits (id),
  INDEX consult_emp_status (employee_id, status, last_activity_at),
  INDEX consult_queue (status, priority, last_activity_at),
  INDEX consult_source (employee_id, source_kind, source_record_id, source_item_key)
) ENGINE=InnoDB;

-- 3. Create consultation_messages table (is_internal_note = 1 is strictly excluded from all personnel queries/output).
CREATE TABLE IF NOT EXISTS consultation_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consultation_id INT UNSIGNED NOT NULL,
  sender_account_id INT UNSIGNED NOT NULL,
  sender_role VARCHAR(20) NOT NULL,
  body VARCHAR(2000) NOT NULL,
  is_internal_note TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (consultation_id) REFERENCES consultations (id) ON DELETE CASCADE,
  FOREIGN KEY (sender_account_id) REFERENCES accounts (id),
  INDEX cmsg_thread (consultation_id, is_internal_note, id)
) ENGINE=InnoDB;

-- 4. Add nullable UNIQUE consultation_id link to visits if missing.
SET @has_vc := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'visits' AND COLUMN_NAME = 'consultation_id'
);
SET @sql_vc := IF(@has_vc = 0,
  'ALTER TABLE visits ADD COLUMN consultation_id INT UNSIGNED NULL UNIQUE AFTER bmi, ADD CONSTRAINT fk_visits_consultation FOREIGN KEY (consultation_id) REFERENCES consultations (id)',
  'SELECT 1'
);
PREPARE stmt_vc FROM @sql_vc;
EXECUTE stmt_vc;
DEALLOCATE PREPARE stmt_vc;

-- 5. Add nullable avatar_key column on accounts for private user profile photos if missing.
SET @has_av := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'avatar_key'
);
SET @sql_av := IF(@has_av = 0,
  'ALTER TABLE accounts ADD COLUMN avatar_key VARCHAR(80) NULL DEFAULT NULL AFTER password_hash',
  'SELECT 1'
);
PREPARE stmt_av FROM @sql_av;
EXECUTE stmt_av;
DEALLOCATE PREPARE stmt_av;

-- 6. Add persistent clinician interpretation fields on reports (for Laboratory, ECG, and X-Ray interpretations).
SET @has_interp := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'reports' AND COLUMN_NAME = 'interpretation'
);
SET @sql_interp := IF(@has_interp = 0,
  'ALTER TABLE reports ADD COLUMN interpretation TEXT NULL DEFAULT NULL AFTER review_message, ADD COLUMN interpretation_by INT UNSIGNED NULL DEFAULT NULL AFTER interpretation, ADD COLUMN interpretation_at DATETIME NULL DEFAULT NULL AFTER interpretation_by, ADD CONSTRAINT fk_reports_interpretation_by FOREIGN KEY (interpretation_by) REFERENCES accounts (id)',
  'SELECT 1'
);
PREPARE stmt_interp FROM @sql_interp;
EXECUTE stmt_interp;
DEALLOCATE PREPARE stmt_interp;

-- 7. Add must_change_password flag on accounts (for ICT-provisioned general passwords) and widen employment_status.
SET @has_mcp := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'must_change_password'
);
SET @sql_mcp := IF(@has_mcp = 0,
  'ALTER TABLE accounts ADD COLUMN must_change_password TINYINT NOT NULL DEFAULT 0 AFTER password_hash',
  'SELECT 1'
);
PREPARE stmt_mcp FROM @sql_mcp;
EXECUTE stmt_mcp;
DEALLOCATE PREPARE stmt_mcp;

ALTER TABLE employees MODIFY COLUMN employment_status VARCHAR(80) NOT NULL DEFAULT '';
