-- ==============================================================================
-- MIGRATION: NHẬT KÝ HỆ THỐNG, CẤU HÌNH HỆ THỐNG VÀ KHÓA ĐĂNG NHẬP TẠM THỜI
-- Động cơ lưu trữ: InnoDB | utf8mb4 | Yêu cầu MariaDB >= 10.3 (XAMPP 8.2: MariaDB 10.4)
-- ==============================================================================
-- An toàn và chạy lại được:
-- 1. Không DROP, không TRUNCATE, không xóa hay sửa dữ liệu đang có.
-- 2. Bảng chưa có thì tạo; bảng đã có (từ create_admin_system_tables.sql) thì chỉ
--    bổ sung cột/chỉ mục còn thiếu bằng ADD COLUMN/INDEX IF NOT EXISTS.
-- 3. Thay thế cho create_admin_system_tables.sql trên CSDL mới; chạy sau tệp đó cũng được.
-- ==============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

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
