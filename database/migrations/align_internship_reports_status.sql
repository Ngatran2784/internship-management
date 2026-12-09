-- ==============================================================================
-- MIGRATION: ĐỒNG BỘ TRẠNG THÁI BÁO CÁO VỚI MÃ NGUỒN
-- Động cơ lưu trữ: InnoDB | Bộ mã ký tự: utf8mb4 | Đối chiếu: utf8mb4_unicode_ci
-- ==============================================================================
-- Bối cảnh: CSDL cài từ bản cũ khai báo internship_reports.status với giá trị
-- 'reviewed', mặc định 'draft' và submitted_at cho phép NULL. Mã nguồn
-- (InternshipReport::STATUS_REVIEWING, ReportReview khi nhận xét "comment_only")
-- ghi giá trị 'reviewing'. Trên bản cũ, giá trị này không hợp lệ nên báo cáo
-- đang được nhận xét bị lưu sai trạng thái.
--
-- An toàn dữ liệu:
-- 1. Không DROP, không TRUNCATE, không xóa dòng.
-- 2. Dừng (SIGNAL) nếu còn dòng 'reviewed' hoặc submitted_at NULL, để người vận
--    hành quyết định cách chuyển đổi thay vì để MODIFY làm mất giá trị.
-- 3. ALTER đưa cột về đúng định nghĩa trong create_milestones_and_reports_tables.sql;
--    chạy lại trên CSDL đã đúng định nghĩa không thay đổi dữ liệu.
-- ==============================================================================

SET NAMES utf8mb4;

DELIMITER //
DROP PROCEDURE IF EXISTS `tmp_align_internship_reports_status` //
CREATE PROCEDURE `tmp_align_internship_reports_status`()
BEGIN
    IF EXISTS (SELECT 1 FROM `internship_reports` WHERE `status` = 'reviewed') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Con bao cao o trang thai reviewed, can chuyen doi truoc khi chay migration.';
    END IF;
    IF EXISTS (SELECT 1 FROM `internship_reports` WHERE `submitted_at` IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Con bao cao chua co submitted_at, can bo sung truoc khi chay migration.';
    END IF;

    ALTER TABLE `internship_reports`
        MODIFY `status` ENUM('draft', 'submitted', 'reviewing', 'approved', 'rejected', 'resubmit_required')
            NOT NULL DEFAULT 'submitted' COMMENT 'Trạng thái duyệt báo cáo',
        MODIFY `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm nộp phiên bản mới nhất';
END //
DELIMITER ;

CALL `tmp_align_internship_reports_status`();
DROP PROCEDURE IF EXISTS `tmp_align_internship_reports_status`;
