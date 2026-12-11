<?php
$seen = [];
$decisions = ['pending'=>'Chưa đánh giá','accepted'=>'Chấp nhận','low'=>'Chấp nhận, ưu tiên thấp','rejected'=>'Từ chối','confirmed'=>'Khoa xác nhận trung lập'];
?>
<?php if ($role==='lecturer'):
    // Chỉ tiêu đồ án: tổng chỉ tiêu chính thức do Trưởng bộ môn xác nhận; đề xuất (tổng và theo đề tài) chỉ để tham khảo.
    $official = isset($input['quota'][$actor]) ? (int)$input['quota'][$actor] : null;
    $byTopic = [];
    $received = 0;
    foreach ($s['assignments'] as $row) {
        if ($row['status'] === 'cancelled') continue;
        $byTopic[(int)$row['topic_id']] = ($byTopic[(int)$row['topic_id']] ?? 0) + 1;
        if ((int)$row['lecturer_id'] === $actor) $received++;
    }
    $myTopics = array_filter($topics, static fn($t) => (int)$t['supervisor_id'] === $actor);
    $proposalSum = array_sum(array_intersect_key($topicSlotRequests ?? [], $myTopics));
?>
    <section class="card mb-3" id="lecturer-quota" aria-labelledby="lecturer-quota-title">
        <div class="card-header"><div><h2 class="card-title" id="lecturer-quota-title">Chỉ tiêu hướng dẫn đồ án trong đợt</h2>
            <p class="ui-section-description mb-0">Phân công luôn tuân theo cả giới hạn của từng đề tài và tổng chỉ tiêu của giảng viên. Đề xuất chưa được duyệt không có hiệu lực.</p></div></div>
        <div class="card-body">
            <div class="ui-quota-summary mb-3">
                <div><span>Tổng chỉ tiêu chính thức</span><strong><?= $official === null ? 'Chưa xác nhận' : $official ?></strong></div>
                <div><span>Đã nhận (bản nháp và đã công bố)</span><strong><?= $received ?></strong></div>
                <div><span>Còn lại</span><strong><?= $official === null ? '—' : max(0, $official - $received) ?></strong></div>
            </div>
            <form class="row g-2 align-items-end" method="post" action="<?= $escape($url) ?>" id="quota-request-form">
                <?php $hidden('quota_request') ?>
                <div class="col-sm-6 col-lg-4"><label class="form-label" for="quota-slots">Đề xuất tổng chỉ tiêu</label>
                    <input class="form-control" id="quota-slots" type="number" min="0" max="65535" name="slots" required value="<?= $escape($requests[$actor] ?? '') ?>"></div>
                <div class="col-auto"><button class="btn btn-outline-primary">Gửi đề xuất tổng</button></div>
                <div class="col-12"><small class="ui-field-hint">Đã gửi: <?= isset($requests[$actor]) ? (int)$requests[$actor] : 'chưa gửi' ?><?= $proposalSum ? ' · Tổng đề xuất theo đề tài: ' . $proposalSum . ' (chỉ để tham khảo, không thay tổng chỉ tiêu)' : '' ?></small></div>
            </form>
        </div>
        <div class="table-responsive"><table class="table card-table ui-data-table">
            <thead><tr><th>Đề tài bạn hướng dẫn</th><th class="text-end">Tối đa đã duyệt</th><th class="text-end">Đã phân công</th><th class="text-end">Còn trống</th><th>Đề xuất số sinh viên</th></tr></thead>
            <tbody>
            <?php foreach ($myTopics as $id => $topic): $max = (int)$topic['max_students']; $taken = $byTopic[$id] ?? 0; ?>
                <tr id="topic-slots-<?= (int)$id ?>">
                    <td><strong class="text-body"><?= $escape($topic['name']) ?></strong><span class="ui-table-subtitle"><?= $escape($topic['code']) ?></span></td>
                    <td class="text-end"><?= $max ?></td><td class="text-end"><?= $taken ?></td><td class="text-end"><?= max(0, $max - $taken) ?></td>
                    <td>
                    <?php if (!empty($topicSlotRequestsReady)): ?>
                        <form class="d-flex gap-2 align-items-center" method="post" action="<?= $escape($url) ?>" id="topic-slots-form-<?= (int)$id ?>">
                            <?php $hidden('topic_slots') ?><input type="hidden" name="topic_id" value="<?= (int)$id ?>">
                            <input class="form-control form-control-sm" style="max-width:90px" type="number" min="1" max="50" name="slots"
                                   value="<?= isset($topicSlotRequests[$id]) ? (int)$topicSlotRequests[$id] : '' ?>" aria-label="Số sinh viên đề xuất cho <?= $escape($topic['name']) ?>" placeholder="—">
                            <button class="btn btn-sm btn-outline-primary text-nowrap"><?= isset($topicSlotRequests[$id]) ? 'Cập nhật' : 'Gửi đề xuất' ?></button>
                        </form>
                        <small class="ui-field-hint"><?= isset($topicSlotRequests[$id]) ? 'Chờ Trưởng bộ môn xem xét. Để trống rồi gửi để rút đề xuất.' : 'Chưa gửi đề xuất.' ?></small>
                    <?php else: ?><span class="text-secondary">Chưa mở chức năng đề xuất theo đề tài.</span><?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            <?php if (!$myTopics): ?><tr><td colspan="5" class="ui-empty-state"><i class="ti ti-file-off" aria-hidden="true"></i>Bạn chưa có đề tài đồ án được duyệt trong đợt này.</td></tr><?php endif ?>
            </tbody></table></div>
    </section>
    <?php foreach ($topics as $id=>$topic): if ((int)$topic['supervisor_id'] !== $actor) continue; ?>
    <details class="card mb-3">
        <summary class="card-header"><?= $escape($topic['name']) ?> — Thông tin đề tài</summary>
        <form class="card-body" method="post" action="<?= $escape($url) ?>">
            <?php $hidden('topic') ?><input type="hidden" name="topic_id" value="<?= $id ?>">
            <?php foreach (['fields','keywords','technology','skills','requirements','difficulty'] as $key): ?>
                <label class="form-label"><?= $fields[$key] ?>
                    <input class="form-control" name="<?= $key ?>" maxlength="1000" value="<?= $escape(implode(', ', $topic['metadata'][$key] ?? [])) ?>">
                </label>
            <?php endforeach ?>
            <div><button class="btn btn-primary">Lưu thông tin đề tài</button></div>
        </form>
    </details>
    <?php endforeach ?>
<?php endif ?>
<div class="card mb-3">
    <h2 class="card-header h3"><?= $role === 'lecturer' ? 'Sinh viên đăng ký đề tài phụ trách' : 'Xác nhận lựa chọn chưa đánh giá' ?></h2>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Đề tài</th><th>Sinh viên</th><th>Xét lựa chọn</th></tr></thead><tbody>
        <?php foreach (array_merge($s['wishes'],$s['fallbacks']) as $row):
            $id=(int)$row['topic_id']; $student=(int)$row['student_id'];
            if (!isset($topics[$id]) || isset($seen[$student][$id]) || !in_array($student,$input['eligible'],true)) continue;
            $review=$input['preferences'][$student][$id] ?? [];
            if (($role==='lecturer' && (int)$topics[$id]['supervisor_id'] !== $actor) || ($role==='department_head' && $review)) continue;
            $seen[$student][$id]=true;
        ?>
        <tr>
            <td><?= $escape($topicName($id)) ?></td>
            <td><?= $escape($name('student',$student)) ?>
              <small class="d-block"><?= $escape(implode(', ', $input['profiles']['student'][$student]['skills'] ?? [])) ?></small>
            </td>
            <td>
                <form class="d-flex gap-2 flex-wrap" method="post" action="<?= $escape($url) ?>">
                    <?php $hidden('review') ?>
                    <input type="hidden" name="topic_id" value="<?= $id ?>"><input type="hidden" name="student_id" value="<?= $student ?>">
                    <?php if ($role==='lecturer'): ?>
                    <select class="form-select w-auto" name="decision" aria-label="Trạng thái đánh giá">
                        <?php foreach ($decisions as $key=>$label): if ($key==='confirmed' && ($review['decision'] ?? '') !== 'confirmed') continue; ?>
                            <option value="<?= $key ?>" <?= ($review['decision'] ?? 'pending') === $key ? 'selected' : '' ?> <?= $key==='confirmed' ? 'disabled' : '' ?>><?= $escape($label) ?></option>
                        <?php endforeach ?>
                    </select>
                    <label>Hạng <input class="form-control" name="rank" type="number" min="0" max="10000" value="<?= (int)($review['preference_rank'] ?? 0) ?>" title="0 nếu chưa xếp hạng. Hạng 1 được ưu tiên cao nhất."></label>
                    <?php else: ?><input type="hidden" name="decision" value="confirmed"><?php endif ?>
                    <label>Lý do <input class="form-control" name="reason" maxlength="255" value="<?= $escape($review['reason'] ?? '') ?>" <?= $role === 'department_head' ? 'required' : '' ?>></label>
                    <button class="btn btn-sm btn-primary align-self-end"><?= $role === 'lecturer' ? 'Lưu đánh giá' : 'Xác nhận trung lập' ?></button>
                </form>
            </td>
        </tr>
        <?php endforeach ?>
        <?php if (!$seen): ?><tr><td colspan="3" class="text-secondary">Chưa có lựa chọn cần xử lý.</td></tr><?php endif ?>
        </tbody>
    </table></div>
</div>
