-- ==============================================================================
-- DỰ ÁN: WEBSITE QUẢN LÝ VÀ THEO DÕI TIẾN ĐỘ THỰC TẬP & ĐỒ ÁN SINH VIÊN
-- TỆP CƠ SỞ DỮ LIỆU TỔNG HỢP TOÀN DIỆN (FULL DATABASE INITIALIZATION)
-- Đường dẫn: database/internship_management_full.sql
-- Động cơ lưu trữ: InnoDB | Bộ mã ký tự: utf8mb4 | Đối chiếu: utf8mb4_unicode_ci
-- ==============================================================================
-- MỤC ĐÍCH SỬ DỤNG:
-- 1. Phục vụ khởi tạo toàn diện cấu trúc (DDL) và dữ liệu mẫu (Seed) cho môi trường mới.
-- 2. Sau khi clone dự án, chỉ cần import tệp duy nhất này vào MySQL / phpMyAdmin.
-- 3. Bao gồm đầy đủ các bảng:
--    - roles: Danh mục 6 vai trò người dùng trong hệ thống
--    - users: Tài khoản người dùng và hồ sơ
--    - user_roles: Phân quyền vai trò người dùng (N - N)
--    - internship_periods: Đợt thực tập / đồ án tốt nghiệp
--    - topics: Danh mục đề tài thực tập và đồ án
--    - topic_approvals: Lịch sử xét duyệt / từ chối đề tài
--    - topic_wishes: Đăng ký nguyện vọng đề tài của sinh viên
-- ==============================================================================
-- NGUYÊN TẮC AN TOÀN VÀ IDEMPOTENT:
-- 1. Tuyệt đối KHÔNG chứa DROP DATABASE, DROP TABLE hay TRUNCATE.
-- 2. Chỉ tạo bảng nếu chưa tồn tại (CREATE TABLE IF NOT EXISTS).
-- 3. Chỉ nạp dữ liệu nếu chưa có bản ghi (WHERE NOT EXISTS / INSERT IGNORE).
-- 4. Sử dụng tra cứu động theo mã định danh duy nhất (code / username), không dùng ID cứng.
-- 5. Có thể thực thi nhiều lần mà không gây lỗi trùng lặp và không ghi đè dữ liệu cũ.
-- ==============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;


-- ==============================================================================
-- PHẦN 1: KHỞI TẠO CẤU TRÚC BẢNG (TABLE SCHEMAS & CONSTRAINTS)
-- ==============================================================================

-- 1. BẢNG VAI TRÒ HỆ THỐNG (roles)
CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `name` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Tên định danh vai trò (mã code)',
    `display_name` VARCHAR(100) NOT NULL COMMENT 'Tên hiển thị tiếng Việt',
    `description` VARCHAR(255) NULL COMMENT 'Mô tả phạm vi quyền hạn của vai trò',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Danh mục vai trò người dùng trong hệ thống';

-- 2. BẢNG NGƯỜI DÙNG HỆ THỐNG (users)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `username` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Tên đăng nhập / Mã sinh viên / Mã giảng viên',
    `email` VARCHAR(100) NOT NULL UNIQUE COMMENT 'Email liên hệ chính thức',
    `password` VARCHAR(255) NOT NULL COMMENT 'Mật khẩu đã được mã hóa Bcrypt an toàn',
    `full_name` VARCHAR(100) NOT NULL COMMENT 'Họ và tên đầy đủ',
    `phone` VARCHAR(20) NULL COMMENT 'Số điện thoại liên lạc',
    `avatar_path` VARCHAR(255) NULL COMMENT 'Đường dẫn ảnh đại diện chuẩn hóa',
    `avatar` VARCHAR(255) NULL COMMENT 'Đường dẫn ảnh đại diện (kế thừa cũ)',
    `status` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Trạng thái tài khoản: 1 = Hoạt động, 0 = Bị khóa',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Danh sách tài khoản người dùng hệ thống';

-- 3. BẢNG PHÂN QUYỀN NGƯỜI DÙNG - VAI TRÒ (user_roles)
CREATE TABLE IF NOT EXISTS `user_roles` (
    `user_id` INT UNSIGNED NOT NULL COMMENT 'Khóa ngoại tham chiếu đến users(id)',
    `role_id` INT UNSIGNED NOT NULL COMMENT 'Khóa ngoại tham chiếu đến roles(id)',
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm gán vai trò',
    PRIMARY KEY (`user_id`, `role_id`),
    INDEX `fk_user_roles_role` (`role_id`),
    CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_user_roles_role` FOREIGN KEY (`role_id`)
        REFERENCES `roles` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng liên kết phân quyền đa vai trò cho người dùng';

-- 4. BẢNG ĐỢT THỰC TẬP & ĐỒ ÁN (internship_periods)
CREATE TABLE IF NOT EXISTS `internship_periods` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `code` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Mã đợt định danh duy nhất (vd: HK1-2026-TT, HK2-2026-DA)',
    `name` VARCHAR(150) NOT NULL COMMENT 'Tên hiển thị của đợt thực tập / đồ án',
    `type` ENUM('internship', 'graduation_project') NOT NULL COMMENT 'Loại đợt: internship (Thực tập) hoặc graduation_project (Đồ án tốt nghiệp)',
    `start_date` DATE NOT NULL COMMENT 'Ngày bắt đầu đợt (YYYY-MM-DD)',
    `end_date` DATE NOT NULL COMMENT 'Ngày kết thúc đợt (YYYY-MM-DD)',
    `status` ENUM('draft', 'active', 'closed') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái đợt: draft (Nháp/Chưa mở), active (Đang diễn ra), closed (Đã kết thúc/Đóng)',
    `description` TEXT DEFAULT NULL COMMENT 'Mô tả chi tiết, quy định hoặc thông báo cho đợt',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo bản ghi',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',
    INDEX `idx_internship_periods_status` (`status`),
    INDEX `idx_internship_periods_type` (`type`),
    INDEX `idx_internship_periods_dates` (`start_date`, `end_date`),
    CONSTRAINT `chk_period_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Quản lý danh mục các đợt thực tập và đồ án tốt nghiệp sinh viên';

-- 5. BẢNG ĐỀ TÀI THỰC TẬP & ĐỒ ÁN (topics)
CREATE TABLE IF NOT EXISTS `topics` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `code` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Mã đề tài định danh duy nhất (vd: DT-2026-001)',
    `name` VARCHAR(255) NOT NULL COMMENT 'Tên hiển thị của đề tài',
    `description` TEXT DEFAULT NULL COMMENT 'Mô tả chi tiết nội dung, mục tiêu, yêu cầu công nghệ của đề tài',
    `type` ENUM('internship', 'graduation_project') NOT NULL COMMENT 'Loại đề tài: internship (Thực tập) hoặc graduation_project (Đồ án tốt nghiệp)',
    `period_id` INT UNSIGNED NOT NULL COMMENT 'Khóa ngoại tham chiếu đến đợt thực tập / đồ án (internship_periods.id)',
    `proposer_id` INT UNSIGNED NOT NULL COMMENT 'Khóa ngoại tham chiếu đến người đề xuất đề tài (users.id)',
    `max_students` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Số lượng sinh viên tối đa có thể thực hiện đề tài',
    `status` ENUM('draft', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái đề tài: draft (Bản nháp), pending (Chờ duyệt), approved (Đã duyệt), rejected (Từ chối)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo đề tài',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',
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

-- 6. BẢNG LỊCH SỬ XÉT DUYỆT ĐỀ TÀI (topic_approvals)
CREATE TABLE IF NOT EXISTS `topic_approvals` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `topic_id` INT UNSIGNED NOT NULL COMMENT 'Đề tài được xét duyệt (topics.id)',
    `reviewer_id` INT UNSIGNED NOT NULL COMMENT 'Người xử lý duyệt/từ chối (users.id)',
    `decision` ENUM('approved', 'rejected') NOT NULL COMMENT 'Quyết định: approved (Duyệt) hoặc rejected (Từ chối)',
    `comments` TEXT NULL COMMENT 'Nhận xét hoặc lý do khi từ chối',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm xử lý',
    INDEX `idx_topic_approvals_topic_id` (`topic_id`),
    INDEX `idx_topic_approvals_reviewer_id` (`reviewer_id`),
    INDEX `idx_topic_approvals_decision` (`decision`),
    INDEX `idx_topic_approvals_created_at` (`created_at`),
    CONSTRAINT `fk_topic_approvals_topic` FOREIGN KEY (`topic_id`)
        REFERENCES `topics` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_topic_approvals_reviewer` FOREIGN KEY (`reviewer_id`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Lịch sử xét duyệt đề tài';

-- 7. BẢNG ĐĂNG KÝ NGUYỆN VỌNG ĐỀ TÀI (topic_wishes)
CREATE TABLE IF NOT EXISTS `topic_wishes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `student_id` INT UNSIGNED NOT NULL COMMENT 'Sinh viên đăng ký (users.id)',
    `topic_id` INT UNSIGNED NOT NULL COMMENT 'Đề tài đăng ký (topics.id)',
    `period_id` INT UNSIGNED NOT NULL COMMENT 'Đợt thực tập / đồ án (internship_periods.id)',
    `priority` TINYINT UNSIGNED NOT NULL COMMENT 'Thứ tự ưu tiên nguyện vọng: 1, 2, 3',
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending' COMMENT 'Trạng thái nguyện vọng',
    `note` VARCHAR(255) NULL COMMENT 'Ghi chú của sinh viên',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm đăng ký',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
    UNIQUE KEY `uk_student_period_topic` (`student_id`, `period_id`, `topic_id`),
    UNIQUE KEY `uk_student_period_priority` (`student_id`, `period_id`, `priority`),
    INDEX `idx_topic_wishes_student_id` (`student_id`),
    INDEX `idx_topic_wishes_topic_id` (`topic_id`),
    INDEX `idx_topic_wishes_period_id` (`period_id`),
    INDEX `idx_topic_wishes_priority` (`priority`),
    INDEX `idx_topic_wishes_status` (`status`),
    CONSTRAINT `fk_topic_wishes_student` FOREIGN KEY (`student_id`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_topic_wishes_topic` FOREIGN KEY (`topic_id`)
        REFERENCES `topics` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_topic_wishes_period` FOREIGN KEY (`period_id`)
        REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Đăng ký nguyện vọng đề tài của sinh viên';

-- 8. BẢNG KẾT QUẢ PHÂN CÔNG ĐỀ TÀI VÀ GIẢNG VIÊN (topic_assignments)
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

-- ==============================================================================
-- PHẦN 2: DỮ LIỆU KHỞI TẠO VÀ DỮ LIỆU MẪU (SEED DATA - IDEMPOTENT)
-- ==============================================================================

-- 1. NẠP 5 VAI TRÒ HỆ THỐNG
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

-- Nạp tài khoản mẫu bằng tests/seed_dev.php trước khi nạp dữ liệu trong database/seeds.

-- ==============================================================================
-- CƠ SỞ DỮ LIỆU: QUẢN LÝ MỐC TIẾN ĐỘ, NHẬT KÝ VÀ BÁO CÁO THỰC TẬP
-- Hệ quản trị CSDL: MySQL / MariaDB (InnoDB, UTF-8 MB4)
-- ==============================================================================



-- ------------------------------------------------------------------------------
-- 1. BẢNG `milestones`: Quản lý các mốc tiến độ thực tập / đồ án
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `milestones` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `period_id` INT UNSIGNED NOT NULL COMMENT 'Đợt thực tập / đồ án áp dụng',
    `title` VARCHAR(255) NOT NULL COMMENT 'Tiêu đề mốc tiến độ (vd: Nộp đề cương chi tiết)',
    `description` TEXT NULL COMMENT 'Mô tả chi tiết yêu cầu, tiêu chí hoàn thành',
    `start_date` DATE NOT NULL COMMENT 'Ngày bắt đầu mốc tiến độ',
    `due_date` DATETIME NOT NULL COMMENT 'Hạn chót hoàn thành / nộp báo cáo',
    `order_index` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Thứ tự hiển thị trong đợt',
    `status` ENUM('pending', 'active', 'completed', 'overdue', 'cancelled') NOT NULL DEFAULT 'pending' COMMENT 'Trạng thái mốc',
    `is_mandatory` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1: Bắt buộc, 0: Tùy chọn',
    `created_by` INT UNSIGNED NOT NULL COMMENT 'ID người tạo mốc tiến độ (users.id)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT `fk_milestones_period` FOREIGN KEY (`period_id`)
        REFERENCES `internship_periods` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_milestones_creator` FOREIGN KEY (`created_by`)
        REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,

    INDEX `idx_milestones_period` (`period_id`),
    INDEX `idx_milestones_due_date` (`due_date`),
    INDEX `idx_milestones_status` (`status`),
    INDEX `idx_milestones_period_status` (`period_id`, `status`),
    INDEX `idx_milestones_order` (`period_id`, `order_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng quản lý các mốc tiến độ thực tập / đồ án';

-- ------------------------------------------------------------------------------
-- 2. BẢNG `internship_logs`: Quản lý nhật ký thực tập của sinh viên
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `internship_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `assignment_id` INT UNSIGNED NOT NULL COMMENT 'Phân công chính thức của SV',
    `student_id` INT UNSIGNED NOT NULL COMMENT 'ID sinh viên',
    `period_id` INT UNSIGNED NOT NULL COMMENT 'ID đợt thực tập',
    `week_number` INT UNSIGNED NOT NULL COMMENT 'Tuần thực tập thứ N',
    `log_date` DATE NOT NULL COMMENT 'Ngày ghi nhật ký / kết thúc tuần',
    `work_done` TEXT NOT NULL COMMENT 'Nội dung công việc đã thực hiện trong tuần',
    `difficulties` TEXT NULL COMMENT 'Khó khăn, vướng mắc cần giải quyết',
    `plan_next_week` TEXT NULL COMMENT 'Kế hoạch công việc cho tuần tiếp theo',
    `status` ENUM('draft', 'submitted', 'confirmed', 'rejected') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái nhật ký',
    `supervisor_comment` TEXT NULL COMMENT 'Nhận xét của GVHD hoặc cán bộ DN',
    `confirmed_by` INT UNSIGNED NULL COMMENT 'ID người xác nhận nhật ký',
    `confirmed_at` DATETIME NULL COMMENT 'Thời điểm xác nhận nhật ký',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT `fk_logs_assignment` FOREIGN KEY (`assignment_id`)
        REFERENCES `topic_assignments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_logs_student` FOREIGN KEY (`student_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_logs_period` FOREIGN KEY (`period_id`)
        REFERENCES `internship_periods` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_logs_confirmer` FOREIGN KEY (`confirmed_by`)
        REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,

    UNIQUE KEY `uq_assignment_week` (`assignment_id`, `week_number`),
    INDEX `idx_logs_student` (`student_id`),
    INDEX `idx_logs_period` (`period_id`),
    INDEX `idx_logs_status` (`status`),
    INDEX `idx_logs_date` (`log_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng nhật ký thực tập hàng tuần của sinh viên';

-- ------------------------------------------------------------------------------
-- 3. BẢNG `internship_reports`: Quản lý báo cáo thực tập
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `internship_reports` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `milestone_id` INT UNSIGNED NOT NULL COMMENT 'Mốc tiến độ cần nộp báo cáo',
    `assignment_id` INT UNSIGNED NOT NULL COMMENT 'Bản ghi phân công đề tài của SV',
    `student_id` INT UNSIGNED NOT NULL COMMENT 'ID sinh viên nộp báo cáo',
    `period_id` INT UNSIGNED NOT NULL COMMENT 'ID đợt thực tập',
    `title` VARCHAR(255) NOT NULL COMMENT 'Tiêu đề báo cáo nộp',
    `current_version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Phiên bản nộp hiện tại',
    `status` ENUM('draft', 'submitted', 'reviewing', 'approved', 'rejected', 'resubmit_required') NOT NULL DEFAULT 'submitted' COMMENT 'Trạng thái duyệt báo cáo',
    `grade` DECIMAL(4,2) NULL COMMENT 'Điểm đánh giá (thang 10 nếu có)',
    `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm nộp phiên bản mới nhất',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT `fk_reports_milestone` FOREIGN KEY (`milestone_id`)
        REFERENCES `milestones` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_reports_assignment` FOREIGN KEY (`assignment_id`)
        REFERENCES `topic_assignments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_reports_student` FOREIGN KEY (`student_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_reports_period` FOREIGN KEY (`period_id`)
        REFERENCES `internship_periods` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,

    UNIQUE KEY `uq_student_milestone` (`student_id`, `milestone_id`),
    INDEX `idx_reports_assignment` (`assignment_id`),
    INDEX `idx_reports_milestone` (`milestone_id`),
    INDEX `idx_reports_status` (`status`),
    INDEX `idx_reports_period` (`period_id`),
    INDEX `idx_reports_submitted_at` (`submitted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng quản lý báo cáo thực tập theo mốc tiến độ';

-- ------------------------------------------------------------------------------
-- 4. BẢNG `report_submissions`: Lưu lịch sử các lần nộp và nộp lại báo cáo
-- Không ghi đè mất dữ liệu của lần nộp trước
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `report_submissions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `report_id` INT UNSIGNED NOT NULL COMMENT 'ID báo cáo chính',
    `version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Lần nộp thứ mấy (v1, v2, v3...)',
    `file_name` VARCHAR(255) NOT NULL COMMENT 'Tên file gốc do SV tải lên',
    `file_path` VARCHAR(255) NOT NULL COMMENT 'Đường dẫn lưu file trên máy chủ',
    `file_size` INT UNSIGNED NOT NULL COMMENT 'Dung lượng file tính bằng bytes',
    `file_mime` VARCHAR(100) NOT NULL COMMENT 'Định dạng MIME (vd: application/pdf)',
    `file_ext` VARCHAR(20) NOT NULL COMMENT 'Phần mở rộng file (pdf, doc, docx, zip)',
    `student_note` TEXT NULL COMMENT 'Ghi chú / tóm tắt chỉnh sửa của SV',
    `is_late` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: Nộp muộn sau hạn chót, 0: Nộp đúng hạn',
    `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tải lên lần nộp này',

    CONSTRAINT `fk_submissions_report` FOREIGN KEY (`report_id`)
        REFERENCES `internship_reports` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,

    UNIQUE KEY `uq_report_version` (`report_id`, `version`),
    INDEX `idx_submissions_report` (`report_id`),
    INDEX `idx_submissions_submitted_at` (`submitted_at`),
    INDEX `idx_submissions_is_late` (`is_late`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng lịch sử các lần nộp tệp báo cáo';

-- ------------------------------------------------------------------------------
-- 5. BẢNG `report_reviews`: Lưu nhận xét, kết quả duyệt và yêu cầu chỉnh sửa
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `report_reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `report_id` INT UNSIGNED NOT NULL COMMENT 'ID báo cáo được đánh giá',
    `submission_id` INT UNSIGNED NULL COMMENT 'Lần nộp cụ thể được nhận xét (nếu có)',
    `reviewer_id` INT UNSIGNED NOT NULL COMMENT 'ID người nhận xét (GVHD hoặc cán bộ DN)',
    `decision` ENUM('approved', 'rejected', 'resubmit_required', 'comment_only') NOT NULL DEFAULT 'comment_only' COMMENT 'Quyết định duyệt',
    `comments` TEXT NOT NULL COMMENT 'Nội dung nhận xét, góp ý chi tiết',
    `edit_requirements` TEXT NULL COMMENT 'Yêu cầu sinh viên chỉnh sửa bổ sung (khi resubmit_required)',
    `score` DECIMAL(4,2) NULL COMMENT 'Điểm đánh giá cho lần nộp này (nếu có)',
    `reviewed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm hoàn thành nhận xét',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT `fk_reviews_report` FOREIGN KEY (`report_id`)
        REFERENCES `internship_reports` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_reviews_submission` FOREIGN KEY (`submission_id`)
        REFERENCES `report_submissions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_reviews_reviewer` FOREIGN KEY (`reviewer_id`)
        REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,

    INDEX `idx_reviews_report` (`report_id`),
    INDEX `idx_reviews_submission` (`submission_id`),
    INDEX `idx_reviews_reviewer` (`reviewer_id`),
    INDEX `idx_reviews_decision` (`decision`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng lưu nhận xét, đánh giá và yêu cầu chỉnh sửa báo cáo';



CREATE TABLE IF NOT EXISTS assignment_reviewers (
    assignment_id INT UNSIGNED PRIMARY KEY,
    lecturer_id INT UNSIGNED NOT NULL,
    FOREIGN KEY (assignment_id) REFERENCES topic_assignments(id) ON DELETE CASCADE,
    FOREIGN KEY (lecturer_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Sau khi nhập cấu trúc và vai trò, chạy database/seeds/academic_workflow.php để nạp hồ sơ học tập, mật khẩu băm và PDF.
-- Hướng dẫn: docs/ACADEMIC_WORKFLOW.md. Seed thực thi riêng với tên cơ sở dữ liệu dành cho trình bày.

-- Nhật ký hệ thống, cấu hình hệ thống và khóa đăng nhập tạm thời (database/migrations/upgrade_admin_audit_security.sql).
-- 1. Cấu hình hệ thống dạng khóa - giá trị
CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(64) NOT NULL PRIMARY KEY COMMENT 'Khóa cấu hình',
    `setting_value` VARCHAR(150) NOT NULL COMMENT 'Giá trị đã kiểm tra hợp lệ'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cấu hình hệ thống';

-- 2. Nhật ký hoạt động. Không lưu mật khẩu, token hay tên đăng nhập của lần đăng nhập thất bại.
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `actor_id` BIGINT UNSIGNED NULL COMMENT 'users.id của người thực hiện, NULL nếu chưa xác thực',
    `actor_name` VARCHAR(255) NOT NULL COMMENT 'Tên đăng nhập tại thời điểm ghi',
    `actor_role` VARCHAR(32) NOT NULL COMMENT 'Mã vai trò dùng khi thao tác, guest nếu chưa xác thực',
    `action` VARCHAR(64) NOT NULL COMMENT 'Mã hành động (AuditLog::ACTIONS)',
    `target_type` VARCHAR(32) NOT NULL COMMENT 'Loại đối tượng tác động',
    `target_id` BIGINT UNSIGNED NULL COMMENT 'ID đối tượng nếu có',
    `result` ENUM('success', 'failure') NOT NULL,
    `description` VARCHAR(500) NULL COMMENT 'Mô tả ngắn do hệ thống sinh, không chứa thông tin xác thực',
    `ip_address` VARCHAR(45) NULL COMMENT 'Địa chỉ IP (IPv4/IPv6) của yêu cầu',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_audit_date` (`created_at`, `id`),
    INDEX `idx_audit_actor` (`actor_id`, `created_at`),
    INDEX `idx_audit_action` (`action`, `created_at`),
    INDEX `idx_audit_result` (`result`, `created_at`),
    INDEX `idx_audit_role` (`actor_role`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Nhật ký hoạt động hệ thống';

ALTER TABLE `audit_logs`
    ADD COLUMN IF NOT EXISTS `description` VARCHAR(500) NULL COMMENT 'Mô tả ngắn do hệ thống sinh, không chứa thông tin xác thực' AFTER `result`,
    ADD COLUMN IF NOT EXISTS `ip_address` VARCHAR(45) NULL COMMENT 'Địa chỉ IP (IPv4/IPv6) của yêu cầu' AFTER `description`,
    ADD INDEX IF NOT EXISTS `idx_audit_result` (`result`, `created_at`),
    ADD INDEX IF NOT EXISTS `idx_audit_role` (`actor_role`, `created_at`);

-- 3. Đếm đăng nhập sai để khóa tạm thời. Lưu băm SHA-256 của định danh đã chuẩn hóa,
--    không lưu tên đăng nhập/email gốc. Dòng được đặt lại khi đăng nhập thành công.
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `identifier_hash` CHAR(64) NOT NULL PRIMARY KEY COMMENT 'SHA-256 của tên đăng nhập/email viết thường',
    `failed_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Số lần sai liên tiếp',
    `last_failed_at` DATETIME NULL COMMENT 'Lần sai gần nhất',
    `locked_until` DATETIME NULL COMMENT 'Khóa tạm thời đến thời điểm này',
    INDEX `idx_login_attempts_locked` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Đếm đăng nhập sai và khóa tạm thời';
