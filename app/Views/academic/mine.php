<?php
/**
 * Sinh viên xem dữ liệu học tập chính thức của mình (chỉ đọc) và kết quả xét điều kiện tham gia từng đợt.
 */
use App\Services\EligibilityEvaluator;

$pageTitle = 'Học vụ & điều kiện tham gia';
$pageHeading = 'Học vụ & điều kiện tham gia';
$pageDescription = 'Dữ liệu học tập chính thức do nhà trường cập nhật; kết quả xét điều kiện tham gia các đợt đang mở';
$activePage = 'my-academic';
require dirname(__DIR__) . '/layouts/header.php';
$escape = static fn(mixed $v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES, 'UTF-8');
$badge = [EligibilityEvaluator::ELIGIBLE => ['bg-green-lt', 'Đủ điều kiện'], EligibilityEvaluator::INELIGIBLE => ['bg-red-lt', 'Chưa đủ điều kiện'], EligibilityEvaluator::MISSING => ['bg-yellow-lt', 'Thiếu dữ liệu để xét']];
?>
<div class="container-xl my-4">
    <section class="card mb-3" data-academic-record>
        <div class="card-header"><h2 class="card-title">Dữ liệu học tập chính thức</h2></div>
        <div class="card-body">
            <?php if ($record === null): ?>
                <div class="text-secondary">Nhà trường chưa cập nhật dữ liệu học tập của bạn. Vui lòng liên hệ Phòng Đào tạo nếu cần.</div>
            <?php else: ?>
                <div class="row g-3">
                    <div class="col-6 col-md-2"><div class="text-secondary small">Ngành</div><strong><?= $escape($record['major'] ?: '—') ?></strong></div>
                    <div class="col-6 col-md-2"><div class="text-secondary small">Khóa</div><strong><?= $escape($record['cohort'] ?: '—') ?></strong></div>
                    <div class="col-6 col-md-2"><div class="text-secondary small">Lớp</div><strong><?= $escape($record['class_name'] ?: '—') ?></strong></div>
                    <div class="col-6 col-md-2"><div class="text-secondary small">Tín chỉ tích lũy</div><strong data-credits><?= (int)$record['credits_earned'] ?></strong></div>
                    <div class="col-6 col-md-2"><div class="text-secondary small">GPA</div><strong><?= $escape($record['gpa'] ?? '—') ?></strong></div>
                    <div class="col-6 col-md-2"><div class="text-secondary small">Trạng thái</div><strong><?= $escape($statuses[$record['academic_status']] ?? $record['academic_status']) ?></strong></div>
                </div>
                <?php if ($record['completed_courses']): ?><div class="small text-secondary mt-2">Học phần đã hoàn thành: <?= $escape(implode(', ', $record['completed_courses'])) ?></div><?php endif; ?>
                <div class="small text-secondary mt-2">Cập nhật: <?= $escape($record['updated_at']) ?>. Sinh viên chỉ được xem; dữ liệu do Quản trị viên nhập từ hệ thống đào tạo.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="card-title">Điều kiện tham gia các đợt đang mở</h2></div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table" data-eligibility-mine>
                <thead><tr><th>Đợt</th><th>Kết quả hệ thống xét</th><th>Danh sách chính thức</th><th>Lý do / ghi chú</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row): $st = $row['status']; [$cls, $label] = $badge[$st['evaluation']] ?? ['', $st['evaluation']]; ?>
                    <tr data-period-id="<?= (int)$row['period']['id'] ?>">
                        <td><?= $escape($row['period']['code']) ?><div class="small text-secondary"><?= $escape($row['period']['name']) ?></div></td>
                        <td><?= !empty($st['in_scope']) || !empty($st['enrolled']) ? '<span class="badge ' . $cls . '">' . $escape($label) . '</span>' : '<span class="badge bg-secondary-lt">Ngoài phạm vi đợt</span>' ?></td>
                        <td><?= !empty($st['enrolled']) ? ($row['blocked'] === null ? '<span class="badge bg-green-lt">Đã xác nhận</span>' : '<span class="badge bg-orange-lt">Đã xác nhận nhưng đang bị chặn</span>')
                            . (!empty($st['exception_reason']) ? '<div class="small text-secondary">Ngoại lệ: ' . $escape($st['exception_reason']) . '</div>' : '') : '<span class="text-secondary">Chưa có tên</span>' ?></td>
                        <td class="small"><?= $escape($row['blocked'] ?? implode(' ', $st['reasons'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="4" class="text-secondary">Hiện không có đợt nào đang mở.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
