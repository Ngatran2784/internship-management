<?php
/** Tab "Tổng quan" — đợt thực tập. Số liệu lấy từ TopicAssignment::getStatistics() của đợt. */
$st = is_array($statistics ?? null) ? $statistics : [];
$active = (int)($st['active_assignments'] ?? 0);
$steps = [
    ['Sinh viên đăng ký nguyện vọng', (int)($st['total_registered'] ?? 0) > 0,
        (int)($st['total_registered'] ?? 0) . ' sinh viên đã đăng ký'],
    ['Tạo phương án / phân công', $active > 0,
        $active > 0 ? $active . ' phân công (' . (int)($st['draft_count'] ?? 0) . ' bản dự thảo)' : 'Chưa có phân công'],
    ['Công bố kết quả', (int)($st['published_count'] ?? 0) > 0,
        (int)($st['published_count'] ?? 0) > 0 ? (int)$st['published_count'] . ' phân công đã công bố' : 'Chưa công bố'],
];
?>
<div class="ah-grid-2">
    <section class="ah-card">
        <div class="ah-card-head"><h2 class="ah-card-title"><i class="ti ti-chart-donut" aria-hidden="true"></i>Tình hình phân công</h2></div>
        <dl class="ah-facts">
            <div><dt>Đề tài đã duyệt</dt><dd><?= (int)($st['total_approved_topics'] ?? 0) ?></dd></div>
            <div><dt>Tổng số suất của đề tài</dt><dd><?= (int)($st['total_capacity'] ?? 0) ?></dd></div>
            <div><dt>Đáp ứng nguyện vọng 1 / 2 / 3</dt><dd><?= (int)($st['nv1_count'] ?? 0) ?> / <?= (int)($st['nv2_count'] ?? 0) ?> / <?= (int)($st['nv3_count'] ?? 0) ?></dd></div>
            <div><dt>Tự động / Thủ công</dt><dd><?= (int)($st['auto_count'] ?? 0) ?> / <?= (int)($st['manual_count'] ?? 0) ?></dd></div>
            <div><dt>Bản dự thảo / Đã công bố</dt><dd><?= (int)($st['draft_count'] ?? 0) ?> / <?= (int)($st['published_count'] ?? 0) ?></dd></div>
        </dl>
    </section>
    <section class="ah-card">
        <div class="ah-card-head"><h2 class="ah-card-title"><i class="ti ti-route" aria-hidden="true"></i>Các bước trong đợt</h2></div>
        <ol class="ah-steps">
            <?php foreach ($steps as [$label, $done, $detail]): ?>
                <li class="<?= $done ? 'is-done' : '' ?>">
                    <span class="ah-step-icon"><i class="ti <?= $done ? 'ti-check' : 'ti-clock' ?>" aria-hidden="true"></i></span>
                    <span><strong><?= $h($label) ?></strong><small><?= $h($detail) ?></small></span>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($canEdit): ?>
            <div class="ah-card-foot"><a class="btn btn-primary" href="<?= $h($hubUrl(['period_id' => $currentPeriod, 'tab' => 'results'])) ?>"><i class="ti ti-arrow-right me-1" aria-hidden="true"></i>Đến kết quả và thao tác phân công</a></div>
        <?php endif; ?>
    </section>
</div>
