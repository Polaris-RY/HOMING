-- 核对结论只针对一对档案，保留两边的原始入住资料和会员关联。
CREATE TABLE IF NOT EXISTS profile_reviews (
  profile_id BIGINT UNSIGNED NOT NULL,
  other_id BIGINT UNSIGNED NOT NULL,
  decision ENUM('duplicate','different','pending') NOT NULL,
  reviewed_by BIGINT UNSIGNED NOT NULL,
  reviewed_at DATETIME NOT NULL,
  PRIMARY KEY(profile_id,other_id),
  FOREIGN KEY(profile_id) REFERENCES guest_profiles(id),
  FOREIGN KEY(other_id) REFERENCES guest_profiles(id),
  FOREIGN KEY(reviewed_by) REFERENCES users(id),
  CHECK (profile_id < other_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='宾客档案核对状态';
