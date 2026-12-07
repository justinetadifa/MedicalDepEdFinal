-- Additive migration for DepEd Employee Health Consultation Upgrade:
-- 1. Structured employee consultation request fields (reason, onset, employee-reported prior diagnosis,
--    and consultation-specific health history snapshot JSON).
-- 2. Private clinic Assessment & Diagnosis fields (clinical_assessment, diagnosis_status, diagnosis_code,
--    diagnosis_text, clinical_plan, clinical_prescription, assessed_by, assessed_at).
--
-- Safe to rerun against existing databases; preserves all existing consultations and messages.

SET @db_name = DATABASE();

-- 1. reason_code
SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'reason_code');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN reason_code VARCHAR(40) NOT NULL DEFAULT '' AFTER idempotency_key", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. reason_other
SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'reason_other');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN reason_other VARCHAR(200) NOT NULL DEFAULT '' AFTER reason_code", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 3. onset_window
SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'onset_window');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN onset_window VARCHAR(32) NOT NULL DEFAULT '' AFTER reason_other", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 4. reported_diagnosis (explicitly employee-reported)
SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'reported_diagnosis');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN reported_diagnosis VARCHAR(300) NOT NULL DEFAULT '' AFTER employee_note", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 5. health_history_json (consultation-specific snapshot of Relevant health history)
SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'health_history_json');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN health_history_json MEDIUMTEXT NULL AFTER reported_diagnosis", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 6. Private clinic Assessment & Diagnosis fields (strictly excluded from employee queries/views)
SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'clinical_assessment');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN clinical_assessment TEXT NULL AFTER health_history_json", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'diagnosis_status');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN diagnosis_status ENUM('pending','working','confirmed') NOT NULL DEFAULT 'pending' AFTER clinical_assessment", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'diagnosis_code');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN diagnosis_code VARCHAR(120) NOT NULL DEFAULT '' AFTER diagnosis_status", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'diagnosis_text');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN diagnosis_text VARCHAR(500) NOT NULL DEFAULT '' AFTER diagnosis_code", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'clinical_plan');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN clinical_plan TEXT NULL AFTER diagnosis_text", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'clinical_prescription');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN clinical_prescription VARCHAR(1000) NOT NULL DEFAULT '' AFTER clinical_plan", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'assessed_by');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN assessed_by INT UNSIGNED NULL AFTER clinical_prescription, ADD CONSTRAINT fk_consult_assessed_by FOREIGN KEY (assessed_by) REFERENCES accounts (id)", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'consultations' AND COLUMN_NAME = 'assessed_at');
SET @sql := IF(@c = 0, "ALTER TABLE consultations ADD COLUMN assessed_at DATETIME NULL AFTER assessed_by", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
