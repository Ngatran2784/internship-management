<div class="row row-cards mb-3">
    <form class="col-md-6" method="post" action="<?= $escape($url) ?>">
        <div class="card card-body">
            <?php $hidden('eligible') ?>
            <label class="form-label">Danh sách sinh viên đủ điều kiện
                <select class="form-select" name="student_id" required>
                    <option value="">Chọn sinh viên</option>
                    <?php foreach ($users['student'] as $id=>$student): ?>
                        <option value="<?= $id ?>"><?= $escape($student['username'].' · '.$student['full_name']) ?><?= in_array($id,$input['eligible'],true) ? ' (đủ điều kiện)' : '' ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div><button class="btn btn-primary">Thêm</button> <button class="btn btn-outline-secondary" name="remove" value="1">Bỏ khỏi danh sách</button></div>
        </div>
    </form>
    <form class="col-md-6" method="post" action="<?= $escape($url) ?>">
        <div class="card card-body">
            <?php $hidden('quota') ?>
            <label class="form-label">Giảng viên và chỉ tiêu chính thức
                <select class="form-select" name="lecturer_id" required>
                    <option value="">Chọn giảng viên</option>
                    <?php foreach ($users['lecturer'] as $id=>$lecturer): ?>
                        <option value="<?= $id ?>"><?= $escape($lecturer['full_name']) ?> — <?= $input['quota'][$id] ?? 'chưa xác nhận' ?> · Đề xuất: <?= $requests[$id] ?? 'chưa gửi' ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label class="form-label">Chỉ tiêu<input name="slots" class="form-control" type="number" min="0" max="65535" required></label>
            <div><button class="btn btn-primary">Lưu chỉ tiêu</button></div>
        </div>
    </form>
    <form class="col-md-6" method="post" action="<?= $escape($url) ?>">
        <div class="card card-body">
            <?php $hidden('supervisor') ?>
            <label class="form-label">Đề tài và giảng viên hướng dẫn chính
                <select name="topic_id" class="form-select" required>
                    <option value="">Chọn đề tài</option>
                    <?php foreach ($s['topics'] as $topic): ?>
                        <option value="<?= (int)$topic['id'] ?>"><?= $escape($topic['name']) ?> — <?= $topic['supervisor_id'] ? $escape($name('lecturer',(int)$topic['supervisor_id'])) : 'chưa chỉ định' ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <select name="lecturer_id" class="form-select mb-2" aria-label="Giảng viên hướng dẫn chính" required>
                <option value="">Chọn giảng viên</option><?php $userOptions('lecturer',array_keys($users['lecturer'])) ?>
            </select>
            <div><button class="btn btn-primary">Chỉ định hướng dẫn</button></div>
        </div>
    </form>
    <form class="col-md-6" method="post" action="<?= $escape($url) ?>">
        <div class="card card-body">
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
</div>
<div class="card mb-3">
    <h2 class="card-header h3">Phân công đã lưu</h2>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Sinh viên</th><th>Đề tài</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody>
        <?php foreach ($s['assignments'] as $row): ?>
            <tr><td><?= $escape($name('student',(int)$row['student_id'])) ?></td><td><?= $escape($topicName((int)$row['topic_id'])) ?></td>
                <td><?= ['draft'=>'Bản nháp','published'=>'Đã công bố','cancelled'=>'Đã hủy'][$row['status']] ?><?= $row['locked'] ? ' · Đã khóa' : '' ?></td>
                <td><?php if ($row['status']==='draft'): ?>
                    <form method="post" action="<?= $escape($url) ?>">
                        <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                        <input type="hidden" name="mode" value="<?= $escape($role) ?>">
                        <input type="hidden" name="period_id" value="<?= $period ?>">
                        <input type="hidden" name="student_id" value="<?= (int)$row['student_id'] ?>">
                        <?php if ($row['locked']): ?>
                            <button class="btn btn-sm btn-outline-secondary" name="action" value="unlock">Mở khóa</button>
                        <?php elseif (!isset($input['fixed'][(int)$row['student_id']])): ?>
                            <button class="btn btn-sm btn-outline-primary" name="action" value="lock">Khóa</button>
                            <button class="btn btn-sm btn-outline-danger" name="action" value="cancel">Hủy bản nháp</button>
                        <?php endif ?>
                    </form>
                    <form class="d-flex gap-1 mt-2" method="post" action="<?= $escape($baseUrl) ?>/assignments/reviewer">
                        <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
                        <input type="hidden" name="period_id" value="<?= $period ?>">
                        <input type="hidden" name="assignment_id" value="<?= (int)$row['id'] ?>">
                        <select class="form-select form-select-sm" name="reviewer_id" aria-label="Giảng viên phản biện" required>
                            <option value="">Chọn phản biện</option>
                            <?php foreach ($users['lecturer'] as $id=>$lecturer): if ($id === (int)$row['lecturer_id']) continue; ?>
                                <option value="<?= $id ?>" <?= (int)($row['reviewer'] ?? 0) === $id ? 'selected' : '' ?>><?= $escape($lecturer['full_name']) ?></option>
                            <?php endforeach ?>
                        </select>
                        <button class="btn btn-sm btn-outline-primary">Lưu phản biện</button>
                    </form>
                <?php endif ?></td></tr>
        <?php endforeach ?>
        </tbody>
    </table></div>
</div>
<div class="card card-body mb-3">
    <h2 class="h3">Phương án Min-Cost Max-Flow</h2>
    <div class="d-flex gap-2">
        <form method="post" action="<?= $escape($url) ?>"><?php $hidden('preview') ?><button class="btn btn-primary">Chạy mô phỏng</button></form>
        <?php if ($run && $run['state'] !== 'published'): ?>
            <form method="post" action="<?= $escape($url) ?>">
                <?php $hidden($run['state'] === 'preview' ? 'approve' : 'publish') ?>
                <input type="hidden" name="run_id" value="<?= (int)$run['id'] ?>">
                <button class="btn btn-success"><?= $run['state'] === 'preview' ? 'Duyệt và lưu bản nháp' : 'Công bố phương án' ?></button>
            </form>
        <?php endif ?>
    </div>
    <?php if ($run): $result=json_decode($run['result'],true,512,JSON_THROW_ON_ERROR); ?>
        <p class="mt-3">Phiên bản <?= (int)$run['id'] ?> · <?= ['preview'=>'Mô phỏng','approved'=>'Đã duyệt','published'=>'Đã công bố'][$run['state']] ?></p>
        <p>NV1: <?= (int)$result['stats'][1] ?> · NV2: <?= (int)$result['stats'][2] ?> · NV3: <?= (int)$result['stats'][3] ?> · Dự phòng: <?= (int)$result['stats'][0] ?></p>
        <div class="table-responsive"><table class="table">
        <thead><tr><th>Sinh viên</th><th>Đề tài</th><th>Giảng viên</th><th>Lựa chọn</th></tr></thead><tbody>
        <?php foreach ($result['rows'] as $student=>$row): ?>
            <tr><td><?= $escape($name('student',(int)$student)) ?></td><td><?= $escape($topicName((int)$row['topic_id'])) ?></td>
                <td><?= $escape($name('lecturer',(int)$row['lecturer_id'])) ?></td><td><?= $row['priority'] ? 'NV' . (int)$row['priority'] : 'Dự phòng' ?></td></tr>
        <?php endforeach ?>
        </tbody></table></div>
        <?php if ($result['missing']): ?>
            <h3 class="h4">Cần bố trí trong đợt (<?= count($result['missing']) ?>)</h3>
            <ul><?php foreach ($result['missing'] as $student=>$why): ?><li><?= $escape($name('student',(int)$student) . ' — ' . $why) ?></li><?php endforeach ?></ul>
            <p>Rà soát điều kiện và xác nhận lựa chọn dự phòng. Bổ sung đề tài hoặc chỉ tiêu được phê duyệt khi thiếu suất.</p>
        <?php endif ?>
    <?php endif ?>
</div>
