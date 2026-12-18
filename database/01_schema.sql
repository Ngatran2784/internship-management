-- ==============================================================================
-- HỆ THỐNG QUẢN LÝ THỰC TẬP VÀ ĐỒ ÁN SINH VIÊN — CẤU TRÚC CƠ SỞ DỮ LIỆU
-- Tệp cài đặt 1/2. Nạp tệp này trước, sau đó nạp database/02_seed_data.sql.
-- MariaDB 10.4+ / MySQL 8 · InnoDB · utf8mb4_unicode_ci · 35 bảng
-- Chỉ chứa cấu trúc: khóa chính, khóa ngoại, ràng buộc UNIQUE/CHECK, chỉ mục, giá trị mặc định.
-- Không có DROP/TRUNCATE; CREATE TABLE IF NOT EXISTS nên nạp lại không làm mất dữ liệu.
-- Nhóm bảng: tài khoản (roles, users, user_roles) · đợt/đề tài/nguyện vọng/phân công · mốc, nhật ký, báo cáo ·
-- đồ án (project_*) · Rubric · doanh nghiệp/vị trí · hệ thống (system_settings, audit_logs, login_attempts).
-- ==============================================================================

SET NAMES utf8mb4;

-- Bảng `users`
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL COMMENT 'Tên đăng nhập / Mã sinh viên / Mã giảng viên',
  `email` varchar(100) NOT NULL COMMENT 'Email liên hệ chính thức',
  `password` varchar(255) NOT NULL COMMENT 'Mật khẩu đã được mã hóa Bcrypt an toàn',
  `full_name` varchar(100) NOT NULL COMMENT 'Họ và tên đầy đủ',
  `phone` varchar(20) DEFAULT NULL COMMENT 'Số điện thoại liên lạc',
  `avatar_path` varchar(255) DEFAULT NULL COMMENT 'Đường dẫn ảnh đại diện người dùng',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Trạng thái tài khoản: 1 = Hoạt động, 0 = Bị khóa',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Danh sách tài khoản người dùng hệ thống';

-- Bảng `internship_periods`
CREATE TABLE IF NOT EXISTS `internship_periods` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `code` varchar(50) NOT NULL COMMENT 'Mã đợt định danh duy nhất (vd: HK1-2026-TT, HK2-2026-DA)',
  `name` varchar(150) NOT NULL COMMENT 'Tên hiển thị của đợt thực tập / đồ án',
  `type` enum('internship','graduation_project') NOT NULL COMMENT 'Loại đợt: internship (Thực tập) hoặc graduation_project (Đồ án tốt nghiệp)',
  `start_date` date NOT NULL COMMENT 'Ngày bắt đầu đợt (YYYY-MM-DD)',
  `end_date` date NOT NULL COMMENT 'Ngày kết thúc đợt (YYYY-MM-DD)',
  `status` enum('draft','active','closed') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái đợt: draft (Nháp/Chưa mở), active (Đang diễn ra), closed (Đã kết thúc/Đóng)',
  `description` text DEFAULT NULL COMMENT 'Mô tả chi tiết, quy định hoặc thông báo cho đợt',
  `eligibility_rules` longtext DEFAULT NULL COMMENT 'JSON điều kiện tham gia của đợt: ngành, khóa, lớp, tín chỉ, GPA, học phần tiên quyết, trạng thái học tập',
  `schedule` longtext DEFAULT NULL COMMENT 'JSON mốc thời gian: đăng ký nguyện vọng, phân công, nộp báo cáo, đánh giá, công bố',
  `reviewer_default_quota` smallint(5) unsigned DEFAULT NULL COMMENT 'Chỉ tiêu phản biện mặc định của đợt cho mỗi giảng viên (NULL = dùng cấu hình hệ thống reviewer_default_quota); reviewer_quotas ghi đè cho từng giảng viên',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm tạo bản ghi',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật cuối',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_internship_periods_code` (`code`),
  KEY `idx_internship_periods_status` (`status`),
  KEY `idx_internship_periods_type` (`type`),
  KEY `idx_internship_periods_dates` (`start_date`,`end_date`),
  CONSTRAINT `chk_period_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Quản lý danh mục các đợt thực tập và đồ án tốt nghiệp sinh viên';

-- Bảng `topics`
CREATE TABLE IF NOT EXISTS `topics` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `code` varchar(50) NOT NULL COMMENT 'Mã đề tài định danh duy nhất (vd: DT-2026-001)',
  `name` varchar(255) NOT NULL COMMENT 'Tên hiển thị của đề tài',
  `description` text DEFAULT NULL COMMENT 'Mô tả chi tiết nội dung, mục tiêu, yêu cầu công nghệ của đề tài',
  `type` enum('internship','graduation_project') NOT NULL COMMENT 'Loại đề tài: internship (Thực tập) hoặc graduation_project (Đồ án tốt nghiệp)',
  `period_id` int(10) unsigned NOT NULL COMMENT 'Khóa ngoại tham chiếu đến đợt thực tập / đồ án (internship_periods.id)',
  `proposer_id` int(10) unsigned NOT NULL COMMENT 'Khóa ngoại tham chiếu đến người đề xuất đề tài (users.id)',
  `max_students` int(10) unsigned NOT NULL DEFAULT 1 COMMENT 'Số lượng sinh viên tối đa có thể thực hiện đề tài',
  `status` enum('draft','pending','approved','rejected') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái đề tài: draft (Bản nháp), pending (Chờ duyệt), approved (Đã duyệt), rejected (Từ chối)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm tạo đề tài',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật cuối',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_topics_code` (`code`),
  KEY `idx_topics_period_id` (`period_id`),
  KEY `idx_topics_proposer_id` (`proposer_id`),
  KEY `idx_topics_status` (`status`),
  KEY `idx_topics_type` (`type`),
  KEY `idx_topics_created_at` (`created_at`),
  CONSTRAINT `fk_topics_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_topics_proposer` FOREIGN KEY (`proposer_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Quản lý danh mục các đề tài thực tập và đồ án tốt nghiệp sinh viên';

-- Bảng `topic_assignments`
CREATE TABLE IF NOT EXISTS `topic_assignments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `period_id` int(10) unsigned NOT NULL COMMENT 'Đợt thực tập / đồ án (internship_periods.id)',
  `student_id` int(10) unsigned NOT NULL COMMENT 'Sinh viên được phân công (users.id)',
  `topic_id` int(10) unsigned NOT NULL COMMENT 'Đề tài được phân công (topics.id)',
  `lecturer_id` int(10) unsigned NOT NULL COMMENT 'Giảng viên hướng dẫn (users.id)',
  `matched_wish_priority` tinyint(3) unsigned DEFAULT NULL COMMENT 'Thứ tự nguyện vọng trúng tuyển: 1, 2, 3 hoặc NULL nếu phân công chỉ định/thủ công',
  `assignment_method` enum('auto','manual') NOT NULL DEFAULT 'auto' COMMENT 'Phương thức phân công: auto (thuật toán tự động), manual (cán bộ phân công thủ công)',
  `status` enum('draft','published','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái phân công: draft (dự thảo), published (đã công bố), cancelled (hủy)',
  `assigned_by` int(10) unsigned DEFAULT NULL COMMENT 'Người thực hiện / duyệt phân công (users.id, NULL nếu tự động)',
  `notes` varchar(255) DEFAULT NULL COMMENT 'Ghi chú phân công / lý do điều chỉnh',
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm phân công',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật cuối',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_period_student` (`period_id`,`student_id`),
  KEY `idx_topic_assignments_student` (`student_id`),
  KEY `idx_topic_assignments_topic` (`topic_id`),
  KEY `idx_topic_assignments_lecturer` (`lecturer_id`),
  KEY `idx_topic_assignments_status` (`status`),
  KEY `idx_topic_assignments_method` (`assignment_method`),
  KEY `idx_topic_assignments_priority` (`matched_wish_priority`),
  KEY `fk_topic_assignments_assigned_by` (`assigned_by`),
  CONSTRAINT `fk_topic_assignments_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_topic_assignments_lecturer` FOREIGN KEY (`lecturer_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_topic_assignments_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_topic_assignments_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_topic_assignments_topic` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Kết quả phân công đề tài và giảng viên hướng dẫn';

-- Bảng `assignment_exceptions`
CREATE TABLE IF NOT EXISTS `assignment_exceptions` (
  `assignment_id` int(10) unsigned NOT NULL COMMENT 'Phân công (topic_assignments.id)',
  `reason` varchar(255) NOT NULL COMMENT 'Lý do phân công ngoại lệ do Trưởng bộ môn ghi',
  `created_by` int(10) unsigned DEFAULT NULL COMMENT 'Người thực hiện (users.id)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`assignment_id`),
  KEY `fk_assignment_exceptions_user` (`created_by`),
  CONSTRAINT `fk_assignment_exceptions_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `topic_assignments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_assignment_exceptions_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Phân công ngoại lệ ngoài nguyện vọng, có lý do và người thực hiện';

-- Bảng `assignment_reviewers`
CREATE TABLE IF NOT EXISTS `assignment_reviewers` (
  `assignment_id` int(10) unsigned NOT NULL,
  `lecturer_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`assignment_id`),
  KEY `lecturer_id` (`lecturer_id`),
  CONSTRAINT `assignment_reviewers_ibfk_1` FOREIGN KEY (`assignment_id`) REFERENCES `topic_assignments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `assignment_reviewers_ibfk_2` FOREIGN KEY (`lecturer_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `audit_logs`
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint(20) unsigned DEFAULT NULL COMMENT 'users.id của người thực hiện, NULL nếu chưa xác thực',
  `actor_name` varchar(255) NOT NULL COMMENT 'Tên đăng nhập tại thời điểm ghi',
  `actor_role` varchar(32) NOT NULL COMMENT 'Mã vai trò dùng khi thao tác, guest nếu chưa xác thực',
  `action` varchar(64) NOT NULL COMMENT 'Mã hành động (AuditLog::ACTIONS)',
  `target_type` varchar(32) NOT NULL COMMENT 'Loại đối tượng tác động',
  `target_id` bigint(20) unsigned DEFAULT NULL COMMENT 'ID đối tượng nếu có',
  `result` enum('success','failure') NOT NULL,
  `description` varchar(500) DEFAULT NULL COMMENT 'Mô tả ngắn do hệ thống sinh, không chứa thông tin xác thực',
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'Địa chỉ IP (IPv4/IPv6) của yêu cầu',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_audit_date` (`created_at`,`id`),
  KEY `idx_audit_actor` (`actor_id`,`created_at`),
  KEY `idx_audit_action` (`action`,`created_at`),
  KEY `idx_audit_result` (`result`,`created_at`),
  KEY `idx_audit_role` (`actor_role`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Nhật ký hoạt động hệ thống';

-- Bảng `enterprises`
CREATE TABLE IF NOT EXISTS `enterprises` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `code` varchar(50) NOT NULL COMMENT 'Mã doanh nghiệp duy nhất (vd: DN-FPT)',
  `name` varchar(255) NOT NULL COMMENT 'Tên doanh nghiệp',
  `tax_code` varchar(20) DEFAULT NULL COMMENT 'Mã số thuế (duy nhất nếu có)',
  `industry` varchar(150) DEFAULT NULL COMMENT 'Lĩnh vực hoạt động',
  `address` varchar(255) DEFAULT NULL COMMENT 'Địa chỉ trụ sở / nơi thực tập chính',
  `website` varchar(255) DEFAULT NULL COMMENT 'Website',
  `contact_email` varchar(100) DEFAULT NULL COMMENT 'Email liên hệ chung',
  `contact_phone` varchar(20) DEFAULT NULL COMMENT 'Số điện thoại liên hệ chung',
  `description` text DEFAULT NULL COMMENT 'Giới thiệu doanh nghiệp',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active' COMMENT 'active: đang hợp tác, inactive: ngừng hợp tác',
  `created_by` int(10) unsigned DEFAULT NULL COMMENT 'Người tạo hồ sơ (users.id)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_enterprises_code` (`code`),
  UNIQUE KEY `uk_enterprises_tax_code` (`tax_code`),
  KEY `idx_enterprises_status` (`status`),
  KEY `idx_enterprises_name` (`name`),
  KEY `fk_enterprises_created_by` (`created_by`),
  CONSTRAINT `fk_enterprises_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Hồ sơ doanh nghiệp tiếp nhận thực tập';

-- Bảng `enterprise_representatives`
CREATE TABLE IF NOT EXISTS `enterprise_representatives` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `enterprise_id` int(10) unsigned NOT NULL COMMENT 'Doanh nghiệp (enterprises.id)',
  `user_id` int(10) unsigned NOT NULL COMMENT 'Tài khoản đại diện có vai trò enterprise (users.id)',
  `job_title` varchar(150) DEFAULT NULL COMMENT 'Chức danh tại doanh nghiệp',
  `is_primary` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1: đầu mối chính',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active' COMMENT 'Trạng thái liên kết',
  `active_user_key` int(10) unsigned GENERATED ALWAYS AS (if(`status` = 'active',`user_id`,NULL)) STORED COMMENT 'Cột sinh: mỗi tài khoản chỉ đại diện tối đa một doanh nghiệp đang hoạt động',
  `started_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Bắt đầu đại diện',
  `ended_at` datetime DEFAULT NULL COMMENT 'Kết thúc đại diện',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_enterprise_rep_pair` (`enterprise_id`,`user_id`),
  UNIQUE KEY `uk_enterprise_rep_active_user` (`active_user_key`),
  KEY `idx_enterprise_rep_user` (`user_id`),
  KEY `idx_enterprise_rep_status` (`enterprise_id`,`status`),
  CONSTRAINT `fk_enterprise_rep_enterprise` FOREIGN KEY (`enterprise_id`) REFERENCES `enterprises` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_enterprise_rep_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Đại diện doanh nghiệp liên kết với tài khoản hệ thống';

-- Bảng `internship_logs`
CREATE TABLE IF NOT EXISTS `internship_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `assignment_id` int(10) unsigned NOT NULL COMMENT 'Phân công chính thức của SV',
  `student_id` int(10) unsigned NOT NULL COMMENT 'ID sinh viên',
  `period_id` int(10) unsigned NOT NULL COMMENT 'ID đợt thực tập',
  `week_number` int(10) unsigned NOT NULL COMMENT 'Tuần thực tập thứ N',
  `log_date` date NOT NULL COMMENT 'Ngày ghi nhật ký / kết thúc tuần',
  `work_done` text NOT NULL COMMENT 'Nội dung công việc đã thực hiện trong tuần',
  `difficulties` text DEFAULT NULL COMMENT 'Khó khăn, vướng mắc cần giải quyết',
  `plan_next_week` text DEFAULT NULL COMMENT 'Kế hoạch công việc cho tuần tiếp theo',
  `status` enum('draft','submitted','confirmed','rejected') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái nhật ký',
  `supervisor_comment` text DEFAULT NULL COMMENT 'Nhận xét của GVHD hoặc cán bộ DN',
  `confirmed_by` int(10) unsigned DEFAULT NULL COMMENT 'ID người xác nhận nhật ký',
  `confirmed_at` datetime DEFAULT NULL COMMENT 'Thời điểm xác nhận nhật ký',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assignment_week` (`assignment_id`,`week_number`),
  KEY `fk_logs_confirmer` (`confirmed_by`),
  KEY `idx_logs_student` (`student_id`),
  KEY `idx_logs_period` (`period_id`),
  KEY `idx_logs_status` (`status`),
  KEY `idx_logs_date` (`log_date`),
  CONSTRAINT `fk_logs_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `topic_assignments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_logs_confirmer` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_logs_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_logs_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng nhật ký thực tập hàng tuần của sinh viên';

-- Bảng `internship_positions`
CREATE TABLE IF NOT EXISTS `internship_positions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `enterprise_id` int(10) unsigned NOT NULL COMMENT 'Doanh nghiệp đưa ra vị trí (enterprises.id)',
  `period_id` int(10) unsigned NOT NULL COMMENT 'Đợt thực tập (internship_periods.id, loại internship)',
  `topic_id` int(10) unsigned DEFAULT NULL COMMENT 'Đề tài thực tập gắn với vị trí (topics.id), tối đa một vị trí mỗi đề tài',
  `code` varchar(50) NOT NULL COMMENT 'Mã vị trí, duy nhất trong đợt',
  `title` varchar(255) NOT NULL COMMENT 'Tên vị trí (vd: Thực tập sinh Backend PHP)',
  `description` text DEFAULT NULL COMMENT 'Mô tả công việc',
  `requirements` text DEFAULT NULL COMMENT 'Yêu cầu kỹ năng, kiến thức',
  `work_location` varchar(255) DEFAULT NULL COMMENT 'Địa điểm làm việc',
  `work_mode` enum('onsite','remote','hybrid') NOT NULL DEFAULT 'onsite' COMMENT 'Hình thức làm việc',
  `capacity` smallint(5) unsigned NOT NULL DEFAULT 1 COMMENT 'Chỉ tiêu tiếp nhận (>= 1)',
  `mentor_user_id` int(10) unsigned DEFAULT NULL COMMENT 'Người hướng dẫn tại doanh nghiệp (users.id, là đại diện của doanh nghiệp)',
  `status` enum('draft','open','closed','inactive') NOT NULL DEFAULT 'draft' COMMENT 'draft: nháp, open: đang tiếp nhận, closed: ngừng nhận thêm, inactive: ngừng hoạt động (chỉ lưu lịch sử)',
  `opened_at` datetime DEFAULT NULL COMMENT 'Lần mở tiếp nhận gần nhất',
  `closed_at` datetime DEFAULT NULL COMMENT 'Lần đóng / ngừng gần nhất',
  `created_by` int(10) unsigned DEFAULT NULL COMMENT 'Người tạo (users.id)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_positions_period_code` (`period_id`,`code`),
  UNIQUE KEY `uk_positions_topic` (`topic_id`),
  KEY `idx_positions_enterprise_status` (`enterprise_id`,`status`),
  KEY `idx_positions_period_status` (`period_id`,`status`),
  KEY `idx_positions_mentor` (`mentor_user_id`),
  KEY `fk_positions_created_by` (`created_by`),
  CONSTRAINT `fk_positions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_positions_enterprise` FOREIGN KEY (`enterprise_id`) REFERENCES `enterprises` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_positions_mentor` FOREIGN KEY (`mentor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_positions_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_positions_topic` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `chk_positions_capacity` CHECK (`capacity` >= 1 and `capacity` <= 500)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Vị trí thực tập doanh nghiệp theo đợt, có chỉ tiêu tiếp nhận';

-- Bảng `milestones`
CREATE TABLE IF NOT EXISTS `milestones` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `period_id` int(10) unsigned NOT NULL COMMENT 'Đợt thực tập / đồ án áp dụng',
  `title` varchar(255) NOT NULL COMMENT 'Tiêu đề mốc tiến độ (vd: Nộp đề cương chi tiết)',
  `description` text DEFAULT NULL COMMENT 'Mô tả chi tiết yêu cầu, tiêu chí hoàn thành',
  `start_date` date NOT NULL COMMENT 'Ngày bắt đầu mốc tiến độ',
  `due_date` datetime NOT NULL COMMENT 'Hạn chót hoàn thành / nộp báo cáo',
  `order_index` int(10) unsigned NOT NULL DEFAULT 1 COMMENT 'Thứ tự hiển thị trong đợt',
  `status` enum('pending','active','completed','overdue','cancelled') NOT NULL DEFAULT 'pending' COMMENT 'Trạng thái mốc',
  `is_mandatory` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1: Bắt buộc, 0: Tùy chọn',
  `created_by` int(10) unsigned NOT NULL COMMENT 'ID người tạo mốc tiến độ (users.id)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_milestones_creator` (`created_by`),
  KEY `idx_milestones_due_date` (`due_date`),
  KEY `idx_milestones_status` (`status`),
  KEY `idx_milestones_period_status` (`period_id`,`status`),
  KEY `idx_milestones_order` (`period_id`,`order_index`),
  CONSTRAINT `fk_milestones_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_milestones_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng quản lý các mốc tiến độ thực tập / đồ án';

-- Bảng `internship_reports`
CREATE TABLE IF NOT EXISTS `internship_reports` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `milestone_id` int(10) unsigned NOT NULL COMMENT 'Mốc tiến độ báo cáo',
  `assignment_id` int(10) unsigned NOT NULL COMMENT 'Phân công chính thức của SV',
  `student_id` int(10) unsigned NOT NULL COMMENT 'ID sinh viên nộp báo cáo',
  `period_id` int(10) unsigned NOT NULL COMMENT 'ID đợt thực tập',
  `title` varchar(255) NOT NULL COMMENT 'Tiêu đề báo cáo',
  `current_version` int(10) unsigned NOT NULL DEFAULT 1 COMMENT 'Phiên bản nộp hiện tại (1, 2, ...)',
  `status` enum('draft','submitted','reviewing','approved','rejected','resubmit_required') NOT NULL DEFAULT 'submitted' COMMENT 'Trạng thái duyệt báo cáo',
  `grade` decimal(4,2) DEFAULT NULL COMMENT 'Điểm đánh giá (thang điểm 10)',
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm nộp phiên bản mới nhất',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_milestone` (`student_id`,`milestone_id`),
  KEY `idx_reports_assignment` (`assignment_id`),
  KEY `idx_reports_milestone` (`milestone_id`),
  KEY `idx_reports_status` (`status`),
  KEY `idx_reports_period` (`period_id`),
  KEY `idx_reports_submitted_at` (`submitted_at`),
  CONSTRAINT `fk_reports_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `topic_assignments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reports_milestone` FOREIGN KEY (`milestone_id`) REFERENCES `milestones` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reports_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reports_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng quản lý báo cáo thực tập theo mốc tiến độ';

-- Bảng `login_attempts`
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `identifier_hash` char(64) NOT NULL COMMENT 'SHA-256 của tên đăng nhập/email viết thường',
  `failed_count` smallint(5) unsigned NOT NULL DEFAULT 0 COMMENT 'Số lần sai liên tiếp',
  `last_failed_at` datetime DEFAULT NULL COMMENT 'Lần sai gần nhất',
  `locked_until` datetime DEFAULT NULL COMMENT 'Khóa tạm thời đến thời điểm này',
  PRIMARY KEY (`identifier_hash`),
  KEY `idx_login_attempts_locked` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Đếm đăng nhập sai và khóa tạm thời';

-- Bảng `position_placements`
CREATE TABLE IF NOT EXISTS `position_placements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `position_id` int(10) unsigned NOT NULL COMMENT 'Vị trí thực tập (internship_positions.id)',
  `assignment_id` int(10) unsigned NOT NULL COMMENT 'Kết quả phân công của sinh viên (topic_assignments.id)',
  `status` enum('active','completed','withdrawn','cancelled') NOT NULL DEFAULT 'active' COMMENT 'active: đang thực tập, completed: hoàn thành, withdrawn: rút/chuyển vị trí, cancelled: hủy do nhập sai',
  `active_assignment_key` int(10) unsigned GENERATED ALWAYS AS (if(`status` = 'active',`assignment_id`,NULL)) STORED COMMENT 'Cột sinh: mỗi phân công có tối đa một vị trí đang hoạt động',
  `note` varchar(255) DEFAULT NULL COMMENT 'Ghi chú khi tiếp nhận',
  `end_reason` varchar(255) DEFAULT NULL COMMENT 'Lý do kết thúc / rút / hủy',
  `started_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm tiếp nhận',
  `ended_at` datetime DEFAULT NULL COMMENT 'Thời điểm kết thúc',
  `created_by` int(10) unsigned DEFAULT NULL COMMENT 'Người tiếp nhận (users.id)',
  `ended_by` int(10) unsigned DEFAULT NULL COMMENT 'Người kết thúc (users.id)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_placements_active_assignment` (`active_assignment_key`),
  KEY `idx_placements_position_status` (`position_id`,`status`),
  KEY `idx_placements_assignment` (`assignment_id`),
  KEY `fk_placements_created_by` (`created_by`),
  KEY `fk_placements_ended_by` (`ended_by`),
  CONSTRAINT `fk_placements_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `topic_assignments` (`id`),
  CONSTRAINT `fk_placements_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_placements_ended_by` FOREIGN KEY (`ended_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_placements_position` FOREIGN KEY (`position_id`) REFERENCES `internship_positions` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `chk_placements_dates` CHECK (`ended_at` is null or `ended_at` >= `started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Lịch sử tiếp nhận sinh viên vào vị trí thực tập';

-- Bảng `position_applications`
CREATE TABLE IF NOT EXISTS `position_applications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `position_id` int(10) unsigned NOT NULL COMMENT 'Vị trí thực tập ứng tuyển (internship_positions.id)',
  `assignment_id` int(10) unsigned NOT NULL COMMENT 'Phân công thực tập đã công bố của sinh viên (topic_assignments.id)',
  `student_id` int(10) unsigned NOT NULL COMMENT 'Sinh viên ứng tuyển (users.id)',
  `motivation` varchar(1000) DEFAULT NULL COMMENT 'Thư giới thiệu / mong muốn của sinh viên',
  `status` enum('pending','accepted','rejected','withdrawn') NOT NULL DEFAULT 'pending' COMMENT 'pending: chờ doanh nghiệp xét, accepted: đã tiếp nhận, rejected: từ chối, withdrawn: sinh viên rút hoặc đã được tiếp nhận nơi khác',
  `decision_note` varchar(255) DEFAULT NULL COMMENT 'Lý do từ chối / ghi chú khi tiếp nhận',
  `decided_by` int(10) unsigned DEFAULT NULL COMMENT 'Đại diện doanh nghiệp xử lý (users.id)',
  `decided_at` datetime DEFAULT NULL COMMENT 'Thời điểm xử lý',
  `placement_id` int(10) unsigned DEFAULT NULL COMMENT 'Bản ghi tiếp nhận được tạo khi chấp nhận (position_placements.id)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm ứng tuyển',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật cuối',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_applications_position_assignment` (`position_id`,`assignment_id`),
  KEY `idx_applications_student_status` (`student_id`,`status`),
  KEY `idx_applications_assignment_status` (`assignment_id`,`status`),
  KEY `fk_applications_decided_by` (`decided_by`),
  KEY `fk_applications_placement` (`placement_id`),
  CONSTRAINT `fk_applications_position` FOREIGN KEY (`position_id`) REFERENCES `internship_positions` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_applications_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `topic_assignments` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_applications_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_applications_decided_by` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_applications_placement` FOREIGN KEY (`placement_id`) REFERENCES `position_placements` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Đơn ứng tuyển vị trí thực tập của sinh viên và kết quả xét của doanh nghiệp';

-- Bảng `project_assignment_locks`
CREATE TABLE IF NOT EXISTS `project_assignment_locks` (
  `assignment_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`assignment_id`),
  CONSTRAINT `project_assignment_locks_ibfk_1` FOREIGN KEY (`assignment_id`) REFERENCES `topic_assignments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `student_academic_records`
CREATE TABLE IF NOT EXISTS `student_academic_records` (
  `student_id` int(10) unsigned NOT NULL COMMENT 'Sinh viên (users.id)',
  `major` varchar(100) NOT NULL DEFAULT '' COMMENT 'Ngành học chính thức',
  `cohort` varchar(30) NOT NULL DEFAULT '' COMMENT 'Khóa học chính thức',
  `class_name` varchar(50) NOT NULL DEFAULT '' COMMENT 'Lớp chính thức',
  `credits_earned` smallint(5) unsigned NOT NULL DEFAULT 0 COMMENT 'Số tín chỉ tích lũy chính thức',
  `gpa` decimal(3,2) DEFAULT NULL COMMENT 'GPA tích lũy chính thức (thang 4)',
  `academic_status` enum('studying','suspended','dropped','graduated') NOT NULL DEFAULT 'studying' COMMENT 'Trạng thái học tập',
  `completed_courses` text DEFAULT NULL COMMENT 'JSON danh sách mã học phần đã hoàn thành',
  `source` varchar(30) NOT NULL DEFAULT 'manual' COMMENT 'manual hoặc excel',
  `updated_by` int(10) unsigned DEFAULT NULL COMMENT 'Quản trị viên cập nhật gần nhất (users.id)',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`student_id`),
  KEY `idx_academic_scope` (`major`,`cohort`,`class_name`),
  CONSTRAINT `fk_academic_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_academic_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_academic_gpa` CHECK (`gpa` is null or (`gpa` >= 0 and `gpa` <= 4))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Dữ liệu học tập chính thức của sinh viên (sinh viên chỉ được xem)';

-- Bảng `project_eligible_students`
-- Danh sách sinh viên đủ điều kiện dùng chung cho thực tập và đồ án; giữ tên bảng cũ để tương thích.
CREATE TABLE IF NOT EXISTS `project_eligible_students` (
  `period_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `confirmed_by` int(10) unsigned DEFAULT NULL COMMENT 'Trưởng bộ môn xác nhận danh sách (users.id)',
  `confirmed_at` datetime DEFAULT NULL COMMENT 'Thời điểm xác nhận',
  `exception_reason` varchar(255) DEFAULT NULL COMMENT 'Lý do khi xác nhận ngoại lệ (hệ thống xét chưa đủ điều kiện hoặc thiếu dữ liệu)',
  PRIMARY KEY (`period_id`,`student_id`),
  KEY `student_id` (`student_id`),
  CONSTRAINT `project_eligible_students_ibfk_1` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`),
  CONSTRAINT `project_eligible_students_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `project_fallbacks`
CREATE TABLE IF NOT EXISTS `project_fallbacks` (
  `period_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `topic_id` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`period_id`,`student_id`,`topic_id`),
  KEY `student_id` (`student_id`),
  KEY `topic_id` (`topic_id`),
  CONSTRAINT `project_fallbacks_ibfk_1` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`),
  CONSTRAINT `project_fallbacks_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`),
  CONSTRAINT `project_fallbacks_ibfk_3` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `project_matching_runs`
CREATE TABLE IF NOT EXISTS `project_matching_runs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `period_id` int(10) unsigned NOT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `snapshot_hash` char(64) NOT NULL,
  `result` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`result`)),
  `state` enum('preview','approved','published') NOT NULL DEFAULT 'preview',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  KEY `period_id` (`period_id`,`id`),
  CONSTRAINT `project_matching_runs_ibfk_1` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`),
  CONSTRAINT `project_matching_runs_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `project_preferences`
CREATE TABLE IF NOT EXISTS `project_preferences` (
  `topic_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `lecturer_id` int(10) unsigned NOT NULL,
  `decision` enum('accepted','low','rejected','confirmed') NOT NULL,
  `preference_rank` smallint(5) unsigned NOT NULL DEFAULT 0,
  `reason` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`topic_id`,`student_id`),
  KEY `student_id` (`student_id`),
  KEY `lecturer_id` (`lecturer_id`),
  CONSTRAINT `project_preferences_ibfk_1` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`),
  CONSTRAINT `project_preferences_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`),
  CONSTRAINT `project_preferences_ibfk_3` FOREIGN KEY (`lecturer_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `project_profiles`
CREATE TABLE IF NOT EXISTS `project_profiles` (
  `user_id` int(10) unsigned NOT NULL,
  `kind` enum('student','lecturer') NOT NULL,
  `fields` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`fields`)),
  PRIMARY KEY (`user_id`,`kind`),
  CONSTRAINT `project_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `project_quota_requests`
CREATE TABLE IF NOT EXISTS `project_quota_requests` (
  `period_id` int(10) unsigned NOT NULL,
  `lecturer_id` int(10) unsigned NOT NULL,
  `requested_slots` smallint(5) unsigned NOT NULL,
  PRIMARY KEY (`period_id`,`lecturer_id`),
  KEY `lecturer_id` (`lecturer_id`),
  CONSTRAINT `project_quota_requests_ibfk_1` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`),
  CONSTRAINT `project_quota_requests_ibfk_2` FOREIGN KEY (`lecturer_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `reviewer_quotas`
CREATE TABLE IF NOT EXISTS `reviewer_quotas` (
  `period_id` int(10) unsigned NOT NULL COMMENT 'Đợt thực tập/đồ án (internship_periods.id)',
  `lecturer_id` int(10) unsigned NOT NULL COMMENT 'Giảng viên phản biện (users.id)',
  `slots` smallint(5) unsigned NOT NULL COMMENT 'Chỉ tiêu số hồ sơ phản biện tối đa trong đợt',
  `updated_by` int(10) unsigned DEFAULT NULL COMMENT 'Trưởng bộ môn cập nhật gần nhất (users.id)',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`period_id`,`lecturer_id`),
  KEY `idx_reviewer_quotas_lecturer` (`lecturer_id`),
  CONSTRAINT `fk_reviewer_quotas_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`),
  CONSTRAINT `fk_reviewer_quotas_lecturer` FOREIGN KEY (`lecturer_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_reviewer_quotas_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_reviewer_quotas_slots` CHECK (`slots` <= 50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Chỉ tiêu phản biện của giảng viên theo đợt';

-- Bảng `project_supervisor_quotas`
CREATE TABLE IF NOT EXISTS `project_supervisor_quotas` (
  `period_id` int(10) unsigned NOT NULL,
  `lecturer_id` int(10) unsigned NOT NULL,
  `slots` smallint(5) unsigned NOT NULL,
  PRIMARY KEY (`period_id`,`lecturer_id`),
  KEY `lecturer_id` (`lecturer_id`),
  CONSTRAINT `project_supervisor_quotas_ibfk_1` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`),
  CONSTRAINT `project_supervisor_quotas_ibfk_2` FOREIGN KEY (`lecturer_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `project_topic_details`
CREATE TABLE IF NOT EXISTS `project_topic_details` (
  `topic_id` int(10) unsigned NOT NULL,
  `supervisor_id` int(10) unsigned NOT NULL,
  `fields` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`fields`)),
  PRIMARY KEY (`topic_id`),
  KEY `supervisor_id` (`supervisor_id`),
  CONSTRAINT `project_topic_details_ibfk_1` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`),
  CONSTRAINT `project_topic_details_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng `report_submissions`
CREATE TABLE IF NOT EXISTS `report_submissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` int(10) unsigned NOT NULL COMMENT 'ID báo cáo cha',
  `version` int(10) unsigned NOT NULL DEFAULT 1 COMMENT 'Số thứ tự phiên bản nộp',
  `file_name` varchar(255) NOT NULL COMMENT 'Tên tệp gốc khi tải lên',
  `file_path` varchar(255) NOT NULL COMMENT 'Đường dẫn lưu trữ tệp trên máy chủ',
  `file_size` int(10) unsigned NOT NULL COMMENT 'Kích thước tệp (bytes)',
  `file_mime` varchar(100) NOT NULL COMMENT 'Định dạng MIME của tệp',
  `file_ext` varchar(20) NOT NULL COMMENT 'Phần mở rộng tệp (pdf, docx, ...)',
  `student_note` text DEFAULT NULL COMMENT 'Ghi chú của sinh viên khi nộp bài',
  `is_late` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1: Nộp muộn so với due_date của milestone, 0: Đúng hạn',
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm nộp tệp',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_report_version` (`report_id`,`version`),
  KEY `idx_submissions_submitted_at` (`submitted_at`),
  KEY `idx_submissions_is_late` (`is_late`),
  CONSTRAINT `fk_submissions_report` FOREIGN KEY (`report_id`) REFERENCES `internship_reports` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng lịch sử các lần nộp tệp báo cáo';

-- Bảng `report_reviews`
CREATE TABLE IF NOT EXISTS `report_reviews` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` int(10) unsigned NOT NULL COMMENT 'ID báo cáo được đánh giá',
  `submission_id` int(10) unsigned DEFAULT NULL COMMENT 'Lần nộp cụ thể được nhận xét (nếu có)',
  `reviewer_id` int(10) unsigned NOT NULL COMMENT 'ID người nhận xét (GVHD hoặc cán bộ DN)',
  `decision` enum('approved','rejected','resubmit_required','comment_only') NOT NULL DEFAULT 'comment_only' COMMENT 'Quyết định duyệt',
  `comments` text NOT NULL COMMENT 'Nội dung nhận xét, góp ý chi tiết',
  `edit_requirements` text DEFAULT NULL COMMENT 'Yêu cầu sinh viên chỉnh sửa bổ sung (khi resubmit_required)',
  `score` decimal(4,2) DEFAULT NULL COMMENT 'Điểm đánh giá cho lần nộp này (nếu có)',
  `reviewed_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm hoàn thành nhận xét',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reviews_report` (`report_id`),
  KEY `idx_reviews_submission` (`submission_id`),
  KEY `idx_reviews_reviewer` (`reviewer_id`),
  KEY `idx_reviews_decision` (`decision`),
  CONSTRAINT `fk_reviews_report` FOREIGN KEY (`report_id`) REFERENCES `internship_reports` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reviews_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_reviews_submission` FOREIGN KEY (`submission_id`) REFERENCES `report_submissions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng lưu nhận xét, đánh giá và yêu cầu chỉnh sửa báo cáo';

-- Bảng `roles`
CREATE TABLE IF NOT EXISTS `roles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL COMMENT 'Tên định danh vai trò (mã code)',
  `display_name` varchar(100) NOT NULL COMMENT 'Tên hiển thị tiếng Việt',
  `description` varchar(255) DEFAULT NULL COMMENT 'Mô tả phạm vi quyền hạn của vai trò',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Danh mục vai trò người dùng trong hệ thống';

-- Bảng `rubrics`
CREATE TABLE IF NOT EXISTS `rubrics` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `period_id` int(10) unsigned NOT NULL COMMENT 'Đợt thực tập / đồ án áp dụng (internship_periods.id)',
  `form_type` enum('supervisor','reviewer','enterprise') NOT NULL COMMENT 'Loại phiếu: supervisor (GVHD), reviewer (GVPB), enterprise (doanh nghiệp tiếp nhận, chỉ đợt thực tập)',
  `name` varchar(255) NOT NULL COMMENT 'Tên bộ rubric',
  `description` text DEFAULT NULL COMMENT 'Mô tả hoặc hướng dẫn áp dụng rubric',
  `max_score` decimal(4,2) NOT NULL DEFAULT 10.00 COMMENT 'Thang điểm tối đa của bộ rubric (mặc định 10.00)',
  `status` enum('draft','active','archived') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái: draft (nháp), active (đang áp dụng), archived (lưu trữ)',
  `created_by` int(10) unsigned DEFAULT NULL COMMENT 'Người tạo bộ rubric (users.id)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm tạo',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật cuối',
  PRIMARY KEY (`id`),
  KEY `idx_rubrics_period_type_status` (`period_id`,`form_type`,`status`),
  KEY `fk_rubrics_created_by` (`created_by`),
  CONSTRAINT `fk_rubrics_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_rubrics_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `chk_rubrics_max_score` CHECK (`max_score` > 0 and `max_score` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bộ rubric chấm điểm theo đợt và loại phiếu GVHD/GVPB/doanh nghiệp';

-- Bảng `rubric_criteria`
CREATE TABLE IF NOT EXISTS `rubric_criteria` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `rubric_id` int(10) unsigned NOT NULL COMMENT 'Thuộc bộ rubric (rubrics.id)',
  `code` varchar(30) DEFAULT NULL COMMENT 'Mã tiêu chí (vd: TC1, TC2)',
  `title` varchar(255) NOT NULL COMMENT 'Tên tiêu chí đánh giá',
  `description` text DEFAULT NULL COMMENT 'Mô tả chi tiết mức đạt của tiêu chí',
  `weight` decimal(5,2) NOT NULL COMMENT 'Trọng số (%) của tiêu chí (tổng trong 1 rubric active phải = 100.00)',
  `max_score` decimal(4,2) NOT NULL DEFAULT 10.00 COMMENT 'Thang điểm tối đa của tiêu chí (mặc định 10.00)',
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 1 COMMENT 'Thứ tự hiển thị tiêu chí',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm tạo',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật cuối',
  PRIMARY KEY (`id`),
  KEY `idx_rubric_criteria_rubric_order` (`rubric_id`,`sort_order`),
  CONSTRAINT `fk_rubric_criteria_rubric` FOREIGN KEY (`rubric_id`) REFERENCES `rubrics` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_rubric_criteria_weight` CHECK (`weight` > 0 and `weight` <= 100),
  CONSTRAINT `chk_rubric_criteria_max_score` CHECK (`max_score` > 0 and `max_score` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tiêu chí và trọng số của bộ rubric';

-- Bảng `rubric_evaluations`
CREATE TABLE IF NOT EXISTS `rubric_evaluations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `assignment_id` int(10) unsigned NOT NULL COMMENT 'Kết quả phân công đề tài (topic_assignments.id)',
  `rubric_id` int(10) unsigned NOT NULL COMMENT 'Bộ rubric đã dùng để chấm (rubrics.id)',
  `form_type` enum('supervisor','reviewer','enterprise') NOT NULL COMMENT 'Loại phiếu: supervisor (GVHD), reviewer (GVPB), enterprise (doanh nghiệp tiếp nhận, chỉ đợt thực tập)',
  `evaluator_id` int(10) unsigned NOT NULL COMMENT 'Người chấm: GVHD, GVPB hoặc đại diện doanh nghiệp (users.id)',
  `total_score` decimal(4,2) NOT NULL DEFAULT 0.00 COMMENT 'Tổng điểm quy đổi = Σ(điểm tiêu chí * trọng số / 100), làm tròn 2 chữ số',
  `general_comment` text DEFAULT NULL COMMENT 'Nhận xét chung của giảng viên',
  `status` enum('draft','submitted','locked','published') NOT NULL DEFAULT 'draft' COMMENT 'Trạng thái: draft (nháp), submitted (đã hoàn thành), locked (đã khóa), published (đã công bố)',
  `locked_at` datetime DEFAULT NULL COMMENT 'Thời điểm khóa phiếu chấm',
  `locked_by` int(10) unsigned DEFAULT NULL COMMENT 'Người khóa phiếu chấm (users.id)',
  `published_at` datetime DEFAULT NULL COMMENT 'Thời điểm công bố điểm',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm tạo phiếu',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật cuối',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rubric_eval_assignment_type` (`assignment_id`,`form_type`),
  KEY `idx_rubric_eval_rubric` (`rubric_id`),
  KEY `idx_rubric_eval_evaluator` (`evaluator_id`),
  KEY `idx_rubric_eval_status` (`status`),
  KEY `fk_rubric_eval_locked_by` (`locked_by`),
  CONSTRAINT `fk_rubric_eval_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `topic_assignments` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_rubric_eval_evaluator` FOREIGN KEY (`evaluator_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_rubric_eval_locked_by` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_rubric_eval_rubric` FOREIGN KEY (`rubric_id`) REFERENCES `rubrics` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `chk_rubric_eval_total_score` CHECK (`total_score` >= 0 and `total_score` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Phiếu chấm rubric của GVHD, GVPB và doanh nghiệp theo kết quả phân công';

-- Bảng `notifications`
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `user_id` int(10) unsigned NOT NULL COMMENT 'Người nhận (users.id)',
  `type` varchar(40) NOT NULL COMMENT 'Loại sự kiện nghiệp vụ (topic_reviewed, assignment_published, ...)',
  `title` varchar(255) NOT NULL COMMENT 'Tiêu đề thông báo',
  `body` varchar(1000) DEFAULT NULL COMMENT 'Nội dung ngắn',
  `link` varchar(255) DEFAULT NULL COMMENT 'Đường dẫn nội bộ tới trang liên quan (bắt đầu bằng /)',
  `read_at` datetime DEFAULT NULL COMMENT 'Thời điểm đã đọc (NULL = chưa đọc)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm tạo',
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_read` (`user_id`,`read_at`,`id`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Thông báo trong hệ thống theo sự kiện nghiệp vụ';

-- Bảng `rubric_evaluation_scores`
CREATE TABLE IF NOT EXISTS `rubric_evaluation_scores` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `evaluation_id` int(10) unsigned NOT NULL COMMENT 'Phiếu chấm (rubric_evaluations.id)',
  `criterion_id` int(10) unsigned NOT NULL COMMENT 'Tiêu chí đánh giá (rubric_criteria.id)',
  `score` decimal(4,2) NOT NULL COMMENT 'Điểm chấm cho tiêu chí (>= 0 và <= max_score)',
  `weight_snapshot` decimal(5,2) NOT NULL COMMENT 'Bản sao trọng số (%) tại thời điểm chấm để đối chiếu điểm cũ',
  `max_score_snapshot` decimal(4,2) NOT NULL DEFAULT 10.00 COMMENT 'Bản sao thang điểm tối đa tại thời điểm chấm',
  `comment` varchar(500) DEFAULT NULL COMMENT 'Nhận xét riêng cho tiêu chí (tùy chọn)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm tạo',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật cuối',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_eval_score_criterion` (`evaluation_id`,`criterion_id`),
  KEY `idx_eval_score_criterion` (`criterion_id`),
  CONSTRAINT `fk_eval_score_criterion` FOREIGN KEY (`criterion_id`) REFERENCES `rubric_criteria` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_eval_score_evaluation` FOREIGN KEY (`evaluation_id`) REFERENCES `rubric_evaluations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_eval_score_range` CHECK (`score` >= 0 and `score` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Điểm chi tiết từng tiêu chí trong phiếu chấm rubric';

-- Bảng `system_settings`
CREATE TABLE IF NOT EXISTS `system_settings` (
  `setting_key` varchar(64) NOT NULL COMMENT 'Khóa cấu hình',
  `setting_value` varchar(150) NOT NULL COMMENT 'Giá trị đã kiểm tra hợp lệ',
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cấu hình hệ thống';

-- Bảng `topic_approvals`
CREATE TABLE IF NOT EXISTS `topic_approvals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `topic_id` int(10) unsigned NOT NULL COMMENT 'Đề tài được xét duyệt (topics.id)',
  `reviewer_id` int(10) unsigned NOT NULL COMMENT 'Người xử lý duyệt/từ chối (users.id)',
  `decision` enum('approved','rejected') NOT NULL COMMENT 'Quyết định: approved (Duyệt) hoặc rejected (Từ chối)',
  `comments` text DEFAULT NULL COMMENT 'Nhận xét, bắt buộc có lý do khi từ chối',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm xử lý',
  PRIMARY KEY (`id`),
  KEY `idx_topic_approvals_topic_id` (`topic_id`),
  KEY `idx_topic_approvals_reviewer_id` (`reviewer_id`),
  KEY `idx_topic_approvals_decision` (`decision`),
  KEY `idx_topic_approvals_created_at` (`created_at`),
  CONSTRAINT `fk_topic_approvals_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_topic_approvals_topic` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Lịch sử xét duyệt đề tài';

-- Bảng `topic_wishes`
CREATE TABLE IF NOT EXISTS `topic_wishes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính tự tăng',
  `student_id` int(10) unsigned NOT NULL COMMENT 'Sinh viên đăng ký (users.id)',
  `topic_id` int(10) unsigned NOT NULL COMMENT 'Đề tài đăng ký (topics.id)',
  `period_id` int(10) unsigned NOT NULL COMMENT 'Đợt thực tập / đồ án (internship_periods.id)',
  `priority` tinyint(3) unsigned NOT NULL COMMENT 'Thứ tự ưu tiên nguyện vọng: 1, 2, 3',
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending' COMMENT 'Trạng thái nguyện vọng',
  `note` varchar(255) DEFAULT NULL COMMENT 'Ghi chú của sinh viên',
  `created_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm đăng ký',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_student_period_topic` (`student_id`,`period_id`,`topic_id`),
  UNIQUE KEY `uk_student_period_priority` (`student_id`,`period_id`,`priority`),
  KEY `idx_topic_wishes_topic_id` (`topic_id`),
  KEY `idx_topic_wishes_period_id` (`period_id`),
  KEY `idx_topic_wishes_priority` (`priority`),
  KEY `idx_topic_wishes_status` (`status`),
  CONSTRAINT `fk_topic_wishes_period` FOREIGN KEY (`period_id`) REFERENCES `internship_periods` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_topic_wishes_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_topic_wishes_topic` FOREIGN KEY (`topic_id`) REFERENCES `topics` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Đăng ký nguyện vọng đề tài của sinh viên';

-- Bảng `user_roles`
CREATE TABLE IF NOT EXISTS `user_roles` (
  `user_id` int(10) unsigned NOT NULL COMMENT 'Khóa ngoại tham chiếu đến users(id)',
  `role_id` int(10) unsigned NOT NULL COMMENT 'Khóa ngoại tham chiếu đến roles(id)',
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Thời điểm gán vai trò',
  PRIMARY KEY (`user_id`,`role_id`),
  KEY `fk_user_roles_role` (`role_id`),
  CONSTRAINT `fk_user_roles_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bảng liên kết phân quyền đa vai trò cho người dùng';
