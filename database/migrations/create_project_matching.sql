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
