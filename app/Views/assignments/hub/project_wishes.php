<?php
/**
 * Tab "Nguyện vọng sinh viên" — đợt đồ án.
 * NV1–NV3, phương án dự phòng sinh viên đã đồng ý, giảng viên mong muốn và kết quả xét của giảng viên.
 * Trưởng bộ môn: quản lý danh sách đủ điều kiện và xác nhận trung lập (POST /project-matching, giữ nguyên quy tắc).
 */
$decisions = ['pending' => 'Chưa đánh giá', 'accepted' => 'Chấp nhận', 'low' => 'Chấp nhận, ưu tiên thấp',
    'rejected' => 'Từ chối', 'confirmed' => 'Bộ môn xác nhận trung lập'];
$decisionTone = ['pending' => 'ah-badge-gray', 'accepted' => 'ah-badge-green', 'low' => 'ah-badge-blue',
    'rejected' => 'ah-badge-red', 'confirmed' => 'ah-badge-violet'];
$studentProfiles = $input['profiles']['student'] ?? [];
$rows = [];
foreach ($input['eligible'] as $id) {
    $rows[$id] = ['eligible' => true, 'wishes' => [], 'fallbacks' => []];
}
foreach ($s['wishes'] as $w) {
    $rows[(int)$w['student_id']] ??= ['eligible' => false, 'wishes' => [], 'fallbacks' => []];
    $rows[(int)$w['student_id']]['wishes'][(int)$w['priority']] = (int)$w['topic_id'];
}
foreach ($s['fallbacks'] as $f) {
    $rows[(int)$f['student_id']] ??= ['eligible' => false, 'wishes' => [], 'fallbacks' => []];
    $rows[(int)$f['student_id']]['fallbacks'][] = (int)$f['topic_id'];
}
uksort($rows, static fn(int $a, int $b): int => [$code('student', $a), $a] <=> [$code('student', $b), $b]);
$decisionOf = static fn(int $student, int $topic): string => $input['preferences'][$student][$topic]['decision'] ?? 'pending';
?>
<?php if ($canEdit): ?>
    <section class="ah-card ah-actions">
        <div class="ah-card-head"><div>
            <h2 class="ah-card-title"><i class="ti ti-user-check" aria-hidden="true"></i>Danh sách sinh viên đủ điều kiện</h2>
            <p class="ah-card-desc">Chỉ sinh viên trong danh sách này được đăng ký và được xét phân công đồ án của đợt.</p>
        </div></div>
        <form method="post" action="<?= $h($url) ?>" class="ah-form-row">
            <?php $hidden('eligible') ?>
            <label class="ah-field"><span>Sinh viên</span>
                <select class="form-select" name="student_id" required>
                    <option value="">Chọn sinh viên</option>
                    <?php foreach ($users['student'] as $id => $student): ?>
                        <option value="<?= (int)$id ?>"><?= $h($student['username'] . ' · ' . $student['full_name']) ?><?= in_array($id, $input['eligible'], true) ? ' (đủ điều kiện)' : '' ?></option>
                    <?php endforeach; ?>
                </select></label>
            <div class="ah-form-buttons"><button class="btn btn-primary">Thêm vào danh sách</button><button class="btn btn-outline-secondary" name="remove" value="1">Bỏ khỏi danh sách</button></div>
        </form>
    </section>
<?php endif; ?>

<section class="ah-card" data-ah-filter-scope>
    <div class="ah-card-head">
        <div>
            <h2 class="ah-card-title"><i class="ti ti-list-numbers" aria-hidden="true"></i>Nguyện vọng sinh viên</h2>
            <p class="ah-card-desc">Nguyện vọng chính (NV1–NV3), đề tài dự phòng sinh viên đã đồng ý và giảng viên mong muốn. Nhãn cạnh đề tài là kết quả xét của giảng viên hướng dẫn.</p>
        </div>
        <span class="ah-badge ah-badge-blue"><?= count($rows) ?> sinh viên</span>
    </div>
    <div class="ah-toolbar">
        <label class="ah-search"><i class="ti ti-search" aria-hidden="true"></i><span class="visually-hidden">Tìm sinh viên hoặc đề tài</span>
            <input type="search" class="form-control" placeholder="Tìm mã sinh viên, họ tên hoặc đề tài" data-ah-search value="<?= $h($filters['keyword'] ?? '') ?>"></label>
        <label class="ah-select"><span class="visually-hidden">Lọc theo tình trạng đăng ký</span>
            <select class="form-select" data-ah-status>
                <option value="">Tất cả sinh viên</option>
                <option value="registered">Đã đăng ký nguyện vọng</option>
                <option value="not-registered">Chưa đăng ký</option>
                <option value="not-eligible">Ngoài danh sách đủ điều kiện</option>
            </select></label>
        <span class="ah-count" data-ah-count aria-live="polite"></span>
    </div>
    <div class="ah-table-wrap" tabindex="0" aria-label="Bảng nguyện vọng đồ án, cuộn ngang khi màn hình hẹp">
        <table class="table ah-table" data-ah-table>
            <thead><tr><th>Sinh viên</th><th>Nguyện vọng 1</th><th>Nguyện vọng 2</th><th>Nguyện vọng 3</th><th>Dự phòng</th><th>GV mong muốn</th><th class="text-end">Chi tiết</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $student => $row): ?>
                <?php
                $preferred = (int)($studentProfiles[$student]['preferred_lecturer'] ?? 0);
                $preferredName = $preferred ? $name('lecturer', $preferred) : '';
                $tags = [$row['wishes'] ? 'registered' : 'not-registered'];
                if (!$row['eligible']) {
                    $tags[] = 'not-eligible';
                }
                $topicText = implode(' ', array_map($topicName, array_merge(array_values($row['wishes']), $row['fallbacks'])));
                $detail = ['title' => 'Nguyện vọng của ' . $name('student', $student), 'rows' => [
                    ['Mã sinh viên', $code('student', $student)], ['Họ và tên', $name('student', $student)],
                    ['Danh sách đủ điều kiện', $row['eligible'] ? 'Có' : 'Không'],
                ]];
                for ($i = 1; $i <= 3; $i++) {
                    if (isset($row['wishes'][$i])) {
                        $t = $row['wishes'][$i];
                        $detail['rows'][] = ['Nguyện vọng ' . $i, $topicName($t) . ' — ' . $decisions[$decisionOf($student, $t)]];
                    }
                }
                foreach ($row['fallbacks'] as $t) {
                    $detail['rows'][] = ['Dự phòng', $topicName($t) . ' — ' . $decisions[$decisionOf($student, $t)]];
                }
                $detail['rows'][] = ['Giảng viên mong muốn', $preferredName ?: 'Chưa chọn'];
                foreach (['fields' => 'Lĩnh vực quan tâm', 'skills' => 'Kỹ năng'] as $key => $label) {
                    if (!empty($studentProfiles[$student][$key])) {
                        $detail['rows'][] = [$label, implode(', ', $studentProfiles[$student][$key])];
                    }
                }
                ?>
                <tr data-ah-row data-search="<?= $h(mb_strtolower($code('student', $student) . ' ' . $name('student', $student) . ' ' . $topicText . ' ' . $preferredName, 'UTF-8')) ?>" data-status="<?= $h(implode(' ', $tags)) ?>">
                    <td><div class="ah-person"><span class="ah-avatar"><i class="ti ti-user" aria-hidden="true"></i></span><div><strong><?= $h($code('student', $student)) ?></strong><small><?= $h($name('student', $student)) ?></small>
                        <?php if (!$row['eligible']): ?><span class="ah-badge ah-badge-amber">Ngoài danh sách đủ điều kiện</span><?php endif; ?></div></div></td>
                    <?php for ($i = 1; $i <= 3; $i++): ?>
                        <td><?php if (isset($row['wishes'][$i])): $t = $row['wishes'][$i]; $d = $decisionOf($student, $t); ?>
                            <div class="ah-cell-title"><?= $h($topicName($t)) ?></div>
                            <span class="ah-badge <?= $h($decisionTone[$d]) ?>"><?= $h($decisions[$d]) ?></span>
                        <?php else: ?><span class="ah-muted">Chưa chọn</span><?php endif; ?></td>
                    <?php endfor; ?>
                    <td><?php if ($row['fallbacks']): ?><?= $h(implode('; ', array_map($topicName, $row['fallbacks']))) ?><?php else: ?><span class="ah-muted">Không có</span><?php endif; ?></td>
                    <td><?= $preferredName !== '' ? $h($preferredName) : '<span class="ah-muted">Chưa chọn</span>' ?></td>
                    <td class="text-end"><button type="button" class="ah-icon-btn" data-bs-toggle="modal" data-bs-target="#ah-detail"
                            data-ah-detail="<?= $h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Xem chi tiết nguyện vọng của <?= $h($name('student', $student)) ?>"><i class="ti ti-eye" aria-hidden="true"></i></button></td>
                </tr>
            <?php endforeach; ?>
            <tr data-ah-empty <?= $rows ? 'hidden' : '' ?>><td colspan="7" class="ah-empty-cell"><?= $rows ? 'Không có sinh viên phù hợp bộ lọc.' : 'Đợt này chưa có sinh viên đủ điều kiện hoặc nguyện vọng.' ?></td></tr>
            </tbody>
        </table>
    </div>
    <?php require __DIR__ . '/_pagination.php'; ?>
</section>

<?php if ($canEdit): ?>
    <?php
    // Giữ nguyên biểu mẫu xác nhận trung lập của Trưởng bộ môn (trang đồ án cũ).
    require dirname(__DIR__, 2) . '/project_matching/reviews.php';
    ?>
<?php endif; ?>
