<?php
$seen = [];
$decisions = ['pending'=>'Chưa đánh giá','accepted'=>'Chấp nhận','low'=>'Chấp nhận, ưu tiên thấp','rejected'=>'Từ chối','confirmed'=>'Khoa xác nhận trung lập'];
?>
<?php if ($role==='lecturer'): ?>
    <div class="card card-body mb-3">Chỉ tiêu chính thức: <?= $input['quota'][$actor] ?? 'chưa xác nhận' ?> · Suất sau khi trừ phân công cố định: <?= max(0,$input['remaining'][$actor] ?? 0) ?></div>
    <form class="card card-body mb-3" method="post" action="<?= $escape($url) ?>">
        <?php $hidden('quota_request') ?>
        <label class="form-label">Chỉ tiêu đề xuất theo khả năng hướng dẫn
          <input class="form-control" type="number" min="0" max="65535" name="slots" required value="<?= $escape($requests[$actor] ?? '') ?>">
        </label>
        <div><button class="btn btn-outline-primary">Gửi đề xuất chỉ tiêu</button></div>
    </form>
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
