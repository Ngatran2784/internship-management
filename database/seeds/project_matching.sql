SET NAMES utf8mb4;

-- Chạy trên cơ sở dữ liệu thử sau tests/seed_dev.php. Không tạo sự đồng ý.
SET @project_period = (SELECT id FROM internship_periods WHERE code = 'HK2-2026-DA' AND type = 'graduation_project');
SET @student = (SELECT id FROM users WHERE username = 'sv001');
SET @lecturer = (SELECT id FROM users WHERE username = 'gv001');

INSERT IGNORE INTO project_eligible_students (period_id,student_id)
SELECT @project_period,@student WHERE @project_period IS NOT NULL AND @student IS NOT NULL;
INSERT IGNORE INTO project_supervisor_quotas (period_id,lecturer_id,slots)
SELECT @project_period,@lecturer,2 WHERE @project_period IS NOT NULL AND @lecturer IS NOT NULL;
INSERT IGNORE INTO project_profiles (user_id,kind,fields)
SELECT @lecturer,'lecturer','{"fields":["thuật toán"],"skills":["php"],"research":["tối ưu tổ hợp"]}' WHERE @lecturer IS NOT NULL;
INSERT IGNORE INTO project_profiles (user_id,kind,fields)
SELECT @student,'student','{"fields":["thuật toán"],"skills":["php"],"keywords":["tối ưu"]}' WHERE @student IS NOT NULL;
