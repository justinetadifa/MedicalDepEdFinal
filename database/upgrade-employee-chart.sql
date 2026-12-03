USE deped_medical_v2;

ALTER TABLE reports
  ADD COLUMN IF NOT EXISTS document_type VARCHAR(16) NOT NULL DEFAULT 'laboratory',
  ADD COLUMN IF NOT EXISTS document_check VARCHAR(20) NOT NULL DEFAULT 'manual_review',
  ADD INDEX IF NOT EXISTS reports_chart (employee_id, review_status, document_type, report_date);

ALTER TABLE report_results
  ADD COLUMN IF NOT EXISTS panel VARCHAR(40) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS reference_range VARCHAR(200) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS remark VARCHAR(200) NOT NULL DEFAULT '';
