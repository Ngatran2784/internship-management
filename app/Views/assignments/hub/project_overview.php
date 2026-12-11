<?php
/** Tab "Tổng quan" — đợt đồ án. Các chỉ số giống khối "Tình trạng đầu vào theo đợt" của trang đồ án cũ. */
$enrolled = count(array_intersect($input['eligible'], array_keys($input['registered'])));
$counts = ['draft' => 0, 'published' => 0, 'cancelled' => 0];
$locked = 0;
foreach ($s['assignments'] as $row) {
    $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;
    if ($row['locked'] && $row['status'] !== 'cancelled') {
        $locked++;
    }
}
$runStates = ['preview' => 'Phương án xem trước (chưa duyệt)', 'approved' => 'Đã duyệt, chờ công bố', 'published' => 'Đã công bố'];
?>
<div class="ah-grid-2">
    <section class="ah-card">
        <div class="ah-card-head"><h2 class="ah-card-title"><i class="ti ti-database" aria-hidden="true"></i>Tình trạng đầu vào</h2></div>
        <dl class="ah-facts">
            <div><dt>Đủ điều kiện / đã đăng ký / chưa đăng ký</dt><dd><?= count($input['eligible']) ?> / <?= $enrolled ?> / <?= count($input['eligible']) - $enrolled ?></dd></div>
            <div><dt>Tổng suất của đề tài hợp lệ</dt><dd><?= array_sum(array_column($topics, 'max_students')) ?></dd></div>
            <div><dt>Tổng chỉ tiêu giảng viên đã xác nhận</dt><dd><?= array_sum($input['quota']) ?></dd></div>
            <div><dt>Suất đề tài còn lại / suất giảng viên còn lại</dt><dd><?= array_sum(array_map(static fn(int $n): int => max(0, $n), $input['topicRemaining'])) ?> / <?= array_sum(array_map(static fn(int $n): int => max(0, $n), $input['remaining'])) ?></dd></div>
            <div><dt>Sinh viên có lựa chọn hợp lệ chờ bố trí</dt><dd><?= count($input['options']) ?></dd></div>
            <div><dt>Phân công được giữ lại (đã công bố, khóa hoặc có lịch sử)</dt><dd><?= count($input['fixed']) ?></dd></div>
        </dl>
    </section>
    <section class="ah-card">
        <div class="ah-card-head"><h2 class="ah-card-title"><i class="ti ti-stack-2" aria-hidden="true"></i>Trạng thái phân công</h2></div>
        <dl class="ah-facts">
            <div><dt>Bản dự thảo</dt><dd><?= (int)$counts['draft'] ?></dd></div>
            <div><dt>Đã công bố</dt><dd><?= (int)$counts['published'] ?></dd></div>
            <div><dt>Đã hủy</dt><dd><?= (int)$counts['cancelled'] ?></dd></div>
            <div><dt>Bản nháp đã khóa</dt><dd><?= $locked ?></dd></div>
            <div><dt>Phân công ngoại lệ</dt><dd><?= count($exceptionIds ?? []) ?></dd></div>
            <?php if ($canEdit): ?>
                <div><dt>Phương án tối ưu gần nhất</dt><dd><?= $run ? 'Phiên bản ' . (int)$run['id'] . ' · ' . $h($runStates[$run['state']] ?? $run['state']) : 'Chưa chạy' ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($canEdit): ?>
            <div class="ah-card-foot"><a class="btn btn-primary" href="<?= $h($hubUrl(['period_id' => $currentPeriod, 'tab' => 'results'])) ?>"><i class="ti ti-arrow-right me-1" aria-hidden="true"></i>Đến phương án và kết quả phân công</a></div>
        <?php endif; ?>
    </section>
</div>
