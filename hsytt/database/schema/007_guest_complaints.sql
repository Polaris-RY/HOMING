ALTER TABLE service_records
  MODIFY room_id BIGINT UNSIGNED NULL,
  MODIFY requested_by BIGINT UNSIGNED NULL;

SET @has_complaint_type := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='service_records' AND COLUMN_NAME='complaint_type');
SET @sql := IF(@has_complaint_type=0, 'ALTER TABLE service_records ADD complaint_type VARCHAR(20) NULL COMMENT ''maintenance, cleaning, other''', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has_problem_location := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='service_records' AND COLUMN_NAME='problem_location');
SET @sql := IF(@has_problem_location=0, 'ALTER TABLE service_records ADD problem_location VARCHAR(200) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has_photo_path := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='service_records' AND COLUMN_NAME='photo_path');
SET @sql := IF(@has_photo_path=0, 'ALTER TABLE service_records ADD photo_path VARCHAR(255) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has_customer := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='service_records' AND COLUMN_NAME='requested_customer_id');
SET @sql := IF(@has_customer=0, 'ALTER TABLE service_records ADD requested_customer_id BIGINT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has_visible := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='service_records' AND COLUMN_NAME='customer_visible');
SET @sql := IF(@has_visible=0, 'ALTER TABLE service_records ADD customer_visible TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_operator_nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME='operator_id' AND IS_NULLABLE='YES');
SET @sql := IF(@has_operator_nullable=0, 'ALTER TABLE payments MODIFY operator_id BIGINT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
