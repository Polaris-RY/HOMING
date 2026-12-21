-- 归庭酒店管理系统 (HOMING HMS) 建库建表脚本
-- 版本: v0.1 (2026-12-18)
-- 适用数据库: MySQL 8.0+ (InnoDB / utf8mb4)
-- 说明: 严禁修改或清空原有 hsyii 示例库

CREATE DATABASE IF NOT EXISTS `hotel_management`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `hotel_management`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. 员工账号表
CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL COMMENT '登录名，统一小写',
  `password_hash` VARCHAR(255) NOT NULL COMMENT '密码哈希',
  `real_name` VARCHAR(50) NOT NULL COMMENT '员工姓名',
  `role` VARCHAR(20) NOT NULL COMMENT 'admin, reception, housekeeping, manager',
  `phone` VARCHAR(30) NULL DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active, disabled',
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_username` (`username`),
  KEY `idx_users_role_status` (`role`, `status`),
  CONSTRAINT `fk_users_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='员工账号';

-- 2. 房型表
CREATE TABLE IF NOT EXISTS `room_types` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type_code` VARCHAR(30) NOT NULL,
  `type_name` VARCHAR(50) NOT NULL,
  `bed_description` VARCHAR(100) NULL DEFAULT NULL,
  `max_guests` SMALLINT UNSIGNED NOT NULL,
  `base_price` DECIMAL(12,2) NOT NULL,
  `default_deposit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `description` VARCHAR(500) NULL DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active, disabled',
  `updated_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_room_types_code` (`type_code`),
  KEY `idx_room_types_status` (`status`),
  CONSTRAINT `fk_room_types_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='房型与标准价';

-- 3. 客房档案表
CREATE TABLE IF NOT EXISTS `rooms` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `room_no` VARCHAR(20) NOT NULL,
  `room_type_id` BIGINT UNSIGNED NOT NULL,
  `floor` VARCHAR(20) NULL DEFAULT NULL,
  `current_status` VARCHAR(20) NOT NULL DEFAULT 'vacant' COMMENT 'vacant, occupied, cleaning, maintenance',
  `is_enabled` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1启用, 0停用',
  `remark` VARCHAR(500) NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rooms_room_no` (`room_no`),
  KEY `idx_rooms_type_enabled_status` (`room_type_id`, `is_enabled`, `current_status`),
  CONSTRAINT `fk_rooms_room_type` FOREIGN KEY (`room_type_id`) REFERENCES `room_types` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_rooms_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='客房档案与当前房态';

-- 4. 会员档案表
CREATE TABLE IF NOT EXISTS `members` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_no` VARCHAR(32) NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `level_code` VARCHAR(20) NOT NULL DEFAULT 'normal' COMMENT 'normal, silver, gold',
  `discount_rate` DECIMAL(5,4) NOT NULL DEFAULT 1.0000,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active, disabled',
  `remark` VARCHAR(500) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_members_member_no` (`member_no`),
  UNIQUE KEY `uk_members_phone` (`phone`),
  CONSTRAINT `fk_members_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_members_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='会员档案与当前折扣';

-- 5. 长期宾客档案与偏好表 (D03)
CREATE TABLE IF NOT EXISTS `guest_profiles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `profile_no` VARCHAR(32) NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `salutation` VARCHAR(30) NULL DEFAULT NULL,
  `phone` VARCHAR(30) NULL DEFAULT NULL,
  `document_no_hash` CHAR(64) NULL DEFAULT NULL,
  `birthday` DATE NULL DEFAULT NULL,
  `vip_level` VARCHAR(20) NOT NULL DEFAULT 'normal' COMMENT 'normal, vip, svip',
  `pillow_pref` VARCHAR(100) NULL DEFAULT NULL,
  `bath_pref` VARCHAR(100) NULL DEFAULT NULL,
  `beverage_pref` VARCHAR(100) NULL DEFAULT NULL,
  `diet_pref` VARCHAR(200) NULL DEFAULT NULL,
  `room_pref` VARCHAR(200) NULL DEFAULT NULL,
  `birthday_amenities_json` TEXT NULL DEFAULT NULL,
  `history_note` VARCHAR(1000) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_guest_profiles_no` (`profile_no`),
  KEY `idx_guest_profiles_phone` (`phone`),
  KEY `idx_guest_profiles_doc_hash` (`document_no_hash`),
  KEY `idx_guest_profiles_birthday` (`birthday`),
  KEY `idx_guest_profiles_vip` (`vip_level`),
  CONSTRAINT `fk_guest_profiles_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_guest_profiles_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='长期宾客档案与偏好';

-- 6. 客户在线端账号表 (D01)
CREATE TABLE IF NOT EXISTS `customer_accounts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `display_name` VARCHAR(50) NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `member_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `guest_profile_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active, disabled',
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_customer_accounts_username` (`username`),
  UNIQUE KEY `uk_customer_accounts_phone` (`phone`),
  KEY `idx_customer_accounts_status` (`status`),
  CONSTRAINT `fk_customer_accounts_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_customer_accounts_profile` FOREIGN KEY (`guest_profile_id`) REFERENCES `guest_profiles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='客户在线端账号';

-- 7. 住宿订单主表
CREATE TABLE IF NOT EXISTS `orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_no` VARCHAR(32) NOT NULL,
  `request_key` VARCHAR(64) NOT NULL,
  `order_type` VARCHAR(20) NOT NULL DEFAULT 'individual' COMMENT 'individual, group',
  `group_name` VARCHAR(100) NULL DEFAULT NULL,
  `contact_name` VARCHAR(50) NOT NULL,
  `contact_phone` VARCHAR(30) NOT NULL,
  `member_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `member_level_snapshot` VARCHAR(20) NULL DEFAULT NULL,
  `discount_rate` DECIMAL(5,4) NOT NULL DEFAULT 1.0000,
  `planned_checkin_date` DATE NOT NULL,
  `planned_checkout_date` DATE NOT NULL,
  `actual_checkin_at` DATETIME NULL DEFAULT NULL,
  `actual_checkout_at` DATETIME NULL DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'reserved' COMMENT 'reserved, checked_in, checked_out, cancelled',
  `source` VARCHAR(20) NOT NULL DEFAULT 'frontdesk' COMMENT 'frontdesk, phone, online',
  `customer_account_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `expected_arrival_time` VARCHAR(10) NULL DEFAULT NULL,
  `butler_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `cancelled_at` DATETIME NULL DEFAULT NULL,
  `cancel_reason` VARCHAR(500) NULL DEFAULT NULL,
  `remark` VARCHAR(500) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_orders_order_no` (`order_no`),
  UNIQUE KEY `uk_orders_request_key` (`request_key`),
  KEY `idx_orders_status_checkin` (`status`, `planned_checkin_date`),
  KEY `idx_orders_phone` (`contact_phone`),
  KEY `idx_orders_member` (`member_id`),
  KEY `idx_orders_customer` (`customer_account_id`),
  KEY `idx_orders_butler` (`butler_id`),
  CONSTRAINT `fk_orders_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_account_id`) REFERENCES `customer_accounts` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_orders_butler` FOREIGN KEY (`butler_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_orders_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_orders_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='住宿订单主表';

-- 8. 订单房间分段表
CREATE TABLE IF NOT EXISTS `order_rooms` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `room_id` BIGINT UNSIGNED NOT NULL,
  `room_type_id` BIGINT UNSIGNED NOT NULL,
  `room_no_snapshot` VARCHAR(20) NOT NULL,
  `room_type_name_snapshot` VARCHAR(50) NOT NULL,
  `max_guests_snapshot` SMALLINT UNSIGNED NOT NULL,
  `previous_segment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `segment_reason` VARCHAR(20) NOT NULL DEFAULT 'initial' COMMENT 'initial, room_change, extension',
  `planned_start_date` DATE NOT NULL,
  `planned_end_date` DATE NOT NULL,
  `actual_checkin_at` DATETIME NULL DEFAULT NULL,
  `actual_checkout_at` DATETIME NULL DEFAULT NULL,
  `nightly_rate` DECIMAL(12,2) NOT NULL,
  `discount_rate` DECIMAL(5,4) NOT NULL DEFAULT 1.0000,
  `status` VARCHAR(20) NOT NULL DEFAULT 'reserved' COMMENT 'reserved, active, ended, cancelled',
  `change_reason` VARCHAR(500) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_order_rooms_order_status` (`order_id`, `status`),
  KEY `idx_order_rooms_room_dates` (`room_id`, `status`, `planned_start_date`, `planned_end_date`),
  KEY `idx_order_rooms_prev` (`previous_segment_id`),
  CONSTRAINT `fk_order_rooms_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_order_rooms_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_order_rooms_type` FOREIGN KEY (`room_type_id`) REFERENCES `room_types` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_order_rooms_prev` FOREIGN KEY (`previous_segment_id`) REFERENCES `order_rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_order_rooms_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='订单房间与住宿计价分段';

-- 9. 分段住客登记表
CREATE TABLE IF NOT EXISTS `guests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_room_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `document_type` VARCHAR(20) NOT NULL COMMENT 'id_card, passport, other',
  `document_no_encrypted` VARCHAR(512) NOT NULL,
  `document_no_hash` CHAR(64) NOT NULL,
  `document_no_masked` VARCHAR(50) NOT NULL,
  `phone` VARCHAR(30) NULL DEFAULT NULL,
  `is_primary` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `checkin_at` DATETIME NOT NULL,
  `checkout_at` DATETIME NULL DEFAULT NULL,
  `previous_guest_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `guest_profile_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_guests_seg_doc` (`order_room_id`, `document_no_hash`),
  KEY `idx_guests_doc_hash` (`document_no_hash`),
  KEY `idx_guests_profile` (`guest_profile_id`),
  KEY `idx_guests_name` (`name`),
  KEY `idx_guests_phone` (`phone`),
  CONSTRAINT `fk_guests_order_room` FOREIGN KEY (`order_room_id`) REFERENCES `order_rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_guests_prev` FOREIGN KEY (`previous_guest_id`) REFERENCES `guests` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_guests_profile` FOREIGN KEY (`guest_profile_id`) REFERENCES `guest_profiles` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_guests_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='分段住客登记';

-- 10. 客房服务工单表
CREATE TABLE IF NOT EXISTS `service_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_no` VARCHAR(32) NOT NULL,
  `request_key` VARCHAR(64) NOT NULL,
  `room_id` BIGINT UNSIGNED NOT NULL,
  `order_room_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `service_type` VARCHAR(20) NOT NULL COMMENT 'cleaning, maintenance, meal, butler, celebration',
  `service_scene` VARCHAR(30) NOT NULL COMMENT 'in_stay, checkout_cleaning, vacant_room',
  `scheduled_time` VARCHAR(20) NULL DEFAULT NULL,
  `description` VARCHAR(1000) NOT NULL,
  `priority` VARCHAR(20) NOT NULL DEFAULT 'normal' COMMENT 'normal, urgent',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, processing, completed, cancelled',
  `assigned_to` BIGINT UNSIGNED NULL DEFAULT NULL,
  `requested_by` BIGINT UNSIGNED NOT NULL,
  `started_at` DATETIME NULL DEFAULT NULL,
  `completed_at` DATETIME NULL DEFAULT NULL,
  `cancelled_at` DATETIME NULL DEFAULT NULL,
  `handled_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `result_note` VARCHAR(1000) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_service_no` (`service_no`),
  UNIQUE KEY `uk_service_request_key` (`request_key`),
  KEY `idx_service_room_status` (`room_id`, `status`),
  KEY `idx_service_assigned_status` (`assigned_to`, `status`),
  KEY `idx_service_order_room` (`order_room_id`),
  CONSTRAINT `fk_service_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_service_order_room` FOREIGN KEY (`order_room_id`) REFERENCES `order_rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_service_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_service_requested` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_service_handled` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='客房服务工单';

-- 11. 每日夜审任务表
CREATE TABLE IF NOT EXISTS `night_audits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `audit_no` VARCHAR(32) NOT NULL,
  `business_date` DATE NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'running' COMMENT 'running, completed, failed',
  `attempt_count` INT UNSIGNED NOT NULL DEFAULT 1,
  `started_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL DEFAULT NULL,
  `operator_id` BIGINT UNSIGNED NOT NULL,
  `generated_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `generated_original_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `generated_receivable_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `error_message` VARCHAR(1000) NULL DEFAULT NULL,
  `remark` VARCHAR(500) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_night_audits_no` (`audit_no`),
  UNIQUE KEY `uk_night_audits_date` (`business_date`),
  KEY `idx_night_audits_status` (`status`),
  CONSTRAINT `fk_night_audits_operator` FOREIGN KEY (`operator_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='每日夜审任务';

-- 12. 消费及冲销明细表
CREATE TABLE IF NOT EXISTS `expense_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `expense_no` VARCHAR(32) NOT NULL,
  `request_key` VARCHAR(64) NOT NULL,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `order_room_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `service_record_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `night_audit_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `entry_type` VARCHAR(20) NOT NULL DEFAULT 'charge' COMMENT 'charge, reversal',
  `reversal_of_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `category` VARCHAR(20) NOT NULL COMMENT 'room, food, misc',
  `item_name` VARCHAR(100) NOT NULL,
  `business_date` DATE NOT NULL,
  `service_date` DATE NOT NULL,
  `quantity` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` DECIMAL(12,2) NOT NULL,
  `original_amount` DECIMAL(12,2) NOT NULL,
  `discount_rate` DECIMAL(5,4) NOT NULL DEFAULT 1.0000,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `receivable_amount` DECIMAL(12,2) NOT NULL,
  `charge_key` VARCHAR(100) NULL DEFAULT NULL,
  `source` VARCHAR(20) NOT NULL COMMENT 'manual, night_audit, checkout, reversal',
  `remark` VARCHAR(500) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_expense_no` (`expense_no`),
  UNIQUE KEY `uk_expense_request_key` (`request_key`),
  UNIQUE KEY `uk_expense_charge_key` (`charge_key`),
  UNIQUE KEY `uk_expense_reversal_of` (`reversal_of_id`),
  KEY `idx_expense_order_bdate` (`order_id`, `business_date`),
  KEY `idx_expense_bdate_cat` (`business_date`, `category`),
  KEY `idx_expense_seg_sdate` (`order_room_id`, `service_date`),
  CONSTRAINT `fk_expense_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_expense_order_room` FOREIGN KEY (`order_room_id`) REFERENCES `order_rooms` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_expense_service` FOREIGN KEY (`service_record_id`) REFERENCES `service_records` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_expense_night_audit` FOREIGN KEY (`night_audit_id`) REFERENCES `night_audits` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_expense_reversal_of` FOREIGN KEY (`reversal_of_id`) REFERENCES `expense_items` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_expense_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='消费及冲销明细';

-- 13. 订单结算账单表
CREATE TABLE IF NOT EXISTS `bills` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bill_no` VARCHAR(32) NOT NULL,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft, settled',
  `original_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `receivable_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `receipt_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `refund_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `net_received_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `prepared_by` BIGINT UNSIGNED NOT NULL,
  `settled_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `settled_at` DATETIME NULL DEFAULT NULL,
  `settle_request_key` VARCHAR(64) NULL DEFAULT NULL,
  `remark` VARCHAR(500) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bills_no` (`bill_no`),
  UNIQUE KEY `uk_bills_order` (`order_id`),
  UNIQUE KEY `uk_bills_settle_req` (`settle_request_key`),
  KEY `idx_bills_status_settled` (`status`, `settled_at`),
  CONSTRAINT `fk_bills_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_bills_prepared_by` FOREIGN KEY (`prepared_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_bills_settled_by` FOREIGN KEY (`settled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='订单结算账单';

-- 14. 收退款流水表
CREATE TABLE IF NOT EXISTS `payments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_no` VARCHAR(32) NOT NULL,
  `request_key` VARCHAR(64) NOT NULL,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `bill_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `direction` VARCHAR(20) NOT NULL COMMENT 'receipt, refund',
  `purpose` VARCHAR(30) NOT NULL COMMENT 'deposit, settlement, deposit_return, cancellation_refund',
  `amount` DECIMAL(12,2) NOT NULL,
  `method` VARCHAR(20) NOT NULL COMMENT 'cash, bank_card, transfer',
  `external_reference` VARCHAR(100) NULL DEFAULT NULL,
  `original_payment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `paid_at` DATETIME NOT NULL,
  `operator_id` BIGINT UNSIGNED NOT NULL,
  `remark` VARCHAR(500) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payments_no` (`payment_no`),
  UNIQUE KEY `uk_payments_request_key` (`request_key`),
  KEY `idx_payments_order_paid` (`order_id`, `paid_at`),
  KEY `idx_payments_bill` (`bill_id`),
  KEY `idx_payments_orig` (`original_payment_id`),
  KEY `idx_payments_paid_dir` (`paid_at`, `direction`),
  CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_payments_bill` FOREIGN KEY (`bill_id`) REFERENCES `bills` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_payments_orig` FOREIGN KEY (`original_payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_payments_operator` FOREIGN KEY (`operator_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='收退款流水';

-- 15. 业务操作日志表
CREATE TABLE IF NOT EXISTS `operation_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `operator_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `operator_name` VARCHAR(50) NOT NULL,
  `module` VARCHAR(30) NOT NULL COMMENT 'basic, reservation, service, settlement, auth, portal, profile',
  `action` VARCHAR(50) NOT NULL,
  `target_type` VARCHAR(50) NOT NULL,
  `target_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `request_id` VARCHAR(64) NOT NULL,
  `result` VARCHAR(20) NOT NULL COMMENT 'success, failed',
  `before_data` LONGTEXT NULL DEFAULT NULL,
  `after_data` LONGTEXT NULL DEFAULT NULL,
  `description` VARCHAR(1000) NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_oplogs_target` (`target_type`, `target_id`, `created_at`),
  KEY `idx_oplogs_operator` (`operator_id`, `created_at`),
  KEY `idx_oplogs_request` (`request_id`),
  CONSTRAINT `fk_oplogs_operator` FOREIGN KEY (`operator_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='业务操作日志';

SET FOREIGN_KEY_CHECKS = 1;
