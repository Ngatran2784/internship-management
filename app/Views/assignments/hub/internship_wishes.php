<?php
/** Tab "Nguyện vọng sinh viên" — đợt thực tập: NV1–NV3 và trạng thái xét do quy trình đối sánh cập nhật. */
use App\Models\TopicWish;

$wishLabels = TopicWish::STATUS_LABELS;
$wishTone = ['pending' => 'ah-badge-amber', 'approved' => 'ah-badge-green', 'rejected' => 'ah-badge-gray'];
$byStudent = [];
foreach ($wishes ?? [] as $wish) {
    $id = (int)$wish['student_id'];
    $byStudent[$id] ??= ['code' => $wish['username'], 'name' => $wish['full_name'], 'items' => []];
    $byStudent[$id]['items'][(int)$wish['priority']] = $wish;
}
?>
<section class="ah-card" data-ah-filter-scope>
    <div class="ah-card-head">
        <div>
            <h2 class="ah-card-title"><i class="ti ti-list-numbers" aria-hidden="true"></i>Nguyện vọng sinh viên</h2>
            <p class="ah-card-desc">Mỗi sinh viên chọn tối đa ba nguyện vọng theo thứ tự ưu tiên. Trạng thái xét được cập nhật khi đối sánh và công bố.</p>
        </div>
        <span class="ah-badge ah-badge-blue"><?= count($byStudent) ?> sinh viên</span>
    </div>
    <div class="ah-toolbar">
        <label class="ah-search"><i class="ti ti-search" aria-hidden="true"></i><span class="visually-hidden">Tìm sinh viên hoặc đề tài</span>
            <input type="search" class="form-control" placeholder="Tìm mã sinh viên, họ tên hoặc đề tài" data-ah-search value="<?= $h($filters['keyword'] ?? '') ?>"></label>
        <label class="ah-select"><span class="visually-hidden">Lọc theo trạng thái nguyện vọng</span>
            <select class="form-select" data-ah-status>
                <option value="">Tất cả trạng thái</option>
                <?php foreach ($wishLabels as $key => $label): ?><option value="<?= $h($key) ?>"><?= $h($label) ?></option><?php endforeach; ?>
            </select></label>
        <span class="ah-count" data-ah-count aria-live="polite"></span>
    </div>
    <div class="ah-table-wrap" tabindex="0" aria-label="Bảng nguyện vọng, cuộn ngang khi màn hình hẹp">
        <table class="table ah-table" data-ah-table>
            <thead><tr><th>Sinh viên</th><th>Nguyện vọng 1</th><th>Nguyện vọng 2</th><th>Nguyện vọng 3</th><th class="text-end">Chi tiết</th></tr></thead>
            <tbody>
            <?php foreach ($byStudent as $student): ?>
                <?php
                $statuses = array_unique(array_column($student['items'], 'status'));
                $search = mb_strtolower($student['code'] . ' ' . $student['name'] . ' ' . implode(' ', array_map(
                    static fn(array $w): string => $w['topic_code'] . ' ' . $w['topic_name'], $student['items'])), 'UTF-8');
                $detail = ['title' => 'Nguyện vọng của ' . $student['name'], 'rows' => [['Mã sinh viên', $student['code']], ['Họ và tên', $student['name']]]];
                ?>
                <tr data-ah-row data-search="<?= $h($search) ?>" data-status="<?= $h(implode(' ', $statuses)) ?>">
                    <td><div class="ah-person"><span class="ah-avatar"><i class="ti ti-user" aria-hidden="true"></i></span><div><strong><?= $h($student['code']) ?></strong><small><?= $h($student['name']) ?></small></div></div></td>
                    <?php for ($i = 1; $i <= 3; $i++): $w = $student['items'][$i] ?? null; ?>
                        <td>
                            <?php if ($w): $detail['rows'][] = ['Nguyện vọng ' . $i, $w['topic_code'] . ' — ' . $w['topic_name'] . ' (' . ($wishLabels[$w['status']] ?? $w['status']) . ')']; ?>
                                <div class="ah-cell-title"><?= $h($w['topic_name']) ?></div>
                                <div class="ah-cell-sub"><?= $h($w['topic_code']) ?> · <span class="ah-badge <?= $h($wishTone[$w['status']] ?? 'ah-badge-gray') ?>"><?= $h($wishLabels[$w['status']] ?? $w['status']) ?></span></div>
                            <?php else: ?><span class="ah-muted">Chưa chọn</span><?php endif; ?>
                        </td>
                    <?php endfor; ?>
                    <td class="text-end"><button type="button" class="ah-icon-btn" data-bs-toggle="modal" data-bs-target="#ah-detail"
                            data-ah-detail="<?= $h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Xem chi tiết nguyện vọng của <?= $h($student['name']) ?>"><i class="ti ti-eye" aria-hidden="true"></i></button></td>
                </tr>
            <?php endforeach; ?>
            <tr data-ah-empty <?= $byStudent ? 'hidden' : '' ?>><td colspan="5" class="ah-empty-cell"><?= $byStudent ? 'Không có sinh viên phù hợp bộ lọc.' : 'Đợt này chưa có sinh viên đăng ký nguyện vọng.' ?></td></tr>
            </tbody>
        </table>
    </div>
    <?php require __DIR__ . '/_pagination.php'; ?>
</section>
