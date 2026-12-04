<?php
use App\Models\InternshipLog;
use App\Models\InternshipReport;

$pageTitle = 'Tiến độ sinh viên';
require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="container-xl">
    <div class="card card-body mb-3">
        <h2><?= $escape($student['full_name']) ?></h2>
        <p class="mb-0"><?= $escape($assignment['topic_name']) ?> · <?= $escape($assignment['period_name']) ?></p>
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
