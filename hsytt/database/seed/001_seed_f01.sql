-- 独立测试库 F01。全部人员为合成样例，登录需运行 setup_http_fixtures.php 设置一次性口令。

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE `room_rate_rules`;

TRUNCATE TABLE `operation_logs`;
TRUNCATE TABLE `payments`;
TRUNCATE TABLE `bills`;
TRUNCATE TABLE `expense_items`;
TRUNCATE TABLE `night_audits`;
TRUNCATE TABLE `service_records`;
TRUNCATE TABLE `guests`;
TRUNCATE TABLE `order_rooms`;
TRUNCATE TABLE `orders`;
TRUNCATE TABLE `customer_accounts`;
TRUNCATE TABLE `guest_profiles`;
TRUNCATE TABLE `members`;
TRUNCATE TABLE `rooms`;
TRUNCATE TABLE `room_types`;
TRUNCATE TABLE `users`;

-- 1. 五类员工账号及停用账号
INSERT INTO `users` (`id`, `username`, `password_hash`, `real_name`, `role`, `phone`, `status`, `created_by`) VALUES
(1, 'test_admin', '!', '孟淮', 'admin', '10000002001', 'active', NULL),
(2, 'test_front_a', '!', '林思远', 'reception', '10000002002', 'active', 1),
(3, 'test_front_b', '!', '沈知夏', 'reception', '10000002003', 'active', 1),
(4, 'test_house', '!', '王敏', 'housekeeping', '10000002004', 'active', 1),
(5, 'test_manager', '!', '顾言', 'manager', '10000002005', 'active', 1),
(6, 'test_disabled', '!', '叶清川', 'reception', '10000002006', 'disabled', 1),
(7, 'test_market', '!', '陆明雪', 'marketing', '10000002007', 'active', 1);

-- 2. 房型
INSERT INTO `room_types` (`id`, `type_code`, `type_name`, `bed_description`, `max_guests`, `base_price`, `default_deposit`, `description`, `status`, `updated_by`) VALUES
(1, 'STD', '标准间', '两张舒适单人床', 2, 300.00, 500.00, '经典雅致标准客房', 'active', 1),
(2, 'DLX', '豪华房', '一张特大双人床 · 观景窗', 2, 400.00, 800.00, '宽敞豪华观景客房', 'active', 1);

-- 3. 客房（F01: 301/302 vacant, 303 cleaning, 401 vacant, 402 maintenance, 501 disabled; 启用房总数=5）
INSERT INTO `rooms` (`id`, `room_no`, `room_type_id`, `floor`, `current_status`, `is_enabled`, `remark`, `updated_by`) VALUES
(1, '301', 1, '3', 'vacant', 1, '3层标准间', 1),
(2, '302', 1, '3', 'vacant', 1, '3层标准间', 1),
(3, '303', 1, '3', 'cleaning', 1, '3层标准间，待清扫', 1),
(4, '401', 2, '4', 'vacant', 1, '4层豪华房', 1),
(5, '402', 2, '4', 'maintenance', 1, '4层豪华房，维修中', 1),
(6, '501', 1, '5', 'vacant', 0, '5层停用测试房', 1);
UPDATE rooms SET care_status='dirty' WHERE current_status='cleaning';

-- 4. 会员（F01: M001 九折启用，M002 停用）
INSERT INTO `members` (`id`, `member_no`, `name`, `phone`, `level_code`, `discount_rate`, `status`, `remark`, `created_by`, `updated_by`) VALUES
(1, 'M001', '程知遥', '10000001001', 'gold', 0.9000, 'active', '金卡会员，房费九折', 1, 1),
(2, 'M002', '温知行', '10000001002', 'silver', 0.9500, 'disabled', '会员卡已停用', 1, 1);

-- 5. 长期宾客档案（D03 演示与测试用）
INSERT INTO `guest_profiles` (`id`, `profile_no`, `name`, `salutation`, `phone`, `birthday`, `vip_level`, `pillow_pref`, `bath_pref`, `beverage_pref`, `diet_pref`, `room_pref`, `birthday_amenities_json`, `history_note`, `created_by`, `updated_by`) VALUES
(1, 'GP-0001', '程知遥', '程女士', '10000001001', '1995-01-13', 'vip', '羽绒软枕 · 2只', '40°C · 玫瑰浴盐', '无糖燕麦拿铁、伯爵茶', '不吃香菜 · 无坚果', '高楼层、远离电梯', '[{"item":"甜点与鲜果","status":"已安排"},{"item":"归庭玩偶兔","status":"待布置"}]', '历史入住体验良好', 2, 2);

-- 6. 客户在线端账号（D01 测试用）
INSERT INTO `customer_accounts` (`id`, `username`, `password_hash`, `display_name`, `phone`, `member_id`, `guest_profile_id`, `status`) VALUES
(1, 'guest_m001', '!', '程知遥', '10000001001', 1, 1, 'active'),
(2, 'guest_plain', '!', '许之南', '10000001003', NULL, NULL, 'active');

-- 7. F01 初始未完成服务工单（303 清扫单、402 维修单）
INSERT INTO `service_records` (`id`, `service_no`, `request_key`, `room_id`, `order_room_id`, `service_type`, `service_scene`, `scheduled_time`, `description`, `priority`, `status`, `assigned_to`, `requested_by`) VALUES
(1, 'SRV-F01-303', 'seed-srv-303', 3, NULL, 'cleaning', 'checkout_cleaning', '09:30', '303 离店待清扫（F01初始工单）', 'normal', 'pending', 4, 2),
(2, 'SRV-F01-402', 'seed-srv-402', 5, NULL, 'maintenance', 'vacant_room', '10:00', '402 空调检修（F01初始维修单）', 'urgent', 'pending', 4, 2);

SET FOREIGN_KEY_CHECKS = 1;
