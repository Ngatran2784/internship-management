<?php
/**
 * Tab "Giảng viên & chỉ tiêu" — đợt đồ án.
 * Hồ sơ chuyên môn (giảng viên tự khai), đề xuất chỉ tiêu (giảng viên gửi), chỉ tiêu chính thức (Trưởng bộ môn xác nhận)
 * và đề tài hướng dẫn. Không phải "nguyện vọng" của giảng viên.
 */
$lecturerProfiles = $input['profiles']['lecturer'] ?? [];
$supervised = [];
foreach ($s['topics'] as $topic) {
    if ($topic['status'] === 'approved' && $topic['supervisor_id']) {
        $supervised[(int)$topic['supervisor_id']][] = $topic;
    }
}
$unsupervised = array_values(array_filter($s['topics'], static fn(array $t): bool => $t['status'] === 'approved' && !$t['supervisor_id']));
$lecturerIds = array_unique(array_merge(array_keys($input['quota']), array_keys($requests ?? []), array_keys($supervised)));
usort($lecturerIds, static fn(int $a, int $b): int => strcmp($name('lecturer', $a), $name('lecturer', $b)));
?>
<?php if ($canEdit): ?>
    <section class="ah-card ah-actions">
        <div class="ah-card-head"><div>
            <h2 class="ah-card-title"><i class="ti ti-adjustments" aria-hidden="true"></i>Chỉ tiêu và giảng viên hướng dẫn</h2>
            <p class="ah-card-desc">Xác nhận chỉ tiêu chính thức cho giảng viên và chỉ định giảng viên hướng dẫn chính cho đề tài.</p>
        </div></div>
        <div class="ah-grid-2 ah-grid-tight">
            <form method="post" action="<?= $h($url) ?>" class="ah-form-stack">
                <?php $hidden('quota') ?>
                <label class="ah-field"><span>Giảng viên</span>
                    <select class="form-select" name="lecturer_id" required>
                        <option value="">Chọn giảng viên</option>
                        <?php foreach ($users['lecturer'] as $id => $lecturer): ?>
                            <option value="<?= (int)$id ?>"><?= $h($lecturer['full_name']) ?> — chỉ tiêu: <?= isset($input['quota'][$id]) ? (int)$input['quota'][$id] : 'chưa xác nhận' ?> · đề xuất: <?= isset($requests[$id]) ? (int)$requests[$id] : 'chưa gửi' ?></option>
                        <?php endforeach; ?>
                    </select></label>
                <label class="ah-field"><span>Chỉ tiêu chính thức</span><input name="slots" class="form-control" type="number" min="0" max="65535" required></label>
                <div><button class="btn btn-primary">Lưu chỉ tiêu</button></div>
            </form>
            <form method="post" action="<?= $h($url) ?>" class="ah-form-stack">
                <?php $hidden('supervisor') ?>
                <label class="ah-field"><span>Đề tài</span>
                    <select name="topic_id" class="form-select" required>
                        <option value="">Chọn đề tài</option>
                        <?php foreach ($s['topics'] as $topic): ?>
                            <option value="<?= (int)$topic['id'] ?>"><?= $h($topic['name']) ?> — <?= $topic['supervisor_id'] ? $h($name('lecturer', (int)$topic['supervisor_id'])) : 'chưa chỉ định' ?></option>
                        <?php endforeach; ?>
                    </select></label>
                <label class="ah-field"><span>Giảng viên hướng dẫn chính</span>
                    <select name="lecturer_id" class="form-select" required>
                        <option value="">Chọn giảng viên</option><?php $userOptions('lecturer', array_keys($users['lecturer'])) ?>
                    </select></label>
                <div><button class="btn btn-primary">Chỉ định hướng dẫn</button></div>
            </form>
        </div>
    </section>
<?php endif; ?>

<section class="ah-card" data-ah-filter-scope>
    <div class="ah-card-head">
        <div>
            <h2 class="ah-card-title"><i class="ti ti-users-group" aria-hidden="true"></i>Giảng viên & chỉ tiêu</h2>
            <p class="ah-card-desc">Chuyên môn do giảng viên tự khai. Đề xuất chỉ tiêu là đề nghị của giảng viên; chỉ tiêu chính thức do Trưởng bộ môn xác nhận. "Còn lại" đã trừ các phân công được giữ.</p>
        </div>
        <span class="ah-badge ah-badge-blue"><?= count($lecturerIds) ?> giảng viên</span>
    </div>
    <div class="ah-toolbar">
        <label class="ah-search"><i class="ti ti-search" aria-hidden="true"></i><span class="visually-hidden">Tìm giảng viên, chuyên môn hoặc đề tài</span>
            <input type="search" class="form-control" placeholder="Tìm giảng viên, chuyên môn hoặc đề tài" data-ah-search></label>
        <label class="ah-select"><span class="visually-hidden">Lọc theo chỉ tiêu</span>
            <select class="form-select" data-ah-status>
                <option value="">Tất cả giảng viên</option>
                <option value="confirmed">Đã có chỉ tiêu chính thức</option>
                <option value="unconfirmed">Chưa xác nhận chỉ tiêu</option>
                <option value="full">Hết chỉ tiêu</option>
            </select></label>
        <span class="ah-count" data-ah-count aria-live="polite"></span>
    </div>
    <div class="ah-table-wrap" tabindex="0" aria-label="Bảng giảng viên và chỉ tiêu, cuộn ngang khi màn hình hẹp">
        <table class="table ah-table" data-ah-table>
            <thead><tr><th>Giảng viên</th><th>Chuyên môn</th><th class="text-end">Đề tài hướng dẫn</th><th class="text-end">Đề xuất</th><th class="text-end">Chỉ tiêu chính thức</th><th class="text-end">Còn lại</th><th class="text-end">Chi tiết</th></tr></thead>
            <tbody>
            <?php foreach ($lecturerIds as $id): ?>
                <?php
                $profile = $lecturerProfiles[$id] ?? [];
                $expertise = implode(', ', array_merge($profile['fields'] ?? [], $profile['research'] ?? []));
                $hasQuota = isset($input['quota'][$id]);
                $left = $hasQuota ? max(0, (int)($input['remaining'][$id] ?? 0)) : null;
                $tags = [$hasQuota ? 'confirmed' : 'unconfirmed'];
                if ($hasQuota && $left === 0) {
                    $tags[] = 'full';
                }
                $topicsOf = $supervised[$id] ?? [];
                $detail = ['title' => $name('lecturer', $id), 'rows' => [['Mã giảng viên', $code('lecturer', $id)]]];
                foreach ($fields as $key => $label) {
                    if (!empty($profile[$key])) {
                        $detail['rows'][] = [$label, implode(', ', $profile[$key])];
                    }
                }
                if (!$profile) {
                    $detail['rows'][] = ['Hồ sơ chuyên môn', 'Giảng viên chưa khai báo'];
                }
                $detail['rows'][] = ['Đề xuất chỉ tiêu', isset($requests[$id]) ? (string)(int)$requests[$id] : 'Chưa gửi'];
                $detail['rows'][] = ['Chỉ tiêu chính thức', $hasQuota ? (string)(int)$input['quota'][$id] : 'Chưa xác nhận'];
                foreach ($topicsOf as $t) {
                    $proposed = $topicSlotRequests[(int)$t['id']] ?? null;
                    $detail['rows'][] = ['Đề tài ' . $t['code'], $t['name'] . ' · tối đa ' . (int)$t['max_students'] . ' sinh viên'
                        . ($proposed !== null ? ' · giảng viên đề xuất ' . (int)$proposed . ' (chưa chính thức)' : '')];
                }
                ?>
                <tr data-ah-row data-search="<?= $h(mb_strtolower($name('lecturer', $id) . ' ' . $code('lecturer', $id) . ' ' . $expertise . ' ' . implode(' ', array_column($topicsOf, 'name')), 'UTF-8')) ?>" data-status="<?= $h(implode(' ', $tags)) ?>">
                    <td><div class="ah-person"><span class="ah-avatar"><i class="ti ti-user" aria-hidden="true"></i></span><div><strong><?= $h($name('lecturer', $id)) ?></strong><small><?= $h($code('lecturer', $id)) ?></small></div></div></td>
                    <td><?= $expertise !== '' ? $h($expertise) : '<span class="ah-muted">Chưa khai báo</span>' ?></td>
                    <td class="text-end"><?= count($topicsOf) ?></td>
                    <td class="text-end"><?= isset($requests[$id]) ? (int)$requests[$id] : '<span class="ah-muted">Chưa gửi</span>' ?></td>
                    <td class="text-end"><?= $hasQuota ? (int)$input['quota'][$id] : '<span class="ah-badge ah-badge-amber">Chưa xác nhận</span>' ?></td>
                    <td class="text-end"><?= $left === null ? '<span class="ah-muted">—</span>' : '<span class="ah-badge ' . ($left > 0 ? 'ah-badge-green' : 'ah-badge-gray') . '">' . $left . '</span>' ?></td>
                    <td class="text-end"><button type="button" class="ah-icon-btn" data-bs-toggle="modal" data-bs-target="#ah-detail"
                            data-ah-detail="<?= $h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Xem hồ sơ chuyên môn của <?= $h($name('lecturer', $id)) ?>"><i class="ti ti-eye" aria-hidden="true"></i></button></td>
                </tr>
            <?php endforeach; ?>
            <tr data-ah-empty <?= $lecturerIds ? 'hidden' : '' ?>><td colspan="7" class="ah-empty-cell"><?= $lecturerIds ? 'Không có giảng viên phù hợp bộ lọc.' : 'Chưa có giảng viên được chỉ định hướng dẫn, gửi đề xuất hoặc được xác nhận chỉ tiêu trong đợt này.' ?></td></tr>
            </tbody>
        </table>
    </div>
    <?php require __DIR__ . '/_pagination.php'; ?>
    <?php if ($unsupervised): ?>
        <div class="ah-alert-warning"><i class="ti ti-alert-circle" aria-hidden="true"></i><?= count($unsupervised) ?> đề tài đã duyệt chưa có giảng viên hướng dẫn chính nên chưa được xét phân công.</div>
    <?php endif; ?>
</section>
