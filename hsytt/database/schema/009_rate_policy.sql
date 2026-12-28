CREATE TABLE IF NOT EXISTS stay_rate_policies (
  id TINYINT UNSIGNED PRIMARY KEY,
  checkin_time TIME NOT NULL,
  checkout_time TIME NOT NULL,
  late_grace_time TIME NOT NULL,
  late_charge_mode ENUM('none','next_night') NOT NULL DEFAULT 'next_night',
  service_fee_rate DECIMAL(5,4) NOT NULL DEFAULT 0.0000,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='入住退房时间和逾时计费规则';
