-- 通过离店清扫单追溯原房间和订单，避免新住客收到上一单的消息。
CREATE TABLE IF NOT EXISTS lost_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  service_id BIGINT UNSIGNED NOT NULL,
  request_key VARCHAR(64) NOT NULL,
  item_name VARCHAR(100) NOT NULL,
  storage_location VARCHAR(100) NOT NULL,
  found_by BIGINT UNSIGNED NOT NULL,
  found_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  contacted_at DATETIME NULL,
  returned_at DATETIME NULL,
  returned_by BIGINT UNSIGNED NULL,
  UNIQUE KEY uk_lost_request(request_key),
  KEY idx_lost_pending(returned_at,found_at),
  FOREIGN KEY(service_id) REFERENCES service_records(id),
  FOREIGN KEY(found_by) REFERENCES users(id),
  FOREIGN KEY(returned_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='离店遗留物品与归还记录';
