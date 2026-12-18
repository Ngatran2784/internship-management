<?php
/** Điều kiện tham gia và mốc thời gian của đợt. Biến: $rulesValues (array), $scheduleValues (array), $escape. */
use App\Services\EligibilityEvaluator;
use App\Models\InternshipPeriod;

$rv = array_replace(EligibilityEvaluator::DEFAULT_RULES, $rulesValues ?? []);
$sv = $scheduleValues ?? [];
$join = static fn($v): string => is_array($v) ? implode(', ', $v) : (string)$v;
$scheduleLabels = ['registration_start' => 'Mở đăng ký nguyện vọng', 'registration_end' => 'Đóng đăng ký nguyện vọng', 'assignment_start' => 'Bắt đầu phân công',
    'assignment_end' => 'Kết thúc phân công', 'report_due' => 'Hạn nộp báo cáo', 'evaluation_end' => 'Kết thúc đánh giá', 'publish_date' => 'Công bố kết quả'];
?>
<div class="col-12" id="eligibility-rules"><hr class="my-2"><h4 class="mb-1">Điều kiện tham gia đợt</h4>
    <p class="text-secondary small mb-0">Hệ thống tự xét sinh viên theo các điều kiện này và dữ liệu học tập chính thức. Để trống nghĩa là không yêu cầu. Danh sách nhập cách nhau bằng dấu phẩy.</p></div>
<?php foreach (['majors' => 'Ngành học', 'cohorts' => 'Khóa học', 'classes' => 'Lớp'] as $key => $label): ?>
    <div class="col-md-4"><label class="form-label" for="rules-<?= $key ?>"><?= $label ?></label>
        <input class="form-control" id="rules-<?= $key ?>" name="rules[<?= $key ?>]" maxlength="500" value="<?= $escape($join($rv[$key])) ?>" placeholder="Tất cả"></div>
<?php endforeach; ?>
<div class="col-md-3"><label class="form-label" for="rules-program">Tổng tín chỉ toàn chương trình</label><input class="form-control" type="number" min="1" max="400" id="rules-program" name="rules[program_credits]" value="<?= $escape($rv['program_credits']) ?>"></div>
<div class="col-md-3"><label class="form-label" for="rules-min-credits">Tín chỉ tích lũy tối thiểu</label><input class="form-control" type="number" min="0" max="400" id="rules-min-credits" name="rules[min_credits]" value="<?= $escape($rv['min_credits']) ?>"></div>
<div class="col-md-3"><label class="form-label" for="rules-ratio">Hoặc tỷ lệ tín chỉ tối thiểu (%)</label><input class="form-control" type="number" min="0" max="100" step="0.1" id="rules-ratio" name="rules[min_credit_ratio]" value="<?= $escape($rv['min_credit_ratio']) ?>"></div>
<div class="col-md-3"><label class="form-label" for="rules-gpa">GPA tối thiểu (thang 4)</label><input class="form-control" type="number" min="0" max="4" step="0.01" id="rules-gpa" name="rules[min_gpa]" value="<?= $escape($rv['min_gpa']) ?>"></div>
<div class="col-md-6"><label class="form-label" for="rules-prereq">Học phần tiên quyết (mã học phần)</label><input class="form-control" id="rules-prereq" name="rules[prerequisites]" maxlength="500" value="<?= $escape($join($rv['prerequisites'])) ?>"></div>
<div class="col-md-6"><label class="form-label" for="rules-block">Học phần tương ứng (đã hoàn thành thì không tham gia nữa)</label><input class="form-control" id="rules-block" name="rules[completed_blocks]" maxlength="500" value="<?= $escape($join($rv['completed_blocks'])) ?>"></div>
<div class="col-12"><span class="form-label d-block">Trạng thái học tập được tham gia</span>
    <?php foreach (EligibilityEvaluator::ACADEMIC_STATUSES as $code => $label): ?>
        <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="rules[allowed_statuses][]" value="<?= $code ?>" <?= in_array($code, $rv['allowed_statuses'], true) ? 'checked' : '' ?>><span class="form-check-label"><?= $escape($label) ?></span></label>
    <?php endforeach; ?></div>
<div class="col-12"><hr class="my-2"><h4 class="mb-1">Mốc thời gian của đợt</h4>
    <p class="text-secondary small mb-0">Để trống thì dùng ngày bắt đầu/kết thúc của đợt. Thời gian đăng ký nguyện vọng áp dụng cho sinh viên.</p></div>
<?php foreach ($scheduleLabels as $key => $label): ?>
    <div class="col-md-3"><label class="form-label" for="schedule-<?= $key ?>"><?= $label ?></label><input class="form-control" type="datetime-local" id="schedule-<?= $key ?>" name="schedule[<?= $key ?>]" value="<?= $escape($sv[$key] ?? '') ?>"></div>
<?php endforeach; ?>
