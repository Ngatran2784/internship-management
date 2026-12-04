CREATE TABLE IF NOT EXISTS assignment_reviewers (
    assignment_id INT UNSIGNED PRIMARY KEY,
    lecturer_id INT UNSIGNED NOT NULL,
    FOREIGN KEY (assignment_id) REFERENCES topic_assignments(id) ON DELETE CASCADE,
    FOREIGN KEY (lecturer_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
