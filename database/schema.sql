-- ==============================================================================
-- DỰ ÁN: WEBSITE QUẢN LÝ VÀ THEO DÕI TIẾN ĐỘ THỰC TẬP & ĐỒ ÁN SINH VIÊN
-- TÀI LIỆU CẤU TRÚC CƠ SỞ DỮ LIỆU (DATABASE SCHEMA)
-- Động cơ lưu trữ: InnoDB | Bộ mã ký tự: utf8mb4 | Đối chiếu: utf8mb4_unicode_ci
-- ==============================================================================
-- LƯU Ý BẢO MẬT VÀ AN TOÀN DỮ LIỆU:
-- 1. Script này KHÔNG chứa lệnh DROP DATABASE hay TRUNCATE.
-- 2. Chỉ tạo bảng nếu chưa tồn tại (CREATE TABLE IF NOT EXISTS).
-- 3. Script CHƯA được thực thi lên máy chủ MySQL khi chưa có sự phê duyệt của Trưởng nhóm/Người phụ trách.
-- ==============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- 1. BẢNG VAI TRÒ HỆ THỐNG (roles)
-- Chức năng: Lưu trữ danh mục các vai trò trong hệ thống:
--   - admin (Quản trị hệ thống)
--   - department_head (Trưởng bộ môn / Khoa)
--   - lecturer (Giảng viên hướng dẫn / phản biện)
--   - student (Sinh viên)
--   - enterprise (Đại diện doanh nghiệp)
CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Tên định danh vai trò (mã code)',
    `display_name` VARCHAR(100) NOT NULL COMMENT 'Tên hiển thị tiếng Việt',
    `description` VARCHAR(255) NULL COMMENT 'Mô tả phạm vi quyền hạn của vai trò',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Danh mục vai trò người dùng trong hệ thống';

-- 2. BẢNG NGƯỜI DÙNG HỆ THỐNG (users)
-- Chức năng: Lưu trữ thông tin tài khoản đăng nhập và hồ sơ cơ bản của người dùng
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Tên đăng nhập / Mã sinh viên / Mã giảng viên',
    `email` VARCHAR(100) NOT NULL UNIQUE COMMENT 'Email liên hệ chính thức',
    `password` VARCHAR(255) NOT NULL COMMENT 'Mật khẩu đã được mã hóa Bcrypt an toàn',
    `full_name` VARCHAR(100) NOT NULL COMMENT 'Họ và tên đầy đủ',
    `phone` VARCHAR(20) NULL COMMENT 'Số điện thoại liên lạc',
    `avatar` VARCHAR(255) NULL COMMENT 'Đường dẫn ảnh đại diện (kế thừa cũ)',
    `avatar_path` VARCHAR(255) NULL COMMENT 'Đường dẫn ảnh đại diện chuẩn hóa',
    `status` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Trạng thái tài khoản: 1 = Hoạt động, 0 = Bị khóa',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Danh sách tài khoản người dùng hệ thống';

-- 3. BẢNG LIÊN KẾT NGƯỜI DÙNG - VAI TRÒ (user_roles)
-- Chức năng: Thiết lập quan hệ nhiều - nhiều (N - N) giữa người dùng và vai trò.
-- Một người có thể đồng thời giữ nhiều vai trò (ví dụ: Giảng viên kiêm Trưởng bộ môn).
CREATE TABLE IF NOT EXISTS `user_roles` (
    `user_id` INT UNSIGNED NOT NULL COMMENT 'Khóa ngoại tham chiếu đến users(id)',
    `role_id` INT UNSIGNED NOT NULL COMMENT 'Khóa ngoại tham chiếu đến roles(id)',
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm gán vai trò',
    PRIMARY KEY (`user_id`, `role_id`),
    CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_user_roles_role` FOREIGN KEY (`role_id`)
        REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng liên kết phân quyền đa vai trò cho người dùng';

-- 4. BẢNG QUẢN LÝ ĐỢT THỰC TẬP VÀ ĐỒ ÁN (internship_periods)
-- Chức năng: Lưu trữ danh mục các đợt thực tập và đợt đồ án tốt nghiệp
CREATE TABLE IF NOT EXISTS `internship_periods` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `code` VARCHAR(50) NOT NULL COMMENT 'Mã đợt định danh duy nhất (vd: HK1-2026-TT, HK2-2026-DA)',
    `name` VARCHAR(150) NOT NULL COMMENT 'Tên hiển thị của đợt thực tập / đồ án',
    `type` ENUM('internship', 'graduation_project') NOT NULL COMMENT 'Loại đợt: internship (Thực tập) hoặc graduation_project (Đồ án tốt nghiệp)',
    `start_date` DATE NOT NULL COMMENT 'Ngày bắt đầu đợt (YYYY-MM-DD)',
    `end_date` DATE NOT NULL COMMENT 'Ngày kết thúc đợt (YYYY-MM-DD)',
    `status` ENUM('draft', 'active', 'closed') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái đợt: draft (Nháp/Chưa mở), active (Đang diễn ra), closed (Đã kết thúc/Đóng)',
    `description` TEXT NULL COMMENT 'Mô tả chi tiết, quy định hoặc thông báo cho đợt',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo bản ghi',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',
    UNIQUE KEY `uk_internship_periods_code` (`code`),
    INDEX `idx_internship_periods_status` (`status`),
    INDEX `idx_internship_periods_type` (`type`),
    INDEX `idx_internship_periods_dates` (`start_date`, `end_date`),
    CONSTRAINT `chk_period_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Quản lý danh mục các đợt thực tập và đồ án tốt nghiệp sinh viên';

-- 5. BẢNG QUẢN LÝ ĐỀ TÀI THỰC TẬP VÀ ĐỒ ÁN (topics)
-- Chức năng: Lưu trữ danh mục đề tài do Giảng viên, Bộ môn, Doanh nghiệp hoặc Sinh viên đề xuất
CREATE TABLE IF NOT EXISTS `topics` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `code` VARCHAR(50) NOT NULL COMMENT 'Mã đề tài định danh duy nhất (vd: DT-2026-001, DA-2026-002)',
    `name` VARCHAR(255) NOT NULL COMMENT 'Tên hiển thị của đề tài',
    `description` TEXT NULL COMMENT 'Mô tả chi tiết nội dung, mục tiêu, yêu cầu công nghệ của đề tài',
    `type` ENUM('internship', 'graduation_project') NOT NULL COMMENT 'Loại đề tài: Thực tập hoặc Đồ án tốt nghiệp',
    `period_id` INT UNSIGNED NOT NULL COMMENT 'Khóa ngoại tham chiếu đến đợt (internship_periods.id)',
    `proposer_id` INT UNSIGNED NOT NULL COMMENT 'Khóa ngoại tham chiếu đến người đề xuất (users.id)',
    `max_students` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Số lượng sinh viên tối đa có thể tham gia',
    `status` ENUM('draft', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái đề tài',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo đề tài',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',

    UNIQUE KEY `uk_topics_code` (`code`),
    INDEX `idx_topics_period_id` (`period_id`),
    INDEX `idx_topics_proposer_id` (`proposer_id`),
    INDEX `idx_topics_status` (`status`),
    INDEX `idx_topics_type` (`type`),
    INDEX `idx_topics_created_at` (`created_at`),

    CONSTRAINT `fk_topics_period` FOREIGN KEY (`period_id`)
        REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_topics_proposer` FOREIGN KEY (`proposer_id`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Quản lý danh mục các đề tài thực tập và đồ án tốt nghiệp sinh viên';

-- ==============================================================================
-- ĐỊNH HƯỚNG CÁC PHÂN HỆ TIẾP THEO:
-- - student_profiles (Thông tin chi tiết sinh viên: lớp, ngành, GPA, CV)
-- - lecturer_profiles (Thông tin giảng viên: chuyên môn, hướng nghiên cứu, quota)
-- - enterprise_profiles (Thông tin doanh nghiệp: địa chỉ, lĩnh vực, liên hệ)
-- - topic_wishes (Nguyện vọng đăng ký và xếp hạng đề tài của sinh viên)
-- - matchings (Kết quả ghép cặp sinh viên - đề tài qua thuật toán Gale-Shapley/Hungaria)
-- - milestones & progress_reports (Kế hoạch công việc, nhật ký thực tập, báo cáo đợt)
-- - rubrics & evaluations (Thư viện tiêu chí rubric và bảng chấm điểm)
-- ==============================================================================

INSERT INTO `roles` (`name`, `display_name`, `description`, `created_at`, `updated_at`)
SELECT 'admin', 'Quản trị viên', 'Toàn quyền cấu hình và quản trị hệ thống', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'admin');

INSERT INTO `roles` (`name`, `display_name`, `description`, `created_at`, `updated_at`)
SELECT 'department_head', 'Trưởng bộ môn', 'Xét duyệt đề tài, phê duyệt hội đồng đánh giá', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'department_head');

INSERT INTO `roles` (`name`, `display_name`, `description`, `created_at`, `updated_at`)
SELECT 'lecturer', 'Giảng viên', 'Đề xuất đề tài, hướng dẫn và chấm điểm sinh viên thực tập', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'lecturer');

INSERT INTO `roles` (`name`, `display_name`, `description`, `created_at`, `updated_at`)
SELECT 'student', 'Sinh viên', 'Đăng ký nguyện vọng đề tài, nộp báo cáo và nhật ký thực tập', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'student');

INSERT INTO `roles` (`name`, `display_name`, `description`, `created_at`, `updated_at`)
SELECT 'enterprise', 'Đại diện doanh nghiệp', 'Cán bộ hướng dẫn và tiếp nhận thực tập tại doanh nghiệp', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'enterprise');

CREATE TABLE IF NOT EXISTS `topic_assignments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `period_id` INT UNSIGNED NOT NULL COMMENT 'Đợt thực tập / đồ án (internship_periods.id)',
    `student_id` INT UNSIGNED NOT NULL COMMENT 'Sinh viên được phân công (users.id)',
    `topic_id` INT UNSIGNED NOT NULL COMMENT 'Đề tài được phân công (topics.id)',
    `lecturer_id` INT UNSIGNED NOT NULL COMMENT 'Giảng viên hướng dẫn (users.id)',
    `matched_wish_priority` TINYINT UNSIGNED NULL COMMENT 'Thứ tự nguyện vọng trúng tuyển: 1, 2, 3 hoặc NULL nếu phân công chỉ định/thủ công',
    `assignment_method` ENUM('auto', 'manual') NOT NULL DEFAULT 'auto' COMMENT 'Phương thức phân công: auto (thuật toán tự động), manual (cán bộ phân công thủ công)',
    `status` ENUM('draft', 'published', 'cancelled') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái phân công: draft (dự thảo), published (đã công bố), cancelled (hủy)',
    `assigned_by` INT UNSIGNED NULL COMMENT 'Người thực hiện / duyệt phân công (users.id, NULL nếu tự động)',
    `notes` VARCHAR(255) NULL COMMENT 'Ghi chú phân công / lý do điều chỉnh',
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm phân công',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',
    UNIQUE KEY `uk_period_student` (`period_id`, `student_id`),
    INDEX `idx_topic_assignments_period` (`period_id`),
    INDEX `idx_topic_assignments_student` (`student_id`),
    INDEX `idx_topic_assignments_topic` (`topic_id`),
    INDEX `idx_topic_assignments_lecturer` (`lecturer_id`),
    INDEX `idx_topic_assignments_status` (`status`),
    INDEX `idx_topic_assignments_method` (`assignment_method`),
    INDEX `idx_topic_assignments_priority` (`matched_wish_priority`),
    CONSTRAINT `fk_topic_assignments_period` FOREIGN KEY (`period_id`)
        REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_topic_assignments_student` FOREIGN KEY (`student_id`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_topic_assignments_topic` FOREIGN KEY (`topic_id`)
        REFERENCES `topics` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_topic_assignments_lecturer` FOREIGN KEY (`lecturer_id`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_topic_assignments_assigned_by` FOREIGN KEY (`assigned_by`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Kết quả phân công đề tài và giảng viên hướng dẫn';

-- Cấu hình và quy trình phân công riêng của đợt đồ án tốt nghiệp.
CREATE TABLE IF NOT EXISTS project_profiles (
    user_id INT UNSIGNED NOT NULL,
    kind ENUM('student','lecturer') NOT NULL,
    fields JSON NOT NULL,
    PRIMARY KEY (user_id, kind),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_eligible_students (
    period_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (period_id, student_id),
    FOREIGN KEY (period_id) REFERENCES internship_periods(id) ON DELETE RESTRICT,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_supervisor_quotas (
    period_id INT UNSIGNED NOT NULL,
    lecturer_id INT UNSIGNED NOT NULL,
    slots SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (period_id, lecturer_id),
    FOREIGN KEY (period_id) REFERENCES internship_periods(id) ON DELETE RESTRICT,
    FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_quota_requests (
    period_id INT UNSIGNED NOT NULL,
    lecturer_id INT UNSIGNED NOT NULL,
    requested_slots SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (period_id, lecturer_id),
    FOREIGN KEY (period_id) REFERENCES internship_periods(id) ON DELETE RESTRICT,
    FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_topic_details (
    topic_id INT UNSIGNED PRIMARY KEY,
    supervisor_id INT UNSIGNED NOT NULL,
    fields JSON NOT NULL,
    FOREIGN KEY (topic_id) REFERENCES topics(id) ON DELETE RESTRICT,
    FOREIGN KEY (supervisor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_fallbacks (
    period_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    topic_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (period_id, student_id, topic_id),
    FOREIGN KEY (period_id) REFERENCES internship_periods(id) ON DELETE RESTRICT,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (topic_id) REFERENCES topics(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_preferences (
    topic_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    lecturer_id INT UNSIGNED NOT NULL,
    decision ENUM('accepted','low','rejected','confirmed') NOT NULL,
    preference_rank SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    reason VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (topic_id, student_id),
    FOREIGN KEY (topic_id) REFERENCES topics(id) ON DELETE RESTRICT,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_assignment_locks (
    assignment_id INT UNSIGNED PRIMARY KEY,
    FOREIGN KEY (assignment_id) REFERENCES topic_assignments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_matching_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    period_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    snapshot_hash CHAR(64) NOT NULL,
    result JSON NOT NULL,
    state ENUM('preview','approved','published') NOT NULL DEFAULT 'preview',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (period_id) REFERENCES internship_periods(id) ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX (period_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nhật ký và cấu hình quản trị
CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(64) PRIMARY KEY,
    setting_value VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id BIGINT UNSIGNED NULL,
    actor_name VARCHAR(255) NOT NULL,
    actor_role VARCHAR(32) NOT NULL,
    action VARCHAR(64) NOT NULL,
    target_type VARCHAR(32) NOT NULL,
    target_id BIGINT UNSIGNED NULL,
    result ENUM('success', 'failure') NOT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_audit_date (created_at, id),
    INDEX idx_audit_actor (actor_id, created_at),
    INDEX idx_audit_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
