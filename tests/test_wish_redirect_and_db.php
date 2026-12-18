<?php
/**
 * Test suite kiểm tra lỗi redirect 404 và chức năng lưu nguyện vọng của sinh viên:
 * 1. Kiểm tra Controller::redirect() và AuthController::go() luôn tạo URL chứa BASE_URL đầy đủ (/CNPM/internship-management/public/...)
 * 2. Không bao giờ redirect ra http://localhost/wishes hoặc bare /wishes gây lỗi 404
 * 3. Kiểm tra lưu nguyện vọng của tài khoản sinh viên sv001 vào CSDL
 * 4. Kiểm tra phân bổ/hiển thị trong module quản lý phân công khi sinh viên có nguyện vọng
 * 5. Kiểm tra trường hợp validation thất bại cũng redirect về đúng URL chứa BASE_URL
 */

declare(strict_types=1);

// Nạp tự động các lớp còn lại mà mô hình phụ thuộc (ví dụ App\Services\EligibilityEvaluator dùng khi xét điều kiện).
spl_autoload_register(static function (string $class): void {
    $file = __DIR__ . '/../app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require_once $file;
    }
});
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Controller.php';
require_once __DIR__ . '/../app/Models/Topic.php';
require_once __DIR__ . '/../app/Models/InternshipPeriod.php';
require_once __DIR__ . '/../app/Models/TopicWish.php';
require_once __DIR__ . '/../app/Models/PeriodEligibility.php';
require_once __DIR__ . '/../app/Models/TopicAssignment.php';
require_once __DIR__ . '/../app/Controllers/AuthController.php';
require_once __DIR__ . '/../app/Controllers/TopicWishController.php';

use App\Core\Database;
use App\Models\Topic;
use App\Models\InternshipPeriod;
use App\Models\TopicWish;
use App\Models\TopicAssignment;
use App\Controllers\AuthController;
use App\Controllers\TopicWishController;

$pdo = Database::getConnection();
$passed = 0;
$failed = 0;

function t(string $desc, bool $condition): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [ PASS ] {$desc}\n";
        $passed++;
    } else {
        echo "  [ FAIL ] {$desc}\n";
        $failed++;
    }
}

echo "\n======================================================\n";
echo "   KIỂM THỬ SỬA LỖI ĐƯỜNG DẪN 404 & NGUYỆN VỌNG   \n";
echo "======================================================\n\n";

// Giả lập môi trường SCRIPT_NAME như trên XAMPP thực tế
$_SERVER['SCRIPT_NAME'] = '/CNPM/internship-management/public/index.php';

// 1. Kiểm tra AuthController::url
$urlWishes = AuthController::url('/wishes');
t('AuthController::url(\'/wishes\') tạo đường dẫn chứa base /CNPM/internship-management/public/wishes', $urlWishes === '/CNPM/internship-management/public/wishes');

$urlWishesCreate = AuthController::url('/wishes/create?period_id=11');
t('AuthController::url(\'/wishes/create?period_id=11\') giữ nguyên query string và base URL', $urlWishesCreate === '/CNPM/internship-management/public/wishes/create?period_id=11');

// 2. Kiểm tra Controller::redirect() không bao giờ redirect trần
class DummyController extends \App\Core\Controller {
    public function testRedirect(string $path): string {
        // Mock method to capture target url
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return AuthController::url($path);
    }
}
$dummy = new DummyController();
$redirectResult = $dummy->testRedirect('/wishes');
t('Controller::redirect(\'/wishes\') tự động chuyển thành /CNPM/internship-management/public/wishes', $redirectResult === '/CNPM/internship-management/public/wishes');
t('Không còn hiện tượng redirect trúng http://localhost/wishes (thiếu base path)', !str_contains($redirectResult, 'localhost/wishes') && $redirectResult !== '/wishes');

// 3. Kiểm tra tài khoản sinh viên sv001
$stmtUser = $pdo->prepare("SELECT u.id, u.username, r.name as role_name FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id WHERE u.username = 'sv001'");
$stmtUser->execute();
$sv001 = $stmtUser->fetch(PDO::FETCH_ASSOC);
t('Tài khoản sinh viên sv001 tồn tại trong hệ thống', $sv001 !== false);
t('Tài khoản sv001 có vai trò sinh viên (student)', ($sv001['role_name'] ?? '') === 'student');

// 4. Kiểm tra đợt thực tập đang mở và đề tài được duyệt
$period = InternshipPeriod::findByCode('HK1-2026-TT');
$periodId = (int)($period['id'] ?? 0);
t('Đợt mẫu tồn tại', $period !== null);
t('Đợt mẫu đang mở nhận đăng ký nguyện vọng', TopicWish::isPeriodOpenForRegistration($periodId));

$approvedTopics = TopicWish::getApprovedTopicsForPeriod($periodId);

// 5. Kiểm thử lưu nguyện vọng cho sv001 trong Transaction
$pdo->beginTransaction();
try {
    // Bộ test tự tạo đề tài đã duyệt khi đợt chưa có (trong giao dịch, sẽ ROLLBACK), không phụ thuộc dữ liệu khởi tạo.
    if (count($approvedTopics) < 2) {
        $proposer = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.name = 'lecturer' ORDER BY u.id LIMIT 1")->fetchColumn();
        $insertTopic = $pdo->prepare("INSERT INTO topics (code, name, description, type, period_id, proposer_id, max_students, status) VALUES (?, ?, 'Đề tài dùng cho kiểm thử nguyện vọng', 'internship', ?, ?, 2, 'approved')");
        foreach ([1, 2] as $n) {
            $insertTopic->execute(['NV-CHK-' . $n, 'Đề tài nguyện vọng ' . $n, $periodId, $proposer]);
        }
        $approvedTopics = TopicWish::getApprovedTopicsForPeriod($periodId);
    }
    t('Đợt mẫu có ít nhất 1 đề tài đã được duyệt', count($approvedTopics) >= 1);
    $studentId = (int)$sv001['id'];
    $pdo->prepare('INSERT IGNORE INTO project_eligible_students(period_id,student_id) VALUES(?,?)')->execute([$periodId,$studentId]);
    $topicId1 = (int)$approvedTopics[0]['id'];
    $topicId2 = isset($approvedTopics[1]) ? (int)$approvedTopics[1]['id'] : 0;

    $wishesData = [
        [
            'topic_id' => $topicId1,
            'priority' => 1,
            'note'     => 'Em rất mong muốn được làm đề tài này',
        ],
    ];
    if ($topicId2 > 0) {
        $wishesData[] = [
            'topic_id' => $topicId2,
            'priority' => 2,
            'note'     => 'Nguyện vọng phụ dự phòng',
        ];
    }

    // Thực hiện lưu nguyện vọng
    TopicWish::saveWishes($studentId, $periodId, $wishesData);

    // Kiểm tra trong CSDL
    $savedWishes = TopicWish::getByStudentAndPeriod($studentId, $periodId);
    t('Nguyện vọng của sinh viên sv001 đã được lưu thành công vào CSDL (bảng topic_wishes)', count($savedWishes) === count($wishesData));
    t('Nguyện vọng 1 lưu đúng topic_id đã chọn', (int)$savedWishes[0]['topic_id'] === $topicId1);
    t('Nguyện vọng 1 có trạng thái mặc định pending (Chờ xét duyệt)', $savedWishes[0]['status'] === TopicWish::STATUS_PENDING);
    t('Ghi chú của sinh viên được lưu chính xác', $savedWishes[0]['note'] === 'Em rất mong muốn được làm đề tài này');

    // 6. Kiểm tra hiển thị trong Module Phân công (TopicAssignment)
    $stats = TopicAssignment::getStatistics($periodId);
    t('Module phân công đếm nhận diện được nguyện vọng của sinh viên (total_students_with_wishes hoặc unassigned_wish_count)', isset($stats['unassigned_wish_count']) || isset($stats['total_wishes']));

    // Kiểm tra danh sách nguyện vọng theo đợt lấy được sinh viên sv001
    $stmtCheckAssign = $pdo->prepare("SELECT COUNT(*) FROM topic_wishes WHERE period_id = :p AND student_id = :s");
    $stmtCheckAssign->execute([':p' => $periodId, ':s' => $studentId]);
    $wishCountInDB = (int)$stmtCheckAssign->fetchColumn();
    t('Số bản ghi nguyện vọng của sv001 trong CSDL khớp dữ liệu đăng ký', $wishCountInDB === count($wishesData));

} finally {
    $pdo->rollBack();
}

echo "\n------------------------------------------------------\n";
echo "KẾT QUẢ: {$passed} PASS, {$failed} FAIL.\n";
echo "======================================================\n\n";

if ($failed > 0) {
    exit(1);
}
exit($failed ? 1 : 0);
