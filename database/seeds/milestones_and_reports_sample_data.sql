-- Nạp sau tests/seed_dev.php và database/seeds/topics.sql trên cơ sở dữ liệu thử.
SET NAMES utf8mb4;

SET @demo_period = (SELECT id FROM internship_periods WHERE code = 'HK1-2026-TT');
SET @demo_project = (SELECT id FROM internship_periods WHERE code = 'HK2-2026-DA');
SET @demo_admin = (SELECT id FROM users WHERE username = 'admin');
SET @demo_head = (SELECT id FROM users WHERE username = 'tbm001');
SET @demo_lecturer = (SELECT id FROM users WHERE username = 'gv001');
SET @demo_student = (SELECT id FROM users WHERE username = 'sv001');
SET @demo_topic = (SELECT id FROM topics WHERE period_id = @demo_period AND status = 'approved' ORDER BY id LIMIT 1);

INSERT INTO milestones (period_id, title, start_date, due_date, order_index, status, is_mandatory, created_by)
SELECT p.id, fixture.title, DATE_ADD(p.start_date, INTERVAL fixture.start_day DAY),
       DATE_ADD(p.start_date, INTERVAL fixture.end_day DAY), fixture.ordinal, fixture.status, 1, @demo_admin
FROM internship_periods p
JOIN (
    SELECT 1 AS ordinal, 0 AS start_day, 14 AS end_day, 'Nộp đề cương thực tập' AS title, 'completed' AS status
    UNION ALL SELECT 2, 15, 54, 'Báo cáo tiến độ giữa kỳ', 'completed'
    UNION ALL SELECT 3, 55, 80, 'Nộp bản thảo báo cáo', 'active'
    UNION ALL SELECT 4, 81, 106, 'Nộp báo cáo chính thức', 'active'
) fixture ON p.id = @demo_period
WHERE @demo_admin IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM milestones m WHERE m.period_id = p.id AND m.title = fixture.title);

INSERT INTO milestones (period_id, title, start_date, due_date, order_index, status, is_mandatory, created_by)
SELECT p.id, fixture.title, DATE_ADD(p.start_date, INTERVAL fixture.start_day DAY),
       DATE_ADD(p.start_date, INTERVAL fixture.end_day DAY), fixture.ordinal, 'pending', 1, @demo_admin
FROM internship_periods p
JOIN (
    SELECT 1 AS ordinal, 0 AS start_day, 26 AS end_day, 'Đăng ký đề cương đồ án' AS title
    UNION ALL SELECT 2, 27, 69, 'Báo cáo tiến độ đồ án'
    UNION ALL SELECT 3, 70, 105, 'Trình diễn sản phẩm'
    UNION ALL SELECT 4, 106, 125, 'Nộp báo cáo đồ án'
) fixture ON p.id = @demo_project
WHERE @demo_admin IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM milestones m WHERE m.period_id = p.id AND m.title = fixture.title);

INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, assignment_method, status, assigned_by)
SELECT @demo_period, @demo_student, @demo_topic, @demo_lecturer, 'manual', 'published', @demo_head
WHERE @demo_topic IS NOT NULL AND @demo_student IS NOT NULL AND @demo_lecturer IS NOT NULL AND @demo_head IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM topic_assignments WHERE period_id = @demo_period AND student_id = @demo_student);

INSERT INTO internship_logs (assignment_id, student_id, period_id, week_number, log_date, work_done, status)
SELECT a.id, a.student_id, a.period_id, 1, p.start_date, 'Hoàn thành kế hoạch công việc tuần đầu.', 'submitted'
FROM topic_assignments a JOIN internship_periods p ON p.id = a.period_id
WHERE a.period_id = @demo_period AND a.student_id = @demo_student AND a.topic_id = @demo_topic
  AND NOT EXISTS (SELECT 1 FROM internship_logs l WHERE l.assignment_id = a.id AND l.week_number = 1);
