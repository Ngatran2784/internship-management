<?php
/**
 * Tab "Giảng viên & chỉ tiêu" — đợt thực tập.
 * Thực tập không có chỉ tiêu riêng theo giảng viên: số suất tính theo từng đề tài đã duyệt
 * (TopicAssignment::getApprovedTopicsWithSlots), giảng viên là GVHD của đề tài.
 */
$byLecturer = [];
foreach ($approvedTopics ?? [] as $topic) {
    $id = (int)($topic['lecturer_id'] ?? 0);
    $byLecturer[$id] ??= ['name' => $topic['lecturer_name'] ?? 'Chưa xác định', 'topics' => [], 'capacity' => 0, 'assigned' => 0, 'free' => 0];
    $byLecturer[$id]['topics'][] = $topic;
    $byLecturer[$id]['capacity'] += (int)$topic['max_students'];
    $byLecturer[$id]['assigned'] += (int)$topic['assigned_count'];
    $byLecturer[$id]['free'] += (int)$topic['remaining_slots'];
}
uasort($byLecturer, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
?>
<section class="ah-card" data-ah-filter-scope>
    <div class="ah-card-head">
        <div>
            <h2 class="ah-card-title"><i class="ti ti-users-group" aria-hidden="true"></i>Giảng viên & số suất theo đề tài</h2>
            <p class="ah-card-desc">Đợt thực tập không dùng chỉ tiêu riêng cho từng giảng viên; số suất là số sinh viên tối đa của các đề tài đã duyệt mà giảng viên hướng dẫn.</p>
        </div>
        <span class="ah-badge ah-badge-blue"><?= count($byLecturer) ?> giảng viên</span>
    </div>
    <div class="ah-toolbar">
        <label class="ah-search"><i class="ti ti-search" aria-hidden="true"></i><span class="visually-hidden">Tìm giảng viên hoặc đề tài</span>
            <input type="search" class="form-control" placeholder="Tìm giảng viên hoặc đề tài" data-ah-search></label>
        <span class="ah-count" data-ah-count aria-live="polite"></span>
    </div>
    <div class="ah-table-wrap" tabindex="0" aria-label="Bảng giảng viên, cuộn ngang khi màn hình hẹp">
        <table class="table ah-table" data-ah-table>
            <thead><tr><th>Giảng viên hướng dẫn</th><th class="text-end">Đề tài đã duyệt</th><th class="text-end">Tổng suất</th><th class="text-end">Đã phân công</th><th class="text-end">Còn trống</th><th class="text-end">Chi tiết</th></tr></thead>
            <tbody>
            <?php foreach ($byLecturer as $lecturer): ?>
                <?php
                $detail = ['title' => 'Đề tài của ' . $lecturer['name'], 'rows' => array_map(static fn(array $t): array => [
                    $t['topic_code'], $t['topic_name'] . ' · ' . (int)$t['assigned_count'] . '/' . (int)$t['max_students'] . ' suất'], $lecturer['topics'])];
                $search = mb_strtolower($lecturer['name'] . ' ' . implode(' ', array_map(static fn(array $t): string => $t['topic_code'] . ' ' . $t['topic_name'], $lecturer['topics'])), 'UTF-8');
                ?>
                <tr data-ah-row data-search="<?= $h($search) ?>" data-status="">
                    <td><div class="ah-person"><span class="ah-avatar"><i class="ti ti-user" aria-hidden="true"></i></span><div><strong><?= $h($lecturer['name']) ?></strong><small><?= $h(implode(', ', array_column($lecturer['topics'], 'topic_code'))) ?></small></div></div></td>
                    <td class="text-end"><?= count($lecturer['topics']) ?></td>
                    <td class="text-end"><?= (int)$lecturer['capacity'] ?></td>
                    <td class="text-end"><?= (int)$lecturer['assigned'] ?></td>
                    <td class="text-end"><span class="ah-badge <?= $lecturer['free'] > 0 ? 'ah-badge-green' : 'ah-badge-gray' ?>"><?= (int)$lecturer['free'] ?></span></td>
                    <td class="text-end"><button type="button" class="ah-icon-btn" data-bs-toggle="modal" data-bs-target="#ah-detail"
                            data-ah-detail="<?= $h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Xem đề tài của <?= $h($lecturer['name']) ?>"><i class="ti ti-eye" aria-hidden="true"></i></button></td>
                </tr>
            <?php endforeach; ?>
            <tr data-ah-empty <?= $byLecturer ? 'hidden' : '' ?>><td colspan="6" class="ah-empty-cell"><?= $byLecturer ? 'Không có giảng viên phù hợp bộ lọc.' : 'Đợt này chưa có đề tài được duyệt nên chưa có giảng viên hướng dẫn.' ?></td></tr>
            </tbody>
        </table>
    </div>
    <?php require __DIR__ . '/_pagination.php'; ?>
</section>
