-- Append a private pre-submission state without changing existing pending or approved reports.
ALTER TABLE reports MODIFY COLUMN review_status
  ENUM('needs_review','reviewed','employee_draft') NOT NULL DEFAULT 'needs_review';
