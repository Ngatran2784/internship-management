<?php
/**
 * Tab "Kết quả phân công" — đợt đồ án (ProjectMatchingService).
 * Trưởng bộ môn: tạo phương án xem trước, duyệt (lưu bản nháp), công bố; điều chỉnh thủ công; ngoại lệ; khóa/hủy bản nháp; giao phản biện.
 * Các biểu mẫu giữ nguyên trường và hành động POST của trang đồ án cũ. Quản trị viên chỉ xem.
 */
$statusOf = $assignmentStatus;
$initialStatus = (string)($filters['status'] ?? '');
$reviewerName = static fn($id): string => $id ? $name('lecturer', (int)$id) : '';
$assignedStudents = [];
foreach ($s['assignments'] as $row) {
    if ($row['status'] !== 'cancelled') {
        $assignedStudents[(int)$row['student_id']] = true;
    }
}
$waiting = array_values(array_filter($input['eligible'], static fn(int $id): bool => !isset($assignedStudents[$id])));
?>
<?php if ($canEdit): ?>
<section class="ah-card ah-actions">
    <div class="ah-card-head"><div>
        <h2 class="ah-card-title"><i class="ti ti-route" aria-hidden="true"></i>Phương án phân công tự động</h2>
        <p class="ah-card-desc">Tạo phương án để xem xét trước khi lưu bản nháp và công bố.</p>
    </div></div>
    <div class="ah-action-row">
        <form method="post" action="<?= $escape($url) ?>"><?php $hidden('preview') ?>
            <?php if ($input['manual']): ?>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="release_manual" value="1" id="release-manual">
                    <label class="form-check-label" for="release-manual">Đưa <?= count($input['manual']) ?> bản nháp thủ công chưa khóa vào tái tối ưu</label></div>
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirm_release" value="1" id="confirm-release">
                    <label class="form-check-label" for="confirm-release">Tôi xác nhận các bản nháp này có thể bị thay đổi sau khi duyệt</label></div>
            <?php endif ?>
            <button class="btn btn-primary"><i class="ti ti-wand me-1" aria-hidden="true"></i>Tạo phương án phân công</button></form>
        <?php if ($run && $run['state'] !== 'published'): ?>
            <form method="post" action="<?= $escape($url) ?>">
                <?php $hidden($run['state'] === 'preview' ? 'approve' : 'publish') ?>
                <input type="hidden" name="run_id" value="<?= (int)$run['id'] ?>">
                <button class="btn btn-success"><?= $run['state'] === 'preview' ? 'Duyệt và lưu bản nháp' : 'Công bố kết quả' ?></button>
            </form>
        <?php endif ?>
    </div>
    <?php if ($run): $result=json_decode($run['result'],true,512,JSON_THROW_ON_ERROR); ?>
        <p class="mt-3">Phiên bản <?= (int)$run['id'] ?> · <?= ['preview'=>'Phương án xem trước','approved'=>'Đã duyệt, đã lưu bản nháp','published'=>'Đã công bố'][$run['state']] ?></p>
        <?php if (!empty($result['release_manual'])): ?><p class="text-warning">Bản chạy này đưa bản nháp thủ công chưa khóa vào tái tối ưu.</p><?php endif ?>
        <?php if (!empty($result['changes']) && $run['state'] === 'preview'): ?>
            <h3 class="h4">Thay đổi so với phân công hiện có (<?= count($result['changes']) ?>)</h3>
            <div class="ah-table-wrap" tabindex="0"><table class="table ah-table">
            <thead><tr><th>Sinh viên</th><th>Hiện tại</th><th>Sau khi duyệt</th></tr></thead><tbody>
            <?php foreach ($result['changes'] as $student=>$change): ?>
                <tr><td><?= $escape($name('student',(int)$student)) ?></td>
                    <td><?= $change['before'] ? $escape($topicName((int)$change['before']['topic_id']) . ($change['before']['method'] === 'manual' ? ' (thủ công)' : '')) : 'Chưa có' ?></td>
                    <td><?= $change['after'] ? $escape($topicName((int)$change['after']['topic_id'])) : 'Hủy bản nháp' ?></td></tr>
            <?php endforeach ?>
            </tbody></table></div>
        <?php endif ?>
        <p>NV1: <?= (int)$result['stats'][1] ?> · NV2: <?= (int)$result['stats'][2] ?> · NV3: <?= (int)$result['stats'][3] ?> · Dự phòng: <?= (int)$result['stats'][0] ?></p>
        <div class="ah-table-wrap" tabindex="0"><table class="table ah-table">
        <thead><tr><th>Sinh viên</th><th>Đề tài</th><th>Giảng viên</th><th>Lựa chọn</th></tr></thead><tbody>
        <?php foreach ($result['rows'] as $student=>$row): ?>
            <tr><td><?= $escape($name('student',(int)$student)) ?></td><td><?= $escape($topicName((int)$row['topic_id'])) ?></td>
                <td><?= $escape($name('lecturer',(int)$row['lecturer_id'])) ?></td><td><?= $row['priority'] ? 'NV' . (int)$row['priority'] : 'Dự phòng' ?></td></tr>
        <?php endforeach ?>
        </tbody></table></div>
        <?php if (!empty($result['compare'])): $cmp = $result['compare']; ?>
            <p>So với phiên bản <?= (int)$cmp['previous_run'] ?>: <?= (int)$cmp['before'] ?> → <?= (int)$cmp['after'] ?> sinh viên
                (thêm <?= count($cmp['added']) ?>, bớt <?= count($cmp['removed']) ?>, đổi đề tài <?= count($cmp['moved']) ?>).
                <?php if ($cmp['added']): ?>Thêm: <?= $escape(implode(', ', array_map(static fn($st) => $name('student', (int)$st), $cmp['added']))) ?>.<?php endif ?></p>
        <?php endif ?>
        <?php if ($result['missing']): ?>
            <h3 class="h4">Sinh viên cần hỗ trợ trong đợt (<?= count($result['missing']) ?>)</h3>
            <div class="ah-table-wrap" tabindex="0"><table class="table ah-table">
            <thead><tr><th>Sinh viên</th><th>Nguyên nhân chính</th><th>Nguyên nhân liên quan</th><th>Đề tài còn suất phù hợp (đề xuất)</th></tr></thead><tbody>
            <?php foreach ($result['missing'] as $student=>$why): $diag = $result['diagnosis'][$student] ?? null; ?>
                <tr><td><?= $escape($name('student',(int)$student)) ?></td>
                    <td><?= $escape($diag['primary']['label'] ?? $why) ?></td>
                    <td><?= $escape(implode('; ', array_column($diag['related'] ?? [], 'label'))) ?></td>
                    <td><?php foreach ($result['suggestions'][$student] ?? [] as $hint): ?>
                        <div><?= $escape($topicName((int)$hint['topic_id']) . ' · ' . $name('lecturer', (int)$hint['lecturer_id']) . ' · phù hợp ' . (int)$hint['score'] . '%') ?>
                            <?php if ($hint['why']): ?><small class="text-secondary">(<?= $escape(implode('; ', $hint['why'])) ?>)</small><?php endif ?></div>
                    <?php endforeach ?></td></tr>
            <?php endforeach ?>
            </tbody></table></div>
            <p class="text-secondary">Đề xuất chỉ để tham khảo: sinh viên cần đăng ký bổ sung hoặc chọn dự phòng, giảng viên xác nhận theo quy trình. Hệ thống không tự phân công vào đề tài hoặc giảng viên đã từ chối sinh viên.</p>
        <?php endif ?>
        <?php if (!empty($result['bottleneck'])): $bn = $result['bottleneck']; ?>
            <details class="ah-more">
            <summary>Thông tin mở rộng: vì sao còn sinh viên chưa xếp được</summary>
            <p class="text-secondary">Phương án được tính bằng thuật toán luồng chi phí nhỏ nhất: ưu tiên nguyện vọng cao hơn, đồng thời tuân thủ suất của từng đề tài và chỉ tiêu tổng của giảng viên.</p>
            <p><strong>Theo tính toán của hệ thống:</strong> <?= (int)$bn['exact']['students_with_valid_choice'] ?> sinh viên có lựa chọn hợp lệ,
                tối đa xếp được <?= (int)$bn['exact']['max_assignable'] ?>, thiếu <?= (int)$bn['exact']['deficit'] ?>;
                còn <?= (int)$bn['exact']['free_seats_total'] ?> suất trống dùng được.</p>
            <?php foreach ($bn['proposals']['groups'] ?? [] as $group): ?>
                <p>Nhóm tranh chấp: <?= (int)$group['students'] ?> sinh viên, cần thêm tối thiểu <?= (int)$group['deficit'] ?> suất trên
                    <?= $escape(implode(', ', array_merge($group['full_topics'], array_map(static fn($l) => 'GV ' . $l, $group['full_lecturers'])))) ?>.</p>
                <ul><?php foreach ($group['seats'] as $seat): ?>
                    <li><?= $escape($seat['topic'] . ' (' . $seat['lecturer'] . '): ' . $seat['waiting'] . ' sinh viên đang chờ'
                        . ($seat['topic_full'] ? ', đề tài hết suất' : '') . ($seat['lecturer_full'] ? ', giảng viên hết chỉ tiêu' : '')) ?></li>
                <?php endforeach ?></ul>
            <?php endforeach ?>
            <?php if (!empty($bn['proposals']['spare_lecturers'])): ?>
                <p><strong>Đề xuất cần trưởng bộ môn xem xét:</strong> giảng viên còn khả năng nhận thêm:
                    <?= $escape(implode(', ', array_map(static fn($s) => $s['lecturer'] . ' (' . $s['free'] . ')', array_slice($bn['proposals']['spare_lecturers'], 0, 8)))) ?>.</p>
            <?php endif ?>
            </details>
            <?php if (!empty($bn['proposals']['few_choice_students'])): ?>
                <p>Sinh viên có quá ít lựa chọn, nên đổi hoặc bổ sung nguyện vọng:
                    <?= $escape(implode(', ', array_map(static fn($st) => $name('student', (int)$st), $bn['proposals']['few_choice_students']))) ?>.</p>
            <?php endif ?>
        <?php endif ?>
    <?php endif ?>
</section>
<section class="ah-card ah-actions">
    <div class="ah-card-head"><div>
        <h2 class="ah-card-title"><i class="ti ti-hand-finger" aria-hidden="true"></i>Điều chỉnh thủ công và phân công ngoại lệ</h2>
        <p class="ah-card-desc">Điều chỉnh chỉ nhận cặp sinh viên – đề tài là lựa chọn hợp lệ và còn chỉ tiêu. Ngoại lệ dành cho sinh viên không có nguyện vọng hợp lệ, bắt buộc ghi lý do.</p>
    </div></div>
    <div class="ah-grid-2 ah-grid-tight">
    <form class="ah-form-card" method="post" action="<?= $escape($url) ?>">
        <div>
            <?php $hidden('manual') ?>
            <label class="form-label">Điều chỉnh thủ công
                <select name="student_id" class="form-select" required>
                    <option value="">Chọn sinh viên</option><?php $userOptions('student',$input['eligible']) ?>
                </select>
            </label>
            <select name="topic_id" class="form-select mb-2" aria-label="Đề tài phân công" required>
                <option value="">Chọn đề tài</option>
                <?php foreach ($topics as $id=>$topic): ?><option value="<?= $id ?>"><?= $escape($topic['name']) ?></option><?php endforeach ?>
            </select>
            <div><button class="btn btn-primary">Lưu phân công nháp</button></div>
        </div>
    </form>
    <?php
    // Sinh viên đủ điều kiện, chưa có phân công cố định và không còn lựa chọn hợp lệ.
    $exceptionStudents = array_values(array_filter($input['eligible'] ?? [], static fn(int $id): bool =>
        isset($users['student'][$id]) && !isset($input['protected'][$id]) && empty($input['details'][$id])));
    ?>
    <form class="ah-form-card" method="post" action="<?= $escape($url) ?>">
        <div>
            <?php $hidden('exception') ?>
            <div class="form-label">Phân công ngoại lệ (sinh viên không có nguyện vọng hợp lệ)</div>
            <?php if (empty($exceptionsReady)): ?>
                <div class="text-secondary small">Chưa cài đặt bảng phân công ngoại lệ (database/migrations/create_assignment_exceptions.sql).</div>
            <?php elseif ($exceptionStudents === []): ?>
                <div class="text-secondary small">Không có sinh viên đủ điều kiện nào thiếu nguyện vọng hợp lệ.</div>
            <?php else: ?>
                <select name="student_id" class="form-select mb-2" aria-label="Sinh viên cần phân công ngoại lệ" required>
                    <option value="">Chọn sinh viên</option><?php $userOptions('student', $exceptionStudents) ?>
                </select>
                <select name="topic_id" class="form-select mb-2" aria-label="Đề tài phân công ngoại lệ" required>
                    <option value="">Chọn đề tài (còn suất)</option>
                    <?php foreach ($topics as $id=>$topic): if (($input['topicRemaining'][$id] ?? 0) <= 0) continue; ?>
                        <option value="<?= $id ?>"><?= $escape($topic['name']) ?> — GVHD: <?= $escape($name('lecturer',(int)$topic['supervisor_id'])) ?> · còn <?= (int)$input['topicRemaining'][$id] ?> suất</option>
                    <?php endforeach ?>
                </select>
                <select name="lecturer_id" class="form-select mb-2" aria-label="Giảng viên hướng dẫn" required>
                    <option value="">Chọn giảng viên hướng dẫn</option>
                    <?php foreach ($input['quota'] ?? [] as $id=>$slots): if (!isset($users['lecturer'][$id])) continue; ?>
                        <option value="<?= (int)$id ?>"><?= $escape($name('lecturer',(int)$id)) ?> · còn <?= max(0, (int)($input['remaining'][$id] ?? 0)) ?>/<?= (int)$slots ?></option>
                    <?php endforeach ?>
                </select>
                <textarea name="reason" class="form-control mb-2" rows="2" minlength="10" maxlength="255" required
                          placeholder="Lý do phân công ngoại lệ (bắt buộc, 10–255 ký tự)" aria-label="Lý do phân công ngoại lệ"></textarea>
                <div class="text-secondary small mb-2">Giảng viên phải là GVHD của đề tài. Hệ thống kiểm tra suất đề tài, chỉ tiêu giảng viên và phân công trùng; bản nháp được khóa và không tạo nguyện vọng thay sinh viên.</div>
                <div><button class="btn btn-warning">Lưu phân công ngoại lệ</button></div>
            <?php endif ?>
        </div>
    </form>
    </div>
</section>
<?php endif; ?>

<section class="ah-card" data-ah-filter-scope id="assignment-results">
    <div class="ah-card-head">
        <h2 class="ah-card-title"><i class="ti ti-stack-2" aria-hidden="true"></i>Kết quả phân công</h2>
        <span class="ah-badge ah-badge-blue"><?= count($s['assignments']) + count($waiting) ?> dòng</span>
    </div>
    <div class="ah-toolbar">
        <label class="ah-search"><i class="ti ti-search" aria-hidden="true"></i><span class="visually-hidden">Tìm sinh viên, đề tài hoặc giảng viên</span>
            <input type="search" class="form-control" id="assignment-search" placeholder="Tìm sinh viên, đề tài hoặc giảng viên" data-ah-search value="<?= $h($filters['keyword'] ?? '') ?>"></label>
        <label class="ah-select"><span class="visually-hidden">Lọc theo trạng thái</span>
            <select class="form-select" id="assignment-status" data-ah-status>
                <option value="">Tất cả trạng thái</option>
                <?php foreach ($statusOf as $key => [$label]): ?>
                    <option value="<?= $h($key) ?>" <?= $initialStatus === $key ? 'selected' : '' ?>><?= $h($label) ?></option>
                <?php endforeach; ?>
            </select></label>
        <span class="ah-count" data-ah-count aria-live="polite"></span>
    </div>
    <div class="ah-table-wrap" tabindex="0" aria-label="Bảng kết quả phân công, cuộn ngang khi màn hình hẹp">
        <table class="table ah-table" data-ah-table>
            <thead><tr><th>Sinh viên</th><th>Đề tài</th><th>GV hướng dẫn</th><th>GV phản biện</th><th>Lựa chọn</th><th>Hình thức</th><th>Trạng thái</th><th class="text-end"><?= $canEdit ? 'Thao tác' : 'Chi tiết' ?></th></tr></thead>
            <tbody>
            <?php foreach ($s['assignments'] as $row): ?>
                <?php
                $student = (int)$row['student_id'];
                $status = (string)$row['status'];
                $isException = isset($exceptionIds[(int)$row['id']]);
                $priority = (int)($row['matched_wish_priority'] ?? 0);
                $choice = $isException ? 'Ngoại lệ' : ($priority >= 1 && $priority <= 3 ? 'NV' . $priority : 'Dự phòng');
                $method = $isException ? 'Ngoại lệ' : ($row['assignment_method'] === 'manual' ? 'Thủ công' : 'Tự động');
                $flags = array_filter([$row['locked'] && $status !== 'cancelled' ? 'Đã khóa' : '', $isException ? 'Ngoại lệ' : '']);
                $reviewer = $reviewerName($row['reviewer']);
                $detail = ['title' => 'Phân công của ' . $name('student', $student), 'rows' => [
                    ['Mã sinh viên', $code('student', $student)], ['Họ và tên', $name('student', $student)],
                    ['Đề tài', $topicName((int)$row['topic_id'])], ['GV hướng dẫn', $name('lecturer', (int)$row['lecturer_id'])],
                    ['GV phản biện', $reviewer ?: 'Chưa chỉ định'], ['Lựa chọn được đáp ứng', $choice], ['Hình thức', $method],
                    ['Trạng thái', ($statusOf[$status][0] ?? $status) . ($flags ? ' · ' . implode(' · ', $flags) : '')],
                ]];
                $search = mb_strtolower(implode(' ', [$code('student', $student), $name('student', $student), $topicName((int)$row['topic_id']),
                    $name('lecturer', (int)$row['lecturer_id']), $reviewer]), 'UTF-8');
                ?>
                <tr id="ah-row-<?= (int)$row['id'] ?>" data-ah-row data-search="<?= $h($search) ?>" data-status="<?= $h($status) ?>">
                    <td><div class="ah-person"><span class="ah-avatar"><i class="ti ti-user" aria-hidden="true"></i></span><div><strong><?= $h($code('student', $student)) ?></strong><small><?= $h($name('student', $student)) ?></small></div></div></td>
                    <td><div class="ah-cell-title"><?= $h($topicName((int)$row['topic_id'])) ?></div></td>
                    <td><?= $h($name('lecturer', (int)$row['lecturer_id'])) ?></td>
                    <td class="ah-reviewer-cell">
                        <?= $reviewer !== '' ? $h($reviewer) : '<span class="ah-muted">Chưa chỉ định</span>' ?>
                        <?php if ($row['reviewer'] && isset($reviewerForms[(int)$row['id']])): ?>
                            <div class="ah-cell-sub"><i class="ti ti-lock" aria-hidden="true"></i> Đã lập phiếu phản biện</div>
                        <?php elseif ($canEdit && $status === 'draft'): ?>
                            <div class="ah-cell-sub"><i class="ti ti-info-circle" aria-hidden="true"></i> Công bố phân công đề tài trước khi giao phản biện</div>
                        <?php elseif ($canEdit && $status === 'published'): ?>
                            <div><button type="button" class="btn btn-sm btn-outline-primary mt-1 text-nowrap" data-bs-toggle="modal" data-bs-target="#ah-reviewer"
                                    data-rv-assignment="<?= (int)$row['id'] ?>" data-rv-period="<?= (int)$currentPeriod ?>" data-rv-row="ah-row-<?= (int)$row['id'] ?>"
                                    data-rv-student="<?= $h($code('student', $student) . ' — ' . $name('student', $student)) ?>" data-rv-topic="<?= $h($topicName((int)$row['topic_id'])) ?>"
                                    data-rv-supervisor="<?= $h($name('lecturer', (int)$row['lecturer_id'])) ?>" data-rv-supervisor-id="<?= (int)$row['lecturer_id'] ?>"
                                    data-rv-current="<?= $h($reviewer ?: 'Chưa chỉ định') ?>" data-rv-current-id="<?= (int)($row['reviewer'] ?? 0) ?>">
                                <i class="ti ti-user-check me-1" aria-hidden="true"></i><?= $reviewer === '' ? 'Phân công phản biện' : 'Đổi phản biện' ?></button></div>
                        <?php endif; ?>
                    </td>
                    <td><?= $h($choice) ?></td>
                    <td><?= $h($method) ?></td>
                    <td><span class="ah-badge <?= $h($statusOf[$status][1] ?? 'ah-badge-gray') ?>"><?= $h($statusOf[$status][0] ?? $status) ?></span>
                        <?php if ($row['locked'] && $status !== 'cancelled'): ?><span class="ah-badge ah-badge-gray"><i class="ti ti-lock" aria-hidden="true"></i>Đã khóa</span><?php endif; ?></td>
                    <td class="text-end">
                        <div class="ah-row-actions">
                            <?php if ($canEdit && $status === 'draft'): ?>
                                <form method="post" action="<?= $h($url) ?>">
                                    <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>">
                                    <input type="hidden" name="mode" value="<?= $h($role) ?>">
                                    <input type="hidden" name="period_id" value="<?= $currentPeriod ?>">
                                    <input type="hidden" name="student_id" value="<?= $student ?>">
                                    <?php if ($row['locked']): ?>
                                        <button class="btn btn-sm btn-outline-secondary" name="action" value="unlock">Mở khóa</button>
                                    <?php elseif (!isset($input['protected'][$student])): ?>
                                        <button class="btn btn-sm btn-outline-primary" name="action" value="lock">Khóa</button>
                                        <button class="btn btn-sm btn-outline-danger" name="action" value="cancel">Hủy bản nháp</button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                            <button type="button" class="ah-icon-btn" data-bs-toggle="modal" data-bs-target="#ah-detail"
                                    data-ah-detail="<?= $h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Xem chi tiết phân công của <?= $h($name('student', $student)) ?>"><i class="ti ti-eye" aria-hidden="true"></i></button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php foreach ($waiting as $student): ?>
                <?php
                $registered = isset($input['registered'][$student]);
                $note = $registered ? 'Đã đăng ký, chưa có phân công' : 'Chưa đăng ký nguyện vọng';
                $detail = ['title' => 'Sinh viên chưa được phân công', 'rows' => [
                    ['Mã sinh viên', $code('student', $student)], ['Họ và tên', $name('student', $student)], ['Tình trạng', $note],
                ]];
                ?>
                <tr data-ah-row data-search="<?= $h(mb_strtolower($code('student', $student) . ' ' . $name('student', $student), 'UTF-8')) ?>" data-status="unassigned">
                    <td><div class="ah-person"><span class="ah-avatar"><i class="ti ti-user" aria-hidden="true"></i></span><div><strong><?= $h($code('student', $student)) ?></strong><small><?= $h($name('student', $student)) ?></small></div></div></td>
                    <td><span class="ah-muted">Chưa có đề tài</span><div class="ah-cell-sub"><?= $h($note) ?></div></td>
                    <td class="ah-muted">—</td><td class="ah-muted">—</td><td class="ah-muted">—</td><td class="ah-muted">—</td>
                    <td><span class="ah-badge ah-badge-red">Chưa phân công</span></td>
                    <td class="text-end"><button type="button" class="ah-icon-btn" data-bs-toggle="modal" data-bs-target="#ah-detail"
                            data-ah-detail="<?= $h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>" aria-label="Xem chi tiết của <?= $h($name('student', $student)) ?>"><i class="ti ti-eye" aria-hidden="true"></i></button></td>
                </tr>
            <?php endforeach; ?>
            <tr data-ah-empty <?= ($s['assignments'] || $waiting) ? 'hidden' : '' ?>><td colspan="8" class="ah-empty-cell"><?= ($s['assignments'] || $waiting) ? 'Không có kết quả phù hợp bộ lọc.' : 'Đợt này chưa có sinh viên đủ điều kiện hoặc phân công.' ?></td></tr>
            </tbody>
        </table>
    </div>
    <?php require __DIR__ . '/_pagination.php'; ?>
    <?php if ($waiting): ?>
        <div class="ah-alert-warning"><i class="ti ti-alert-circle" aria-hidden="true"></i><?= count($waiting) ?> sinh viên đủ điều kiện chưa được phân công.</div>
    <?php endif; ?>
</section>
<?php if ($canEdit):
    $reviewerCandidates = array_map(static fn(array $l): string => (string)$l['full_name'], $users['lecturer'] ?? []);
    $reviewerCsrf = $csrf;
    require __DIR__ . '/_reviewer_modal.php';
endif; ?>
