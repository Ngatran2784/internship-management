<?php
use App\Models\PeriodEligibility;
use App\Services\EligibilityEvaluator;

$eligibilitySummary = PeriodEligibility::summary(PeriodEligibility::evaluate((int)$period['id']));
$eligibilityRules = PeriodEligibility::rules((int)$period['id']);
$periodSchedule = json_decode((string)($period['schedule'] ?? ''), true) ?: [];
$scheduleLabels = ['registration_start' => 'Mở đăng ký nguyện vọng', 'registration_end' => 'Đóng đăng ký nguyện vọng', 'assignment_start' => 'Bắt đầu phân công',
    'assignment_end' => 'Kết thúc phân công', 'report_due' => 'Hạn nộp báo cáo', 'evaluation_end' => 'Kết thúc đánh giá', 'publish_date' => 'Công bố kết quả'];
?>
<section class="card shadow-sm mt-4" id="eligible-students" aria-labelledby="eligible-title">
    <div class="card-header"><h3 class="card-title" id="eligible-title">Điều kiện tham gia và danh sách đủ điều kiện</h3></div>
    <div class="card-body">
        <p class="text-secondary small">Hệ thống tự xét sinh viên theo điều kiện của đợt và dữ liệu học tập chính thức. Trưởng bộ môn xác nhận danh sách; không cần thêm từng sinh viên.</p>
        <div class="row g-2 mb-3">
            <?php foreach (['auto_eligible' => 'Đủ điều kiện', 'auto_ineligible' => 'Chưa đủ điều kiện', 'auto_missing' => 'Thiếu dữ liệu để xét', 'eligible' => 'Đã xác nhận'] as $key => $label): ?>
                <div class="col-6 col-xl-3"><div class="border rounded p-2"><div class="text-secondary small"><?= $escape($label) ?></div><strong class="fs-2"><?= (int)$eligibilitySummary[$key] ?></strong></div></div>
            <?php endforeach; ?>
        </div>
        <dl class="row small mb-3">
            <dt class="col-sm-4">Ngành / Khóa / Lớp</dt><dd class="col-sm-8"><?= $escape(implode(', ', $eligibilityRules['majors']) ?: 'Tất cả') ?> / <?= $escape(implode(', ', $eligibilityRules['cohorts']) ?: 'Tất cả') ?> / <?= $escape(implode(', ', $eligibilityRules['classes']) ?: 'Tất cả') ?></dd>
            <dt class="col-sm-4">Tín chỉ</dt><dd class="col-sm-8"><?= $eligibilityRules['program_credits'] ? 'Toàn chương trình ' . (int)$eligibilityRules['program_credits'] . '; ' : '' ?><?= $eligibilityRules['min_credits'] !== null ? 'tối thiểu ' . (int)$eligibilityRules['min_credits'] : '' ?><?= $eligibilityRules['min_credit_ratio'] !== null ? ' (≥ ' . $escape($eligibilityRules['min_credit_ratio']) . '%)' : '' ?><?= $eligibilityRules['min_credits'] === null && $eligibilityRules['min_credit_ratio'] === null ? 'Không yêu cầu' : '' ?></dd>
            <dt class="col-sm-4">GPA tối thiểu</dt><dd class="col-sm-8"><?= $eligibilityRules['min_gpa'] === null ? 'Không yêu cầu' : $escape($eligibilityRules['min_gpa']) ?></dd>
            <dt class="col-sm-4">Học phần tiên quyết</dt><dd class="col-sm-8"><?= $escape(implode(', ', $eligibilityRules['prerequisites']) ?: 'Không có') ?></dd>
            <dt class="col-sm-4">Trạng thái học tập</dt><dd class="col-sm-8"><?= $escape(implode(', ', array_map(static fn($c) => EligibilityEvaluator::ACADEMIC_STATUSES[$c] ?? $c, $eligibilityRules['allowed_statuses']))) ?></dd>
            <?php foreach ($scheduleLabels as $key => $label): if (!empty($periodSchedule[$key])): ?>
                <dt class="col-sm-4"><?= $escape($label) ?></dt><dd class="col-sm-8"><?= $escape(str_replace('T', ' ', $periodSchedule[$key])) ?></dd>
            <?php endif; endforeach; ?>
        </dl>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-primary" href="<?= $escape($baseUrl) ?>/periods/eligibility?period_id=<?= (int)$period['id'] ?>">Xem danh sách xét điều kiện</a>
            <a class="btn btn-outline-secondary" href="<?= $escape($baseUrl) ?>/periods/edit?id=<?= (int)$period['id'] ?>#eligibility-rules">Sửa điều kiện và mốc thời gian</a>
            <a class="btn btn-outline-secondary" href="<?= $escape($baseUrl) ?>/academic-records">Dữ liệu học tập</a>
        </div>
    </div>
</section>
