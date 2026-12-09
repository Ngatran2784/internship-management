-- ==============================================================================
-- MIGRATION: DOANH NGHIỆP, ĐẠI DIỆN, VỊ TRÍ THỰC TẬP VÀ TIẾP NHẬN SINH VIÊN
-- Động cơ lưu trữ: InnoDB | Bộ mã ký tự: utf8mb4 | Đối chiếu: utf8mb4_unicode_ci
-- Phụ thuộc: users, internship_periods, topics, topic_assignments
-- ==============================================================================
-- NGUYÊN TẮC:
-- 1. Không DROP, không TRUNCATE, không sửa bảng đang có. Chạy lại an toàn nhờ
--    CREATE TABLE IF NOT EXISTS.
-- 2. Đề tài (topics) là nội dung học thuật được duyệt và phân công qua luồng
--    nguyện vọng/phân công. Vị trí thực tập (internship_positions) là chỗ tiếp nhận
--    do doanh nghiệp đưa ra theo đợt, có yêu cầu và chỉ tiêu. Một vị trí có thể
--    gắn tối đa một đề tài thực tập (topic_id duy nhất, có thể NULL).
-- 3. Tiếp nhận sinh viên (position_placements) gắn phân công hiện có
--    (topic_assignments.id) với vị trí. Mỗi phân công có tối đa một bản ghi
--    'active' nhờ cột sinh active_assignment_key + UNIQUE. Bản ghi cũ được giữ
--    lại với trạng thái completed/withdrawn/cancelled để lưu lịch sử.
-- 4. Mọi khóa ngoại tới dữ liệu nghiệp vụ dùng ON DELETE RESTRICT: không xóa cứng
--    doanh nghiệp, vị trí hay phân công đã có lịch sử. Ngừng hoạt động bằng
--    trạng thái 'inactive'.
-- 5. Cột gốc của cột sinh STORED dùng ON UPDATE RESTRICT để tương thích MySQL 8.
-- ==============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- 1. Hồ sơ doanh nghiệp
CREATE TABLE IF NOT EXISTS `enterprises` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `code` VARCHAR(50) NOT NULL COMMENT 'Mã doanh nghiệp duy nhất (vd: DN-FPT)',
    `name` VARCHAR(255) NOT NULL COMMENT 'Tên doanh nghiệp',
    `tax_code` VARCHAR(20) NULL COMMENT 'Mã số thuế (duy nhất nếu có)',
    `industry` VARCHAR(150) NULL COMMENT 'Lĩnh vực hoạt động',
    `address` VARCHAR(255) NULL COMMENT 'Địa chỉ trụ sở / nơi thực tập chính',
    `website` VARCHAR(255) NULL COMMENT 'Website',
    `contact_email` VARCHAR(100) NULL COMMENT 'Email liên hệ chung',
    `contact_phone` VARCHAR(20) NULL COMMENT 'Số điện thoại liên hệ chung',
    `description` TEXT NULL COMMENT 'Giới thiệu doanh nghiệp',
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active' COMMENT 'active: đang hợp tác, inactive: ngừng hợp tác',
    `created_by` INT UNSIGNED NULL COMMENT 'Người tạo hồ sơ (users.id)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY `uk_enterprises_code` (`code`),
    UNIQUE KEY `uk_enterprises_tax_code` (`tax_code`),
    INDEX `idx_enterprises_status` (`status`),
    INDEX `idx_enterprises_name` (`name`),
    CONSTRAINT `fk_enterprises_created_by` FOREIGN KEY (`created_by`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Hồ sơ doanh nghiệp tiếp nhận thực tập';

-- 2. Liên kết tài khoản đại diện (vai trò enterprise) với doanh nghiệp
CREATE TABLE IF NOT EXISTS `enterprise_representatives` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `enterprise_id` INT UNSIGNED NOT NULL COMMENT 'Doanh nghiệp (enterprises.id)',
    `user_id` INT UNSIGNED NOT NULL COMMENT 'Tài khoản đại diện có vai trò enterprise (users.id)',
    `job_title` VARCHAR(150) NULL COMMENT 'Chức danh tại doanh nghiệp',
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: đầu mối chính',
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active' COMMENT 'Trạng thái liên kết',
    `active_user_key` INT UNSIGNED AS (IF(`status` = 'active', `user_id`, NULL)) STORED
        COMMENT 'Cột sinh: mỗi tài khoản chỉ đại diện tối đa một doanh nghiệp đang hoạt động',
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Bắt đầu đại diện',
    `ended_at` DATETIME NULL COMMENT 'Kết thúc đại diện',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY `uk_enterprise_rep_pair` (`enterprise_id`, `user_id`),
    UNIQUE KEY `uk_enterprise_rep_active_user` (`active_user_key`),
    INDEX `idx_enterprise_rep_user` (`user_id`),
    INDEX `idx_enterprise_rep_status` (`enterprise_id`, `status`),
    CONSTRAINT `fk_enterprise_rep_enterprise` FOREIGN KEY (`enterprise_id`)
        REFERENCES `enterprises` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_enterprise_rep_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Đại diện doanh nghiệp liên kết với tài khoản hệ thống';

-- 3. Vị trí thực tập theo doanh nghiệp và đợt
CREATE TABLE IF NOT EXISTS `internship_positions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `enterprise_id` INT UNSIGNED NOT NULL COMMENT 'Doanh nghiệp đưa ra vị trí (enterprises.id)',
    `period_id` INT UNSIGNED NOT NULL COMMENT 'Đợt thực tập (internship_periods.id, loại internship)',
    `topic_id` INT UNSIGNED NULL COMMENT 'Đề tài thực tập gắn với vị trí (topics.id), tối đa một vị trí mỗi đề tài',
    `code` VARCHAR(50) NOT NULL COMMENT 'Mã vị trí, duy nhất trong đợt',
    `title` VARCHAR(255) NOT NULL COMMENT 'Tên vị trí (vd: Thực tập sinh Backend PHP)',
    `description` TEXT NULL COMMENT 'Mô tả công việc',
    `requirements` TEXT NULL COMMENT 'Yêu cầu kỹ năng, kiến thức',
    `work_location` VARCHAR(255) NULL COMMENT 'Địa điểm làm việc',
    `work_mode` ENUM('onsite', 'remote', 'hybrid') NOT NULL DEFAULT 'onsite' COMMENT 'Hình thức làm việc',
    `capacity` SMALLINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Chỉ tiêu tiếp nhận (>= 1)',
    `mentor_user_id` INT UNSIGNED NULL COMMENT 'Người hướng dẫn tại doanh nghiệp (users.id, là đại diện của doanh nghiệp)',
    `status` ENUM('draft', 'open', 'closed', 'inactive') NOT NULL DEFAULT 'draft'
        COMMENT 'draft: nháp, open: đang tiếp nhận, closed: ngừng nhận thêm, inactive: ngừng hoạt động (chỉ lưu lịch sử)',
    `opened_at` DATETIME NULL COMMENT 'Lần mở tiếp nhận gần nhất',
    `closed_at` DATETIME NULL COMMENT 'Lần đóng / ngừng gần nhất',
    `created_by` INT UNSIGNED NULL COMMENT 'Người tạo (users.id)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY `uk_positions_period_code` (`period_id`, `code`),
    UNIQUE KEY `uk_positions_topic` (`topic_id`),
    INDEX `idx_positions_enterprise_status` (`enterprise_id`, `status`),
    INDEX `idx_positions_period_status` (`period_id`, `status`),
    INDEX `idx_positions_mentor` (`mentor_user_id`),
    CONSTRAINT `chk_positions_capacity` CHECK (`capacity` >= 1 AND `capacity` <= 500),
    CONSTRAINT `fk_positions_enterprise` FOREIGN KEY (`enterprise_id`)
        REFERENCES `enterprises` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_positions_period` FOREIGN KEY (`period_id`)
        REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_positions_topic` FOREIGN KEY (`topic_id`)
        REFERENCES `topics` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_positions_mentor` FOREIGN KEY (`mentor_user_id`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT `fk_positions_created_by` FOREIGN KEY (`created_by`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Vị trí thực tập doanh nghiệp theo đợt, có chỉ tiêu tiếp nhận';

-- 4. Sinh viên được tiếp nhận vào vị trí (gắn kết quả phân công hiện có)
CREATE TABLE IF NOT EXISTS `position_placements` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `position_id` INT UNSIGNED NOT NULL COMMENT 'Vị trí thực tập (internship_positions.id)',
    `assignment_id` INT UNSIGNED NOT NULL COMMENT 'Kết quả phân công của sinh viên (topic_assignments.id)',
    `status` ENUM('active', 'completed', 'withdrawn', 'cancelled') NOT NULL DEFAULT 'active'
        COMMENT 'active: đang thực tập, completed: hoàn thành, withdrawn: rút/chuyển vị trí, cancelled: hủy do nhập sai',
    `active_assignment_key` INT UNSIGNED AS (IF(`status` = 'active', `assignment_id`, NULL)) STORED
        COMMENT 'Cột sinh: mỗi phân công có tối đa một vị trí đang hoạt động',
    `note` VARCHAR(255) NULL COMMENT 'Ghi chú khi tiếp nhận',
    `end_reason` VARCHAR(255) NULL COMMENT 'Lý do kết thúc / rút / hủy',
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tiếp nhận',
    `ended_at` DATETIME NULL COMMENT 'Thời điểm kết thúc',
    `created_by` INT UNSIGNED NULL COMMENT 'Người tiếp nhận (users.id)',
    `ended_by` INT UNSIGNED NULL COMMENT 'Người kết thúc (users.id)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY `uk_placements_active_assignment` (`active_assignment_key`),
    INDEX `idx_placements_position_status` (`position_id`, `status`),
    INDEX `idx_placements_assignment` (`assignment_id`),
    CONSTRAINT `chk_placements_dates` CHECK (`ended_at` IS NULL OR `ended_at` >= `started_at`),
    CONSTRAINT `fk_placements_position` FOREIGN KEY (`position_id`)
        REFERENCES `internship_positions` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_placements_assignment` FOREIGN KEY (`assignment_id`)
        REFERENCES `topic_assignments` (`id`) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT `fk_placements_created_by` FOREIGN KEY (`created_by`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT `fk_placements_ended_by` FOREIGN KEY (`ended_by`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Lịch sử tiếp nhận sinh viên vào vị trí thực tập';
