<?php
declare(strict_types=1);

/**
 * ==============================================================================
 * BỘ KIỂM THỬ QUẢN LÝ MILESTONE (MỐC TIẾN ĐỘ THỰC TẬP / ĐỒ ÁN)
 * Dự án: Website Quản lý và Theo dõi Tiến độ Thực tập & Đồ án Sinh viên
 * ==============================================================================
 */

date_default_timezone_set('Asia/Ho_Chi_Minh');

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Cần INTERNSHIP_TEST_DB trỏ đến CSDL kiểm thử riêng (internship_roles_*).\n");
    exit(1);
}

spl_autoload_register(function (string $class) {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__) . '/app/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) return;
    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Database;
use App\Models\Milestone;
use App\Models\InternshipPeriod;
use App\Models\User;
use App\Controllers\MilestoneController;

$passed = 0;
$failed = 0;

function t(string $desc, bool $ok, string $detail = ''): void {
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  [PASS] {$desc}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$desc} " . ($detail ? "-> {$detail}" : '') . "\n";
    }
}

echo "==============================================================================\n";
echo "   CHẠY BỘ KIỂM THỬ QUẢN LÝ MILESTONE (MỐC TIẾN ĐỘ)\n";
echo "==============================================================================\n\n";

$pdo = Database::getConnection();
$pdo->beginTransaction();

try {
    // Dữ liệu tiền đề riêng: đợt, tài khoản, đề tài, phân công và 4 mốc, chỉ tồn tại trong giao dịch.
    // Không đọc hay sửa đợt, mốc, báo cáo có sẵn trong CSDL.
    $key = 'MS' . strtoupper(bin2hex(random_bytes(4)));
    $insert = static function (string $sql, array $params) use ($pdo): int {
        $pdo->prepare($sql)->execute($params);
        return (int)$pdo->lastInsertId();
    };
    $roleId = static fn(string $name): int => (int)$pdo->query("SELECT id FROM roles WHERE name = " . $pdo->quote($name))->fetchColumn();
    $account = static function (string $suffix, string $role) use ($insert, $roleId, $key): int {
        $id = $insert('INSERT INTO users (username, email, password, full_name, status) VALUES (?, ?, ?, ?, 1)', [
            strtolower($key . '_' . $suffix), strtolower($key . '_' . $suffix) . '@example.com',
            password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'Tài khoản ' . $suffix . ' ' . $key,
        ]);
        $insert('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$id, $roleId($role)]);
        return $id;
    };
    $adminId = $account('qt', 'admin');
    $lecturerId = $account('gv', 'lecturer');
    $studentId = $account('sv', 'student');
    $periodId = $insert("INSERT INTO internship_periods (code, name, type, start_date, end_date, status)
        VALUES (?, ?, 'internship', CURDATE() - INTERVAL 60 DAY, CURDATE() + INTERVAL 60 DAY, 'active')", [$key, 'Đợt mốc tiến độ ' . $key]);
    $topicId = $insert("INSERT INTO topics (code, name, description, type, period_id, proposer_id, max_students, status)
        VALUES (?, 'Đề tài theo dõi mốc', 'Đề tài dùng cho bộ kiểm tra mốc tiến độ.', 'internship', ?, ?, 1, 'approved')",
        [$key, $periodId, $lecturerId]);
    $assignmentId = $insert("INSERT INTO topic_assignments (period_id, student_id, topic_id, lecturer_id, assignment_method, status, assigned_by)
        VALUES (?, ?, ?, ?, 'manual', 'published', ?)", [$periodId, $studentId, $topicId, $lecturerId, $adminId]);
    $milestone = static fn(string $title, string $start, string $due, int $order, string $status): int => $insert(
        'INSERT INTO milestones (period_id, title, description, start_date, due_date, order_index, status, is_mandatory, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)',
        [$periodId, $title, 'Yêu cầu nộp cho mốc ' . $order, $start, $due, $order, $status, $adminId]
    );
    $firstId = $milestone('Nộp đề cương thực tập', date('Y-m-d', strtotime('-50 days')), date('Y-m-d 23:59:59', strtotime('-40 days')), 1, 'completed');
    $secondId = $milestone('Báo cáo tiến độ giữa kỳ', date('Y-m-d', strtotime('-35 days')), date('Y-m-d 23:59:59', strtotime('-20 days')), 2, 'completed');
    $lateId = $milestone('Nộp bản thảo báo cáo', date('Y-m-d', strtotime('-10 days')), date('Y-m-d H:i:s', strtotime('-1 day')), 3, 'active');
    $earlyId = $milestone('Nộp báo cáo chính thức', date('Y-m-d'), date('Y-m-d H:i:s', strtotime('+1 day')), 4, 'active');

    // --- 1. KIỂM THỬ TRUY VẤN VÀ LỌC DANH SÁCH MILESTONE ---
    echo "--- 1. Kiểm thử Xem & Lọc danh sách Milestone ---\n";
    $allMs = Milestone::all();
    t("Lấy toàn bộ danh sách milestone, gồm các mốc của đợt kiểm tra", count(array_intersect([$firstId, $secondId, $lateId, $earlyId], array_map('intval', array_column($allMs, 'id')))) === 4);

    $p11Ms = Milestone::all($periodId);
    t("Lọc milestone theo đợt", count($p11Ms) === 4);

    $completedMs = Milestone::all($periodId, Milestone::STATUS_COMPLETED);
    t("Lọc milestone theo trạng thái 'completed' trong đợt", count($completedMs) === 2);

    $searchMs = Milestone::all($periodId, null, 'đề cương');
    t("Tìm kiếm milestone theo từ khóa 'đề cương'", count($searchMs) >= 1 && str_contains(mb_strtolower($searchMs[0]['title']), 'đề cương'));

    // --- 2. KIỂM THỬ TẠO MỚI VÀ VALIDATION RÀNG BUỘC ---
    echo "\n--- 2. Kiểm thử Tạo mới Milestone & Kiểm tra dữ liệu đầu vào ---\n";
    
    // Test 2.1: Bỏ trống tiêu đề
    $errEmptyTitle = false;
    try {
        Milestone::create([
            'period_id'   => $periodId,
            'title'       => '',
            'start_date'  => '2026-11-01',
            'due_date'    => '2026-11-15 23:59:59',
            'created_by'  => $adminId,
        ]);
    } catch (InvalidArgumentException $e) {
        $errEmptyTitle = true;
    }
    t("Chặn tạo milestone khi bỏ trống tiêu đề", $errEmptyTitle);

    // Test 2.2: Đợt không tồn tại
    $errInvalidPeriod = false;
    try {
        Milestone::create([
            'period_id'   => 999999,
            'title'       => 'Mốc test đợt ảo',
            'start_date'  => '2026-11-01',
            'due_date'    => '2026-11-15 23:59:59',
            'created_by'  => $adminId,
        ]);
    } catch (InvalidArgumentException $e) {
        $errInvalidPeriod = true;
    }
    t("Chặn tạo milestone với period_id không tồn tại", $errInvalidPeriod);

    // Test 2.3: Ngày không hợp lệ (due_date < start_date)
    $errDueDateEarlier = false;
    try {
        Milestone::create([
            'period_id'   => $periodId,
            'title'       => 'Mốc lỗi thời gian',
            'start_date'  => '2026-11-20',
            'due_date'    => '2026-11-10 23:59:59', // Sớm hơn start_date!
            'created_by'  => $adminId,
        ]);
    } catch (InvalidArgumentException $e) {
        $errDueDateEarlier = true;
    }
    t("Chặn tạo milestone khi hạn nộp sớm hơn ngày bắt đầu (due_date < start_date)", $errDueDateEarlier);

    // Test 2.4: Tạo hợp lệ
    $newId = Milestone::create([
        'period_id'    => $periodId,
        'title'        => 'Mốc kiểm thử tự động',
        'description'  => 'Mô tả chi tiết yêu cầu nộp bài kiểm thử',
        'start_date'   => '2026-11-01',
        'due_date'     => '2026-11-30 23:59:59',
        'order_index'  => 5,
        'status'       => Milestone::STATUS_ACTIVE,
        'is_mandatory' => 1,
        'created_by'   => $adminId,
    ]);
    t("Tạo mới milestone thành công với dữ liệu hợp lệ", $newId > 0);

    $createdMs = Milestone::findById($newId);
    t("Tìm milestone vừa tạo theo ID chính xác", $createdMs !== null && $createdMs['title'] === 'Mốc kiểm thử tự động');
    t("Liên kết đúng đợt thực tập", (int)$createdMs['period_id'] === $periodId);

    // --- 3. KIỂM THỬ CẬP NHẬT MILESTONE ---
    echo "\n--- 3. Kiểm thử Cập nhật Milestone ---\n";
    $upOk = Milestone::update($newId, [
        'title'       => 'Mốc kiểm thử tự động (Đã sửa đổi)',
        'description' => 'Mô tả đã được cập nhật nội dung mới',
        'status'      => Milestone::STATUS_COMPLETED,
    ]);
    t("Cập nhật thông tin milestone thành công", $upOk);

    $updatedMs = Milestone::findById($newId);
    t("Dữ liệu sau khi cập nhật phản ánh chính xác", $updatedMs['title'] === 'Mốc kiểm thử tự động (Đã sửa đổi)' && $updatedMs['status'] === Milestone::STATUS_COMPLETED);

    // Cập nhật trạng thái nhanh
    $stOk = Milestone::updateStatus($newId, Milestone::STATUS_ACTIVE);
    t("Cập nhật nhanh trạng thái qua updateStatus()", $stOk && Milestone::findById($newId)['status'] === Milestone::STATUS_ACTIVE);

    // --- 4. KIỂM THỬ ĐỒNG BỘ MỐC QUÁ HẠN (OVERDUE SYNC) ---
    echo "\n--- 4. Kiểm thử Đồng bộ Mốc quá hạn (Overdue Sync) ---\n";
    // Mốc 3 có hạn nộp ở quá khứ và đang ở trạng thái active.
    $overdueRows = Milestone::syncOverdueStatus($periodId);
    $m3 = Milestone::findById($lateId);
    t("Tự động đồng bộ mốc có due_date trong quá khứ sang trạng thái 'overdue'", $m3['status'] === Milestone::STATUS_OVERDUE);
    t("Mốc chưa đến hạn giữ trạng thái active", Milestone::findById($earlyId)['status'] === Milestone::STATUS_ACTIVE);

    // --- 5. KIỂM THỬ XÓA VÀ RÀNG BUỘC TOÀN VẸN BẢO VỆ DỮ LIỆU ---
    echo "\n--- 5. Kiểm thử Xóa Milestone & Ràng buộc bảo vệ dữ liệu ---\n";
    // Mốc 1 có báo cáo nộp của sinh viên trong đợt kiểm tra -> phải chặn xóa.
    $pdo->prepare("INSERT INTO internship_reports (milestone_id, assignment_id, student_id, period_id, title, status)
        VALUES (?, ?, ?, ?, 'Báo cáo kiểm thử', 'submitted')")->execute([$firstId, $assignmentId, $studentId, $periodId]);
    $reason = '';
    $canDeleteM1 = Milestone::canDelete($firstId, $reason);
    t("canDelete() phát hiện mốc đã có báo cáo nộp và trả về false", !$canDeleteM1 && !empty($reason));

    $deleteM1Blocked = false;
    try {
        Milestone::delete($firstId);
    } catch (InvalidArgumentException $e) {
        $deleteM1Blocked = true;
    }
    t("Chặn xóa thành công mốc đã có báo cáo nộp (Bảo vệ toàn vẹn dữ liệu)", $deleteM1Blocked);

    // Mốc $newId vừa tạo chưa có báo cáo -> Cho phép xóa an toàn
    $delOk = Milestone::delete($newId);
    t("Xóa thành công mốc hợp lệ chưa có dữ liệu báo cáo liên quan", $delOk && Milestone::findById($newId) === null);

    // --- 6. KIỂM THỬ TÍCH HỢP DỮ LIỆU THỐNG KÊ TIẾN ĐỘ ---
    echo "\n--- 6. Kiểm thử Cung cấp Dữ liệu Thống kê Tiến độ ---\n";
    $stats = Milestone::getProgressStats($periodId, $studentId);
    t("Tính toán tổng số mốc của đợt", $stats['total_milestones'] === 4);
    t("Tính toán mốc hoàn thành và tỷ lệ hoàn thành", isset($stats['completion_rate']) && $stats['completion_rate'] >= 0);
    t("Tính toán tiến độ riêng của sinh viên (student_rate)", isset($stats['student_rate']));

    $studentMilestones = Milestone::getStudentMilestones($studentId, $periodId);
    t("Lấy danh sách milestone kèm trạng thái nộp bài của sinh viên", count($studentMilestones) === 4);
    t("Nhận diện chính xác mốc sinh viên đã nộp báo cáo (report_id)", !empty($studentMilestones[0]['report_id']));

    // --- 7. KIỂM THỬ PHÂN QUYỀN (RBAC) CONTROLLER ---
    echo "\n--- 7. Kiểm thử Phân quyền (RBAC) Quản lý Milestone ---\n";
    t("Chỉ quản trị viên quản lý mốc", MilestoneController::MANAGING_ROLES === ["admin"]);
    t("Sinh viên (student) KHÔNG nằm trong danh sách quản lý mốc", 
        !in_array('student', MilestoneController::MANAGING_ROLES, true)
    );

} finally {
    // Luôn Rollback để bảo vệ CSDL
    $pdo->rollBack();
    echo "\n(Toàn bộ giao dịch kiểm thử đã được ROLLBACK an toàn tuyệt đối)\n";
}

echo "==============================================================================\n";
echo "TỔNG KẾT: {$passed} PASS, {$failed} FAIL / TỔNG SỐ " . ($passed + $failed) . " TIÊU CHÍ.\n";
echo "==============================================================================\n";
exit($failed > 0 ? 1 : 0);
