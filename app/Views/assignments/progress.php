<?php
use App\Models\InternshipLog;
use App\Models\InternshipReport;

$pageTitle = 'Tiến độ sinh viên';
require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="container-xl">
    <div class="card card-body mb-3">
        <h2><?= $escape($student['full_name']) ?></h2>
        <p class="mb-1"><?= $escape($assignment['topic_name']) ?> · <?= $escape($assignment['period_name']) ?></p>
        <p class="mb-1 text-secondary">Giảng viên hướng dẫn: <?= $escape($assignment['lecturer_name'] ?? '—') ?> · Giảng viên phản biện: <?= $escape($assignment['reviewer_name'] ?? 'Chưa phân công') ?></p>
        <?php
            $totalMilestones = count($milestones);
            $completed = count(array_filter($milestones, static fn(array $m): bool => ($m['student_progress_state'] ?? '') === 'completed'));
            $overdue   = count(array_filter($milestones, static fn(array $m): bool => ($m['student_progress_state'] ?? '') === 'overdue'));
            $rate      = $totalMilestones > 0 ? (int)round($completed * 100 / $totalMilestones) : 0;
        ?>
        <p class="mb-0"><span class="badge bg-blue-lt text-blue">Hoàn thành <?= $completed ?>/<?= $totalMilestones ?> mốc (<?= $rate ?>%)</span>
            <?php if ($overdue > 0): ?><span class="badge bg-red-lt text-red">Quá hạn <?= $overdue ?> mốc</span><?php endif; ?>
            <?php if (!empty($readOnlyView)): ?><span class="badge bg-secondary-lt text-secondary">Chỉ xem</span><?php endif; ?></p>
    </div>
    <section class="card mb-3">
        <h3 class="card-header">Mốc và tình trạng báo cáo</h3>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Mốc</th><th>Hạn nộp</th><th>Trạng thái báo cáo</th></tr></thead>
            <tbody><?php foreach ($milestones as $milestone): ?>
                <tr><td><?= $escape($milestone['title']) ?></td><td><?= $escape($milestone['due_date']) ?></td>
                    <td><?= $escape(InternshipReport::STATUS_LABELS[$milestone['report_status'] ?? ''] ?? 'Chưa nộp') ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
    <section class="card">
        <h3 class="card-header">Nhật ký đã gửi</h3>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Tuần</th><th>Ngày</th><th>Trạng thái</th></tr></thead>
            <tbody><?php foreach ($logs as $log): ?>
                <tr><td><?= (int)$log['week_number'] ?></td><td><?= $escape($log['log_date']) ?></td>
                    <td><?= $escape(InternshipLog::STATUS_LABELS[$log['status']] ?? '') ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
