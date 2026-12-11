-- Đề xuất số sinh viên theo từng đề tài đồ án do giảng viên hướng dẫn gửi.
-- Chỉ là ĐỀ XUẤT: không thay đổi topics.max_students, không thay đổi chỉ tiêu chính thức
-- (project_supervisor_quotas) và không được thuật toán phân công đọc. Trưởng bộ môn xem để quyết định.
-- Không chuyển/phân bổ lại dữ liệu đề xuất tổng cũ (project_quota_requests giữ nguyên).
-- Chạy sau create_project_matching.sql. Có thể chạy lại nhiều lần (IF NOT EXISTS).
CREATE TABLE IF NOT EXISTS project_topic_slot_requests (
    period_id INT UNSIGNED NOT NULL COMMENT 'Đợt đồ án (internship_periods.id)',
    topic_id INT UNSIGNED NOT NULL COMMENT 'Đề tài (topics.id)',
    lecturer_id INT UNSIGNED NOT NULL COMMENT 'Giảng viên hướng dẫn gửi đề xuất (users.id)',
    requested_slots SMALLINT UNSIGNED NOT NULL COMMENT 'Số sinh viên đề xuất cho đề tài',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (period_id, topic_id),
    KEY idx_topic_slot_requests_lecturer (lecturer_id),
    CONSTRAINT fk_topic_slot_requests_period FOREIGN KEY (period_id) REFERENCES internship_periods(id),
    CONSTRAINT fk_topic_slot_requests_topic FOREIGN KEY (topic_id) REFERENCES topics(id) ON DELETE CASCADE,
    CONSTRAINT fk_topic_slot_requests_lecturer FOREIGN KEY (lecturer_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Đề xuất số sinh viên theo đề tài đồ án (chưa chính thức)';
