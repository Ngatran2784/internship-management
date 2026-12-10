-- Phân công ngoại lệ: Trưởng bộ môn phân công thủ công sinh viên không có nguyện vọng hợp lệ.
-- Mỗi phân công ngoại lệ lưu lý do và người thực hiện; không tạo nguyện vọng thay sinh viên.
-- Chạy sau create_project_matching.sql. Có thể chạy lại nhiều lần (IF NOT EXISTS).
CREATE TABLE IF NOT EXISTS assignment_exceptions (
    assignment_id INT UNSIGNED NOT NULL PRIMARY KEY COMMENT 'Phân công (topic_assignments.id)',
    reason VARCHAR(255) NOT NULL COMMENT 'Lý do phân công ngoại lệ do Trưởng bộ môn ghi',
    created_by INT UNSIGNED NULL COMMENT 'Người thực hiện (users.id)',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_assignment_exceptions_assignment FOREIGN KEY (assignment_id) REFERENCES topic_assignments(id) ON DELETE CASCADE,
    CONSTRAINT fk_assignment_exceptions_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Phân công ngoại lệ ngoài nguyện vọng, có lý do và người thực hiện';
