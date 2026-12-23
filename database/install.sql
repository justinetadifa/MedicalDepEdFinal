-- DepEd Regional Office I Employee Health Portal — Full MariaDB/MySQL Schema.
-- Safe to import on a fresh database (CREATE ... IF NOT EXISTS).
-- All tables use InnoDB with utf8mb4 for transactional integrity and foreign-key enforcement.

CREATE DATABASE IF NOT EXISTS deped_medical_v2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE deped_medical_v2;

-- Master employee roster shared across Clinic, Personnel, and ICT workspaces.
CREATE TABLE IF NOT EXISTS employees (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_no VARCHAR(24) NOT NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  office VARCHAR(120) NOT NULL,
  contact_no VARCHAR(40) NOT NULL DEFAULT '',
  birth_date DATE NULL,
  sex VARCHAR(30) NOT NULL DEFAULT '',
  position_title VARCHAR(120) NOT NULL DEFAULT '',
  employment_status VARCHAR(80) NOT NULL DEFAULT '',
  active TINYINT NOT NULL DEFAULT 1,
  archive_reason VARCHAR(32) NOT NULL DEFAULT '',
  separation_date DATE NULL,
  archived_at DATETIME NULL,
  archived_by INT UNSIGNED NULL,
  archive_note VARCHAR(255) NOT NULL DEFAULT '',
  INDEX employee_name (full_name),
  INDEX employee_active_office (active, office, full_name)
) ENGINE=InnoDB;

-- Portal user accounts provisioned by ICT; employee_id links an account 1:1 to a DepEd employee record.
CREATE TABLE IF NOT EXISTS accounts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  display_name VARCHAR(120) NOT NULL,
  role ENUM('personnel','nurse','doctor','ict') NOT NULL,
  employee_id INT UNSIGNED NULL UNIQUE,
  password_hash VARCHAR(255) NULL DEFAULT NULL,
  must_change_password TINYINT NOT NULL DEFAULT 0,
  avatar_key VARCHAR(80) NULL DEFAULT NULL,
  enabled TINYINT NOT NULL DEFAULT 1,
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  privacy_consent_at DATETIME NULL,
  privacy_consent_version VARCHAR(24) NOT NULL DEFAULT '',
  FOREIGN KEY (employee_id) REFERENCES employees (id)
) ENGINE=InnoDB;

-- Active 6-digit email OTP hashes (5-minute expiration, maximum 5 verification attempts).
CREATE TABLE IF NOT EXISTS login_codes (
  account_id INT UNSIGNED NOT NULL PRIMARY KEY,
  code_hash VARCHAR(255) NOT NULL,
  requested_at INT NOT NULL,
  expires_at INT NOT NULL,
  attempts TINYINT NOT NULL DEFAULT 0,
  FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Annual Physical Examination records keyed by (employee_id, ape_year).
-- Employee profile fields and clinician assessment fields are updated independently via store_ape().
CREATE TABLE IF NOT EXISTS ape_profiles (
  employee_id INT UNSIGNED NOT NULL,
  ape_year SMALLINT NOT NULL,
  profile_received_at DATETIME NULL,
  assessment_date DATE NULL,
  systolic SMALLINT NULL,
  diastolic SMALLINT NULL,
  pulse SMALLINT NULL,
  weight_kg DECIMAL(6,2) NULL,
  height_m DECIMAL(4,2) NULL,
  blood_type VARCHAR(12) NOT NULL DEFAULT '',
  allergies VARCHAR(1000) NOT NULL DEFAULT '',
  conditions_reported VARCHAR(1000) NOT NULL DEFAULT '',
  medications VARCHAR(1000) NOT NULL DEFAULT '',
  family_history VARCHAR(1000) NOT NULL DEFAULT '',
  surgery_hospitalization VARCHAR(1000) NOT NULL DEFAULT '',
  lifestyle VARCHAR(1000) NOT NULL DEFAULT '',
  screening_history VARCHAR(1000) NOT NULL DEFAULT '',
  clinical_assessment VARCHAR(3000) NOT NULL DEFAULT '',
  assessed_at DATETIME NULL,
  assessed_by INT UNSIGNED NULL,
  PRIMARY KEY (employee_id, ape_year),
  FOREIGN KEY (employee_id) REFERENCES employees (id),
  FOREIGN KEY (assessed_by) REFERENCES accounts (id)
) ENGINE=InnoDB;

-- Clinical reports (laboratory, X-Ray, ECG, other).
-- UNIQUE(employee_id, source_hash) prevents duplicate uploads of the same file per employee.
-- edit_version provides optimistic locking during concurrent clinic review; paper receipt is tracked independently.
CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  ape_year SMALLINT NULL,
  report_no VARCHAR(60) NULL,
  report_date DATE NULL,
  laboratory VARCHAR(120) NOT NULL DEFAULT '',
  document_type VARCHAR(16) NOT NULL DEFAULT 'laboratory',
  document_check VARCHAR(20) NOT NULL DEFAULT 'manual_review',
  review_status ENUM('needs_review','reviewed','employee_draft','returned') NOT NULL DEFAULT 'needs_review',
  storage_key VARCHAR(60) NULL,
  source_mime VARCHAR(32) NULL,
  source_name VARCHAR(140) NULL,
  source_hash CHAR(64) NULL,
  extraction_method VARCHAR(24) NOT NULL DEFAULT 'manual',
  extraction_note TEXT NULL,
  source_identity VARCHAR(255) NOT NULL DEFAULT '',
  review_message VARCHAR(600) NOT NULL DEFAULT '',
  interpretation TEXT NULL DEFAULT NULL,
  interpretation_by INT UNSIGNED NULL DEFAULT NULL,
  interpretation_at DATETIME NULL DEFAULT NULL,
  submitted_by INT UNSIGNED NULL,
  reviewed_by INT UNSIGNED NULL,
  legacy_reviewer VARCHAR(120) NULL,
  reviewed_at DATETIME NULL,
  received_by INT UNSIGNED NULL,
  paper_received_at DATETIME NULL,
  edit_version INT NOT NULL DEFAULT 0,
  legacy_id INT UNSIGNED NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (employee_id) REFERENCES employees (id),
  FOREIGN KEY (submitted_by) REFERENCES accounts (id),
  FOREIGN KEY (reviewed_by) REFERENCES accounts (id),
  FOREIGN KEY (received_by) REFERENCES accounts (id),
  FOREIGN KEY (interpretation_by) REFERENCES accounts (id),
  UNIQUE (employee_id, source_hash),
  INDEX reports_employee_year (employee_id, ape_year),
  INDEX reports_by_status (review_status, report_date),
  INDEX reports_chart (employee_id, review_status, document_type, report_date)
) ENGINE=InnoDB;

-- Individual measurement rows belonging to a report; kept in sync with reports within one transaction.
CREATE TABLE IF NOT EXISTS report_results (
  report_id INT UNSIGNED NOT NULL,
  row_order INT UNSIGNED NOT NULL,
  test_name VARCHAR(120) NOT NULL,
  result_value VARCHAR(200) NOT NULL,
  unit VARCHAR(40) NOT NULL DEFAULT '',
  panel VARCHAR(40) NOT NULL DEFAULT '',
  reference_range VARCHAR(200) NOT NULL DEFAULT '',
  remark VARCHAR(200) NOT NULL DEFAULT '',
  review_reasons TEXT NULL,
  PRIMARY KEY (report_id, row_order),
  FOREIGN KEY (report_id) REFERENCES reports (id) ON DELETE CASCADE,
  INDEX result_test (test_name)
) ENGINE=InnoDB;

-- Official clinic SOAP visit records (used for F010 daily register and F023 exam printouts).
-- UNIQUE(consultation_id) ensures at most one official visit can be linked to an online consultation.
CREATE TABLE IF NOT EXISTS visits (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  office VARCHAR(120) NOT NULL,
  visit_date DATE NOT NULL,
  age_at_visit SMALLINT NULL,
  sex_at_visit VARCHAR(30) NOT NULL DEFAULT '',
  reason VARCHAR(120) NOT NULL,
  chief_complaint VARCHAR(1000) NOT NULL DEFAULT '',
  subjective_findings VARCHAR(2000) NOT NULL DEFAULT '',
  objective_findings VARCHAR(2000) NOT NULL DEFAULT '',
  case_category VARCHAR(120) NOT NULL DEFAULT '',
  assessment VARCHAR(2000) NOT NULL DEFAULT '',
  plan VARCHAR(2000) NOT NULL DEFAULT '',
  treatment VARCHAR(2000) NOT NULL DEFAULT '',
  prescription VARCHAR(1000) NOT NULL DEFAULT '',
  disposition VARCHAR(80) NOT NULL,
  followup_date DATE NULL,
  share_guidance VARCHAR(1000) NOT NULL DEFAULT '',
  systolic SMALLINT NULL,
  diastolic SMALLINT NULL,
  pulse SMALLINT NULL,
  respiration SMALLINT NULL,
  temperature DECIMAL(5,2) NULL,
  spo2 SMALLINT NULL,
  bmi DECIMAL(5,2) NULL,
  consultation_id INT UNSIGNED NULL UNIQUE,
  created_by INT UNSIGNED NOT NULL,
  provider_name VARCHAR(120) NOT NULL,
  provider_role VARCHAR(20) NOT NULL,
  license_no VARCHAR(40) NOT NULL DEFAULT '',
  ptr_no VARCHAR(40) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (employee_id) REFERENCES employees (id),
  FOREIGN KEY (created_by) REFERENCES accounts (id),
  INDEX visits_employee_date (employee_id, visit_date),
  INDEX visits_by_date (visit_date)
) ENGINE=InnoDB;

-- Employee pre-consultation check-ins and clinic triage cases.
-- Preserves an immutable snapshot of the triggering finding and prevents duplicates via UNIQUE(idempotency_key).
-- Clinical assessment, diagnosis, plan, and prescription columns are restricted to clinic staff queries.
CREATE TABLE IF NOT EXISTS consultations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(64) NOT NULL UNIQUE,
  reason_code VARCHAR(40) NOT NULL DEFAULT '',
  reason_other VARCHAR(200) NOT NULL DEFAULT '',
  onset_window VARCHAR(32) NOT NULL DEFAULT '',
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
  reported_diagnosis VARCHAR(300) NOT NULL DEFAULT '',
  health_history_json MEDIUMTEXT NULL,
  clinical_assessment TEXT NULL,
  diagnosis_status ENUM('pending','working','confirmed') NOT NULL DEFAULT 'pending',
  diagnosis_code VARCHAR(120) NOT NULL DEFAULT '',
  diagnosis_text VARCHAR(500) NOT NULL DEFAULT '',
  clinical_plan TEXT NULL,
  clinical_prescription VARCHAR(1000) NOT NULL DEFAULT '',
  assessed_by INT UNSIGNED NULL,
  assessed_at DATETIME NULL,
  linked_visit_id INT UNSIGNED NULL UNIQUE,
  followup_date DATE NULL,
  last_activity_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  FOREIGN KEY (employee_id) REFERENCES employees (id),
  FOREIGN KEY (assigned_account_id) REFERENCES accounts (id),
  FOREIGN KEY (assessed_by) REFERENCES accounts (id),
  FOREIGN KEY (linked_visit_id) REFERENCES visits (id),
  INDEX consult_emp_status (employee_id, status, last_activity_at),
  INDEX consult_queue (status, priority, last_activity_at),
  INDEX consult_source (employee_id, source_kind, source_record_id, source_item_key)
) ENGINE=InnoDB;

-- Consultation thread messages. Rows with is_internal_note = 1 are excluded in SQL for employee queries.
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

-- Metadata-only audit trail for clinical, export, and account events (stores no clinical note content).
CREATE TABLE IF NOT EXISTS record_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  record_kind VARCHAR(32) NOT NULL,
  record_id INT UNSIGNED NOT NULL,
  event_name VARCHAR(32) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX record_activity (record_kind, record_id, id),
  FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lab_notification_reads (
  account_id INT UNSIGNED NOT NULL,
  workspace ENUM('employee','clinic') NOT NULL,
  last_event_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (account_id, workspace),
  FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Clinic-only Daily BP Rounds scan batches (strictly restricted to nurse/doctor accounts).
-- UNIQUE(idempotency_key) blocks duplicate drafts on double-submit; source_hash flags duplicate rescans.
CREATE TABLE IF NOT EXISTS bp_rounds (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  idempotency_key VARCHAR(64) NOT NULL,
  source_hash CHAR(64) NOT NULL DEFAULT '',
  storage_key VARCHAR(64) NULL,
  source_mime VARCHAR(40) NOT NULL DEFAULT '',
  source_name VARCHAR(160) NOT NULL DEFAULT '',
  ocr_engine VARCHAR(32) NOT NULL DEFAULT 'manual',
  ocr_status ENUM('parsed', 'manual_draft', 'partial') NOT NULL DEFAULT 'parsed',
  ocr_warnings_json TEXT NULL,
  default_date DATE NULL,
  status ENUM('draft', 'partial_saved', 'saved') NOT NULL DEFAULT 'draft',
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bp_rounds_idem (idempotency_key),
  KEY idx_bp_rounds_hash (source_hash),
  KEY idx_bp_rounds_status (status, created_at),
  CONSTRAINT fk_bp_rounds_creator FOREIGN KEY (created_by) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-office/division review cards inside a Daily BP Round (draft -> reviewed -> saved).
CREATE TABLE IF NOT EXISTS bp_round_divisions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  round_id INT UNSIGNED NOT NULL,
  div_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  raw_heading VARCHAR(160) NOT NULL DEFAULT '',
  matched_office VARCHAR(120) NOT NULL DEFAULT '',
  office_confident TINYINT(1) NOT NULL DEFAULT 0,
  measurement_date DATE NULL,
  review_state ENUM('draft', 'reviewed', 'saved') NOT NULL DEFAULT 'draft',
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  saved_by INT UNSIGNED NULL,
  saved_at DATETIME NULL,
  save_token VARCHAR(64) NULL,
  KEY idx_bp_div_round (round_id, div_order),
  CONSTRAINT fk_bp_div_round FOREIGN KEY (round_id) REFERENCES bp_rounds(id) ON DELETE CASCADE,
  CONSTRAINT fk_bp_div_reviewer FOREIGN KEY (reviewed_by) REFERENCES accounts(id) ON DELETE SET NULL,
  CONSTRAINT fk_bp_div_saver FOREIGN KEY (saved_by) REFERENCES accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Confirmed individual blood pressure measurements visible in an employee's own health history.
-- UNIQUE(source_row_id) guarantees idempotent commits when saving reviewed BP round divisions.
CREATE TABLE IF NOT EXISTS vital_readings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  measured_date DATE NOT NULL,
  measured_time VARCHAR(16) NOT NULL DEFAULT '',
  systolic SMALLINT UNSIGNED NOT NULL,
  diastolic SMALLINT UNSIGNED NOT NULL,
  pulse SMALLINT UNSIGNED NULL,
  source_kind ENUM('bp_round', 'manual') NOT NULL DEFAULT 'bp_round',
  source_round_id INT UNSIGNED NULL,
  source_row_id INT UNSIGNED NULL,
  office_at_reading VARCHAR(120) NOT NULL DEFAULT '',
  recorded_by INT UNSIGNED NOT NULL,
  recorded_by_name VARCHAR(120) NOT NULL,
  recorded_by_role VARCHAR(20) NOT NULL,
  is_repeat TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_vital_source_row (source_row_id),
  KEY idx_vital_emp_date (employee_id, measured_date DESC, id DESC),
  KEY idx_vital_round (source_round_id),
  CONSTRAINT fk_vital_employee FOREIGN KEY (employee_id) REFERENCES employees(id),
  CONSTRAINT fk_vital_round FOREIGN KEY (source_round_id) REFERENCES bp_rounds(id) ON DELETE SET NULL,
  CONSTRAINT fk_vital_recorder FOREIGN KEY (recorded_by) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Extracted and manually edited employee rows inside a BP round division card (clinic-only draft data).
CREATE TABLE IF NOT EXISTS bp_round_rows (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  division_id INT UNSIGNED NOT NULL,
  round_id INT UNSIGNED NOT NULL,
  row_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  page_num TINYINT UNSIGNED NOT NULL DEFAULT 1,
  y_pos DECIMAL(6,4) NULL,
  raw_name VARCHAR(160) NOT NULL DEFAULT '',
  raw_employee_no VARCHAR(40) NOT NULL DEFAULT '',
  raw_bp_text VARCHAR(80) NOT NULL DEFAULT '',
  employee_id INT UNSIGNED NULL,
  match_status ENUM('exact_id', 'exact_name', 'fuzzy_name', 'ambiguous', 'id_name_conflict', 'unmatched', 'manual') NOT NULL DEFAULT 'unmatched',
  match_note VARCHAR(255) NOT NULL DEFAULT '',
  systolic SMALLINT UNSIGNED NULL,
  diastolic SMALLINT UNSIGNED NULL,
  pulse SMALLINT UNSIGNED NULL,
  measured_time VARCHAR(16) NOT NULL DEFAULT '',
  unclear_digits TINYINT(1) NOT NULL DEFAULT 0,
  excluded TINYINT(1) NOT NULL DEFAULT 0,
  allow_repeat TINYINT(1) NOT NULL DEFAULT 0,
  saved_vital_id INT UNSIGNED NULL,
  KEY idx_bp_row_div (division_id, row_order),
  KEY idx_bp_row_round (round_id, page_num, row_order),
  CONSTRAINT fk_bp_row_div FOREIGN KEY (division_id) REFERENCES bp_round_divisions(id) ON DELETE CASCADE,
  CONSTRAINT fk_bp_row_round FOREIGN KEY (round_id) REFERENCES bp_rounds(id) ON DELETE CASCADE,
  CONSTRAINT fk_bp_row_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE SET NULL,
  CONSTRAINT fk_bp_row_vital FOREIGN KEY (saved_vital_id) REFERENCES vital_readings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versioned schema migration ledger maintained by tools/migrate.php.
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(64) NOT NULL PRIMARY KEY,
  filename VARCHAR(160) NOT NULL,
  checksum CHAR(64) NOT NULL,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Persistent database-backed password brute-force throttling (immune to cookie/session resets).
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

-- RA 10173 metadata-only read-access & file-stream audit log (never stores clinical notes or raw IPs).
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

-- Metadata-only outbound email delivery log (stores recipient domain & status; never OTP codes or message bodies).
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
