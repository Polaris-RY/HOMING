CREATE TABLE IF NOT EXISTS room_rate_rules (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_type_id BIGINT UNSIGNED NOT NULL,
  day_of_week TINYINT UNSIGNED NOT NULL COMMENT '1 Monday ... 7 Sunday',
  season_code VARCHAR(20) NOT NULL DEFAULT 'normal',
  rate DECIMAL(12,2) NOT NULL,
  effective_from DATE NOT NULL,
  effective_to DATE NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_rate_rule (room_type_id,day_of_week,season_code,effective_from),
  KEY idx_rate_lookup(room_type_id,effective_from,effective_to,day_of_week),
  FOREIGN KEY (room_type_id) REFERENCES room_types(id),
  FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='按星期和季节生效的房价规则';
