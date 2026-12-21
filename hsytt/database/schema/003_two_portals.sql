-- 增量升级：不删除老师表，不清空酒店数据。由 migrate.php 检测列后执行 ALTER。
CREATE TABLE IF NOT EXISTS hotel_business_state (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY COMMENT '单酒店固定为1；业务写事务互斥锁',
  open_business_date DATE NOT NULL COMMENT '当前未关闭营业日',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='酒店营业日与业务事务锁';

CREATE TABLE IF NOT EXISTS daily_statements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  night_audit_id BIGINT UNSIGNED NOT NULL,
  business_date DATE NOT NULL,
  original_total DECIMAL(12,2) NOT NULL,
  discount_total DECIMAL(12,2) NOT NULL,
  receivable_total DECIMAL(12,2) NOT NULL COMMENT '当日挂账净额；不是当日现金收入',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_statement_order_date(order_id,business_date),
  FOREIGN KEY(order_id) REFERENCES orders(id),
  FOREIGN KEY(night_audit_id) REFERENCES night_audits(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='每日账单冻结汇总';

CREATE TABLE IF NOT EXISTS daily_statement_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  statement_id BIGINT UNSIGNED NOT NULL,
  expense_item_id BIGINT UNSIGNED NOT NULL,
  room_no_snapshot VARCHAR(20) NULL,
  item_name VARCHAR(100) NOT NULL,
  category VARCHAR(20) NOT NULL,
  service_date DATE NOT NULL,
  original_amount DECIMAL(12,2) NOT NULL,
  discount_amount DECIMAL(12,2) NOT NULL,
  receivable_amount DECIMAL(12,2) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_statement_expense(expense_item_id),
  FOREIGN KEY(statement_id) REFERENCES daily_statements(id),
  FOREIGN KEY(expense_item_id) REFERENCES expense_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='每日账单不可变展示快照';

CREATE TABLE IF NOT EXISTS customer_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_account_id BIGINT UNSIGNED NOT NULL,
  statement_id BIGINT UNSIGNED NOT NULL,
  message VARCHAR(255) NOT NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_notification_statement(customer_account_id,statement_id),
  FOREIGN KEY(customer_account_id) REFERENCES customer_accounts(id),
  FOREIGN KEY(statement_id) REFERENCES daily_statements(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户站内账单通知';
