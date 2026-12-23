-- Keep the numeric values of existing statuses unchanged.
ALTER TABLE reports MODIFY COLUMN review_status
  ENUM('needs_review','reviewed','employee_draft','returned') NOT NULL DEFAULT 'needs_review';

CREATE TABLE IF NOT EXISTS lab_notification_reads (
  account_id INT UNSIGNED NOT NULL,
  workspace ENUM('employee','clinic') NOT NULL,
  last_event_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (account_id, workspace),
  FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET @activity_idx := IF(EXISTS (
  SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'record_events' AND INDEX_NAME = 'record_activity'
), 'DO 0', 'CREATE INDEX record_activity ON record_events (record_kind, record_id, id)');
PREPARE lab_idx FROM @activity_idx;
EXECUTE lab_idx;
DEALLOCATE PREPARE lab_idx;
