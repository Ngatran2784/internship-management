<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Pager;
use App\Models\AcademicRecord;
use App\Models\AuditLog;
use App\Services\EligibilityEvaluator;
use App\Services\XlsxReader;
use App\Services\XlsxWriter;
use InvalidArgumentException;
use Throwable;

/** Dữ liệu học tập chính thức: chỉ Quản trị viên nhập/sửa (tay hoặc Excel); không có đường nào cho sinh viên sửa. */
final class AcademicRecordController extends Controller
{
    private static function filters(): array
    {
        $f = [];
        foreach (['keyword', 'major', 'cohort', 'class', 'data'] as $key) {
            $f[$key] = is_string($_GET[$key] ?? null) ? mb_substr(trim($_GET[$key]), 0, 100) : '';
        }
        return $f;
    }

    public function index(): void
    {
        AuthController::requireRole('admin');
        $filters = self::filters();
        $pager = Pager::slice(AcademicRecord::listing($filters));
        $this->render('academic/index', [
            'pager' => $pager, 'filters' => $filters, 'statuses' => EligibilityEvaluator::ACADEMIC_STATUSES,
            'columns' => AcademicRecord::COLUMNS, 'csrfToken' => AuthController::csrfToken(),
            'success' => AuthController::pullFlash('success'), 'error' => AuthController::pullFlash('error'),
        ]);
    }

    /**
     * Sinh viên xem dữ liệu học tập chính thức của mình (chỉ đọc) và kết quả xét điều kiện ở các đợt đang mở/đang diễn ra,
     * kèm lý do cụ thể. Không có thao tác sửa.
     */
    public function mine(): void
    {
        AuthController::requireRole('student');
        $student = (int)AuthController::id();
        $periods = array_filter(\App\Models\InternshipPeriod::visibleTo(AuthController::roles()),
            static fn(array $p): bool => $p['status'] !== 'closed' && $p['end_date'] >= date('Y-m-d'));
        $rows = [];
        foreach ($periods as $period) {
            $status = \App\Models\PeriodEligibility::studentStatus((int)$period['id'], $student);
            $rows[] = ['period' => $period, 'status' => $status,
                'blocked' => \App\Models\PeriodEligibility::blockedReason((int)$period['id'], $student),
                'rules' => \App\Models\PeriodEligibility::rules((int)$period['id'])];
        }
        $this->render('academic/mine', [
            'record' => AcademicRecord::find($student), 'rows' => $rows, 'statuses' => EligibilityEvaluator::ACADEMIC_STATUSES,
        ]);
    }

    public function save(): void
    {
        AuthController::requireRole('admin');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            return;
        }
        $student = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        try {
            AcademicRecord::save($student, $_POST, (int)AuthController::id());
            AuditLog::admin('update', 'academic_record', $student, true, 'Cập nhật dữ liệu học tập chính thức.');
            AuthController::setFlash('success', 'Đã lưu dữ liệu học tập.');
        } catch (InvalidArgumentException $e) {
            AuthController::setFlash('error', $e->getMessage());
        }
        AuthController::go('/academic-records');
    }

    public function import(): void
    {
        AuthController::requireRole('admin');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            return;
        }
        try {
            $file = $_FILES['records'] ?? [];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')
                || ($file['size'] ?? 0) > 5000000 || strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new InvalidArgumentException('Chọn tệp Excel .xlsx tối đa 5 MB.');
            }
            $result = AcademicRecord::importRows(XlsxReader::rows($file['tmp_name']), (int)AuthController::id());
            AuditLog::admin('update', 'academic_record', 0, true, 'Nhập Excel dữ liệu học tập: ' . $result['saved'] . ' sinh viên.');
            AuthController::setFlash('success', 'Đã nhập dữ liệu học tập của ' . $result['saved'] . ' sinh viên.');
        } catch (InvalidArgumentException $e) {
            AuthController::setFlash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Academic import: ' . $e->getMessage());
            AuthController::setFlash('error', 'Không thể nhập dữ liệu. Vui lòng kiểm tra tệp và thử lại.');
        }
        AuthController::go('/academic-records');
    }

    /** Tệp mẫu (kèm dữ liệu hiện có nếu ?data=1) để Quản trị viên chỉnh sửa rồi nhập lại. */
    public function template(): void
    {
        AuthController::requireRole('admin');
        $rows = [['cells' => AcademicRecord::COLUMNS, 'style' => 'header']];
        if (($_GET['data'] ?? '') === '1') {
            foreach (AcademicRecord::listing(self::filters()) as $r) {
                if ($r['has_record'] === null) continue;
                $rows[] = ['cells' => [$r['username'], $r['major'], $r['cohort'], $r['class_name'], (string)$r['credits_earned'],
                    $r['gpa'] === null ? '' : (string)$r['gpa'], EligibilityEvaluator::ACADEMIC_STATUSES[$r['academic_status']] ?? $r['academic_status'],
                    implode(', ', json_decode($r['completed_courses'] ?: '[]', true) ?: [])]];
            }
        }
        $writer = new XlsxWriter();
        $writer->addSheet('Dữ liệu học tập', $rows, [18, 28, 10, 16, 20, 8, 24, 40]);
        $writer->addSheet('Hướng dẫn', [
            ['cells' => ['Dòng đầu là tiêu đề. Bắt buộc có cột Mã sinh viên và Số tín chỉ tích lũy.']],
            ['cells' => ['GPA thang 4 (để trống nếu chưa có). Trạng thái: Đang học, Bảo lưu / tạm dừng, Thôi học, Đã tốt nghiệp.']],
            ['cells' => ['Học phần đã hoàn thành: mã học phần cách nhau bằng dấu phẩy. Không dùng công thức. Tối đa 2000 dòng, 5 MB.']],
            ['cells' => ['Có một dòng sai thì không nhập dòng nào. Sinh viên không thể sửa dữ liệu này.']],
        ]);
        $bytes = $writer->toString();
        header('Content-Type: ' . XlsxWriter::MIME);
        header('Content-Disposition: attachment; filename="academic-records' . (($_GET['data'] ?? '') === '1' ? '' : '-template') . '.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
    }
}
