-- 离店回执的正文和积分取自已结账单，仅记录用户交互。每张订单最多一次评价。
CREATE TABLE IF NOT EXISTS departure_feedback (
  order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  read_at DATETIME NOT NULL,
  rating TINYINT UNSIGNED NULL,
  review_text VARCHAR(500) NULL,
  reviewed_at DATETIME NULL,
  KEY idx_feedback_reviewed (reviewed_at),
  FOREIGN KEY (order_id) REFERENCES orders(id),
  CHECK ((rating IS NULL AND reviewed_at IS NULL AND review_text IS NULL)
      OR (rating IS NOT NULL AND rating BETWEEN 1 AND 5 AND reviewed_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='离店回执已读与会员评价';
