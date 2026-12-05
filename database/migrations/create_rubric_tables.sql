-- ==============================================================================
-- MIGRATION S6-01: BỘ RUBRIC, TIÊU CHÍ TRỌNG SỐ VÀ PHIẾU CHẤM ĐIỂM
-- Động cơ lưu trữ: InnoDB | Bộ mã ký tự: utf8mb4 | Đối chiếu: utf8mb4_unicode_ci
-- ==============================================================================
-- NGUYÊN TẮC THIẾT KẾ & AN TOÀN DỮ LIỆU:
-- 1. Tuyệt đối KHÔNG chứa DROP DATABASE, DROP TABLE hay TRUNCATE.
-- 2. Chỉ tạo bảng nếu chưa tồn tại (CREATE TABLE IF NOT EXISTS), an toàn khi chạy lại.
-- 3. Ràng buộc toàn vẹn:
--    - Bộ rubric gắn với đợt (internship_periods.id) và loại phiếu (supervisor/reviewer).
--    - Phiếu chấm gắn với kết quả phân công (topic_assignments.id), tách riêng theo form_type.
--    - Điểm chi tiết gắn với tiêu chí (rubric_criteria.id) với ON DELETE RESTRICT và lưu snapshot
--      trọng số/thang điểm tại thời điểm chấm để đối chiếu điểm cũ.
--    - DECIMAL(4,2) giới hạn thang điểm đến 99.99. Trọng số 100.00 dùng DECIMAL(5,2).
--    - Sau khi có phiếu tham chiếu, thay bộ tiêu chí bằng phiên bản rubric mới.
--      Giữ rubric cũ và các tiêu chí để truy xuất điểm đã lưu.
-- ==============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- 1. Bảng bộ rubric theo đợt và loại phiếu (GVHD / GVPB)
CREATE TABLE IF NOT EXISTS `rubrics` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `period_id` INT UNSIGNED NOT NULL COMMENT 'Đợt thực tập / đồ án áp dụng (internship_periods.id)',
    `form_type` ENUM('supervisor', 'reviewer') NOT NULL COMMENT 'Loại phiếu: supervisor (GVHD), reviewer (GVPB)',
    `name` VARCHAR(255) NOT NULL COMMENT 'Tên bộ rubric',
    `description` TEXT NULL COMMENT 'Mô tả hoặc hướng dẫn áp dụng rubric',
    `max_score` DECIMAL(4,2) NOT NULL DEFAULT 10.00 COMMENT 'Thang điểm tối đa của bộ rubric (mặc định 10.00)',
    `status` ENUM('draft', 'active', 'archived') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái: draft (nháp), active (đang áp dụng), archived (lưu trữ)',
    `created_by` INT UNSIGNED NULL COMMENT 'Người tạo bộ rubric (users.id)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',

    INDEX `idx_rubrics_period_type_status` (`period_id`, `form_type`, `status`),
    CONSTRAINT `chk_rubrics_max_score` CHECK (`max_score` > 0 AND `max_score` <= 100),
    CONSTRAINT `fk_rubrics_period` FOREIGN KEY (`period_id`)
        REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_rubrics_created_by` FOREIGN KEY (`created_by`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bộ rubric chấm điểm theo đợt và loại phiếu GVHD/GVPB';

-- 2. Bảng tiêu chí và trọng số thuộc bộ rubric
CREATE TABLE IF NOT EXISTS `rubric_criteria` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `rubric_id` INT UNSIGNED NOT NULL COMMENT 'Thuộc bộ rubric (rubrics.id)',
    `code` VARCHAR(30) NULL COMMENT 'Mã tiêu chí (vd: TC1, TC2)',
    `title` VARCHAR(255) NOT NULL COMMENT 'Tên tiêu chí đánh giá',
    `description` TEXT NULL COMMENT 'Mô tả chi tiết mức đạt của tiêu chí',
    `weight` DECIMAL(5,2) NOT NULL COMMENT 'Trọng số (%) của tiêu chí (tổng trong 1 rubric active phải = 100.00)',
    `max_score` DECIMAL(4,2) NOT NULL DEFAULT 10.00 COMMENT 'Thang điểm tối đa của tiêu chí (mặc định 10.00)',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Thứ tự hiển thị tiêu chí',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',

    INDEX `idx_rubric_criteria_rubric_order` (`rubric_id`, `sort_order`),
    CONSTRAINT `chk_rubric_criteria_weight` CHECK (`weight` > 0 AND `weight` <= 100),
    CONSTRAINT `chk_rubric_criteria_max_score` CHECK (`max_score` > 0 AND `max_score` <= 100),
    CONSTRAINT `fk_rubric_criteria_rubric` FOREIGN KEY (`rubric_id`)
        REFERENCES `rubrics` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tiêu chí và trọng số của bộ rubric';

-- 3. Bảng phiếu chấm rubric (tách riêng theo assignment_id + form_type)
CREATE TABLE IF NOT EXISTS `rubric_evaluations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `assignment_id` INT UNSIGNED NOT NULL COMMENT 'Kết quả phân công đề tài (topic_assignments.id)',
    `rubric_id` INT UNSIGNED NOT NULL COMMENT 'Bộ rubric đã dùng để chấm (rubrics.id)',
    `form_type` ENUM('supervisor', 'reviewer') NOT NULL COMMENT 'Loại phiếu: supervisor (GVHD), reviewer (GVPB)',
    `evaluator_id` INT UNSIGNED NOT NULL COMMENT 'Giảng viên thực hiện chấm điểm (users.id)',
    `total_score` DECIMAL(4,2) NOT NULL DEFAULT 0.00 COMMENT 'Tổng điểm quy đổi = Σ(điểm tiêu chí * trọng số / 100), làm tròn 2 chữ số',
    `general_comment` TEXT NULL COMMENT 'Nhận xét chung của giảng viên',
    `status` ENUM('draft', 'submitted', 'locked', 'published') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái: draft (nháp), submitted (đã lưu), locked (đã khóa), published (đã công bố)',
    `locked_at` DATETIME NULL COMMENT 'Thời điểm khóa phiếu chấm',
    `locked_by` INT UNSIGNED NULL COMMENT 'Người khóa phiếu chấm (users.id)',
    `published_at` DATETIME NULL COMMENT 'Thời điểm công bố điểm',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo phiếu',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',

    UNIQUE KEY `uk_rubric_eval_assignment_type` (`assignment_id`, `form_type`),
    INDEX `idx_rubric_eval_rubric` (`rubric_id`),
    INDEX `idx_rubric_eval_evaluator` (`evaluator_id`),
    INDEX `idx_rubric_eval_status` (`status`),
    CONSTRAINT `chk_rubric_eval_total_score` CHECK (`total_score` >= 0 AND `total_score` <= 100),
    CONSTRAINT `fk_rubric_eval_assignment` FOREIGN KEY (`assignment_id`)
        REFERENCES `topic_assignments` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_rubric_eval_rubric` FOREIGN KEY (`rubric_id`)
        REFERENCES `rubrics` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_rubric_eval_evaluator` FOREIGN KEY (`evaluator_id`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_rubric_eval_locked_by` FOREIGN KEY (`locked_by`)
        REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Phiếu chấm rubric của GVHD và GVPB theo kết quả phân công';

-- 4. Bảng điểm chi tiết từng tiêu chí trong phiếu chấm
CREATE TABLE IF NOT EXISTS `rubric_evaluation_scores` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'Khóa chính tự tăng',
    `evaluation_id` INT UNSIGNED NOT NULL COMMENT 'Phiếu chấm (rubric_evaluations.id)',
    `criterion_id` INT UNSIGNED NOT NULL COMMENT 'Tiêu chí đánh giá (rubric_criteria.id)',
    `score` DECIMAL(4,2) NOT NULL COMMENT 'Điểm chấm cho tiêu chí (>= 0 và <= max_score)',
    `weight_snapshot` DECIMAL(5,2) NOT NULL COMMENT 'Bản sao trọng số (%) tại thời điểm chấm để đối chiếu điểm cũ',
    `max_score_snapshot` DECIMAL(4,2) NOT NULL DEFAULT 10.00 COMMENT 'Bản sao thang điểm tối đa tại thời điểm chấm',
    `comment` VARCHAR(500) NULL COMMENT 'Nhận xét riêng cho tiêu chí (tùy chọn)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật cuối',

    UNIQUE KEY `uk_eval_score_criterion` (`evaluation_id`, `criterion_id`),
    INDEX `idx_eval_score_criterion` (`criterion_id`),
    CONSTRAINT `chk_eval_score_range` CHECK (`score` >= 0 AND `score` <= 100),
    CONSTRAINT `fk_eval_score_evaluation` FOREIGN KEY (`evaluation_id`)
        REFERENCES `rubric_evaluations` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_eval_score_criterion` FOREIGN KEY (`criterion_id`)
        REFERENCES `rubric_criteria` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Điểm chi tiết từng tiêu chí trong phiếu chấm rubric';
