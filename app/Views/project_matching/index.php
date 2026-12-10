<?php
use App\Controllers\AuthController;
use App\Models\TopicWish;
use App\Services\ProjectMatchingService;

$pageTitle = 'Đồ án tốt nghiệp';
$pageHeading = 'Nguyện vọng và phân công đồ án';
require dirname(__DIR__) . '/layouts/header.php';
$url = $baseUrl . '/project-matching';
$labels = ['student'=>'Sinh viên','lecturer'=>'Giảng viên','department_head'=>'Trưởng bộ môn','admin'=>'Quản trị viên'];
$users = $input['users'] ?? ['student'=>[], 'lecturer'=>[]];
$topics = $input['topics'] ?? [];
$name = static fn(string $kind, int $id): string => $users[$kind][$id]['full_name'] ?? ('#' . $id);
$topicName = static fn(int $id): string => $topics[$id]['name'] ?? ('#' . $id);
$fields = ['fields'=>'Lĩnh vực', 'keywords'=>'Từ khóa', 'skills'=>'Kỹ năng', 'technology'=>'Công nghệ', 'research'=>'Hướng nghiên cứu',
    'requirements'=>'Kỹ năng bắt buộc', 'difficulty'=>'Mức độ khó'];
$hidden = static function (string $action) use ($csrf, $role, $period, $escape): void {
    ?>
    <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
    <input type="hidden" name="mode" value="<?= $escape($role) ?>">
    <input type="hidden" name="period_id" value="<?= $period ?>">
    <input type="hidden" name="action" value="<?= $escape($action) ?>">
    <?php
};
$userOptions = static function (string $kind, array $ids) use ($name, $escape): void {
    foreach ($ids as $id) {
        echo '<option value="' . (int)$id . '">' . $escape($name($kind, (int)$id)) . '</option>';
    }
};
?>
<div class="container-xl">
    <?php if ($error): ?><div class="alert alert-danger"><?= $escape($error) ?></div><?php endif ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $escape($success) ?></div><?php endif ?>
    <form class="card card-body mb-3" method="get" action="<?= $escape($url) ?>">
        <div class="row g-2 align-items-end">
            <label class="col-md-5 form-label">Đợt đồ án
                <select class="form-select" name="period_id">
                    <?php foreach ($periods as $item): ?>
                        <option value="<?= (int)$item['id'] ?>" <?= (int)$item['id'] === $period ? 'selected' : '' ?>><?= $escape($item['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label class="col-md-4 form-label">Vai trò
                <select name="mode" class="form-select">
                    <?php foreach ($labels as $key => $label): if (AuthController::hasRole($key)): ?>
                        <option value="<?= $key ?>" <?= $key === $role ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endif; endforeach ?>
                </select>
            </label>
            <div class="col-auto mb-2"><button class="btn btn-primary">Xem</button></div>
        </div>
    </form>

    <?php if (in_array($role, ['student','lecturer'], true)): ?>
    <details class="card mb-3">
        <summary class="card-header"><?= $role === 'student' ? 'Sở thích và kỹ năng' : 'Hồ sơ chuyên môn' ?></summary>
        <form class="card-body" method="post" action="<?= $escape($url) ?>">
            <?php $hidden('profile') ?>
            <p class="text-secondary">Phân tách nhiều mục bằng dấu phẩy. Ví dụ Thuật toán, Trí tuệ nhân tạo, Phát triển website.</p>
            <div class="row g-3">
                <?php foreach (['fields','skills','technology','keywords','research'] as $key): ?>
                    <label class="col-md-6 form-label"><?= $fields[$key] ?>
                        <input class="form-control" name="<?= $key ?>" maxlength="1000" value="<?= $escape(implode(', ', $profile[$key] ?? [])) ?>">
                    </label>
                <?php endforeach ?>
                <?php if ($role === 'student' && $users['lecturer']): ?>
                    <label class="col-md-6 form-label">Giảng viên mong muốn
                        <select class="form-select" name="preferred_lecturer">
                            <option value="0">Chưa chọn</option>
                            <?php foreach ($users['lecturer'] as $id => $lecturer): ?>
                                <option value="<?= $id ?>" <?= (int)($profile['preferred_lecturer'] ?? 0) === $id ? 'selected' : '' ?>><?= $escape($lecturer['full_name']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                <?php endif ?>
            </div>
            <button class="btn btn-primary mt-3">Lưu hồ sơ</button>
        </form>
    </details>
    <?php endif ?>

    <?php if (!$period): ?>
    <div class="alert alert-info">Chưa có đợt đồ án.</div>
    <?php elseif ($role === 'student'): ?>
        <?php
        $catalog = [];
        $subject = is_string($_GET['subject'] ?? null) ? mb_strtolower(trim($_GET['subject'])) : '';
        $lecturerQuery = is_string($_GET['supervisor'] ?? null) ? mb_strtolower(trim($_GET['supervisor'])) : '';
        $priorities = [];
        $fallbacks = [];
        foreach ($s['wishes'] as $row) {
            if ((int)$row['student_id'] === $actor) {
                $priorities[(int)$row['priority']] = (int)$row['topic_id'];
            }
        }
        $legacyWishes = array_map(static fn(int $priority): array => ['priority' => $priority], array_keys($priorities));
        foreach ($s['fallbacks'] as $row) {
            if ((int)$row['student_id'] === $actor) {
                $fallbacks[(int)$row['topic_id']] = true;
            }
        }
        foreach ($topics as $id => $topic) {
            $supervisor = (int)$topic['supervisor_id'];
            if (array_diff($topic['metadata']['requirements'] ?? [], $profile['skills'] ?? [])) {
                continue;
            }
            [$score,$why] = ProjectMatchingService::similarity($profile, $topic['metadata'], $input['profiles']['lecturer'][$supervisor] ?? [], $topic);
            $catalog[$id] = $topic + compact('score','why');
        }
        uasort($catalog, static fn(array $a,array $b): int => [$b['score'],$a['code']] <=> [$a['score'],$b['code']]);
        $canSave = in_array($actor, $input['eligible'], true) && !isset($input['protected'][$actor]) && TopicWish::isPeriodOpenForRegistration($period);
        ?>
        <div class="card mb-3">
            <h2 class="card-header h3">Danh mục đề tài và gợi ý</h2>
            <form method="get" action="<?= $escape($url) ?>" class="card-body">
                <input type="hidden" name="mode" value="student"><input type="hidden" name="period_id" value="<?= $period ?>">
                <div class="row g-2">
                    <label class="col form-label">Lọc lĩnh vực<input class="form-control" name="subject" value="<?= $escape($subject) ?>"></label>
                    <label class="col form-label">Tìm giảng viên<input class="form-control" name="supervisor" value="<?= $escape($lecturerQuery) ?>"></label>
                    <div class="col-auto align-self-center"><button class="btn btn-outline-primary">Lọc</button></div>
                </div>
                <?php if (!$catalog || !array_filter(array_column($catalog, 'score'))): ?>
                    <p class="text-secondary mb-0">Chưa có đủ dữ liệu gợi ý. Bạn có thể bổ sung hồ sơ hoặc dùng danh mục đề tài đang hiển thị.</p>
                <?php endif ?>
            </form>
            <div class="table-responsive">
                <table class="table"><thead><tr><th>Đề tài và giảng viên</th><th>Lĩnh vực, kỹ năng</th><th>Mức phù hợp</th><th>Suất còn lại</th><th></th></tr></thead><tbody>
                <?php foreach ($catalog as $id => $topic):
                    $lecturer = $name('lecturer', (int)$topic['supervisor_id']);
                    if (($subject !== '' && !str_contains(implode(', ', $topic['metadata']['fields'] ?? []), $subject)) ||
                        ($lecturerQuery !== '' && !str_contains(mb_strtolower($lecturer), $lecturerQuery))) continue;
                ?>
                    <tr><td><?= $escape($topic['name']) ?><br><small><?= $escape($lecturer) ?></small></td>
                    <td><?= $escape(implode(', ', $topic['metadata']['fields'] ?? [])) ?><br><?= $escape(implode(', ', $topic['metadata']['skills'] ?? [])) ?>
                      <?php if (!empty($topic['metadata']['requirements'])): ?><small class="d-block">Bắt buộc: <?= $escape(implode(', ', $topic['metadata']['requirements'])) ?></small><?php endif ?>
                    </td>
                    <td><?= $topic['score'] ?>% <small><?= $escape(implode(' · ', $topic['why'])) ?></small></td>
                    <td><?= max(0, min($input['topicRemaining'][$id], $input['remaining'][(int)$topic['supervisor_id']] ?? 0)) ?></td>
                    <td><a href="<?= $escape($baseUrl) ?>/topics/detail?id=<?= $id ?>">Chi tiết</a>
                    <?php if ($canSave): ?><button class="btn btn-sm btn-outline-primary" type="button" data-pick-topic="<?= $id ?>">Chọn nguyện vọng</button><?php endif ?></td></tr>
                <?php endforeach ?>
                </tbody></table>
            </div>
        </div>
        <?php if (!\App\Models\TopicWish::hasConsecutivePriorities($legacyWishes)): ?>
            <div class="alert alert-warning" role="alert">Dữ liệu nguyện vọng cũ bị thiếu thứ tự. Hệ thống giữ nguyên dữ liệu; hãy chọn lại NV1 → NV2 → NV3 liên tiếp rồi bấm Lưu.</div>
        <?php endif ?>
        <?php if ($canSave): ?>
        <form data-wish-order id="project-choices" class="card card-body" method="post" action="<?= $escape($url) ?>">
            <?php $hidden('choices') ?>
            <h2 class="h3">Ba nguyện vọng theo thứ tự ưu tiên</h2>
            <?php for ($i=1; $i<=3; $i++): ?>
                <label class="form-label">NV<?= $i ?>
                    <select name="wish_<?= $i ?>" class="form-select" data-project-wish data-wish-slot>
                        <option value="0">Chưa chọn</option>
                        <?php foreach ($catalog as $id=>$topic): ?><option value="<?= $id ?>" <?= ($priorities[$i] ?? 0) === $id ? 'selected' : '' ?>><?= $escape($topic['name']) ?></option><?php endforeach ?>
                    </select>
                </label>
            <?php endfor ?>
            <label class="form-label">Đề tài dự phòng
                <select name="fallbacks[]" class="form-select" size="4" multiple>
                    <?php foreach ($catalog as $id=>$topic): ?><option value="<?= $id ?>" <?= isset($fallbacks[$id]) ? 'selected' : '' ?>><?= $escape($topic['name']) ?></option><?php endforeach ?>
                </select>
            </label>
            <label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="consent" value="1" <?= $fallbacks ? 'checked' : '' ?>> Tôi đồng ý được xét các đề tài dự phòng đã chọn.</label>
            <div><button class="btn btn-primary">Lưu lựa chọn</button></div>
        </form>
        <script>
        const projectForm = document.getElementById('project-choices');
        const projectWishes = [...projectForm.querySelectorAll('[data-project-wish]')];
        for (const button of document.querySelectorAll('[data-pick-topic]')) {
            button.addEventListener('click', () => {
                const id = button.dataset.pickTopic;
                let slot = projectWishes.find(select => select.value === id);
                slot ??= projectWishes.find(select => select.value === '0');
                if (slot) { slot.value = id; slot.dispatchEvent(new Event('change', {bubbles: true})); }
                (slot ?? projectWishes[0]).focus();
            });
        }
        projectForm.addEventListener('submit', event => {
            const wishes = projectWishes.map(select => select.value).filter(value => value !== '0');
            const backup = [...projectForm.elements['fallbacks[]'].selectedOptions].map(option => option.value);
            if (new Set([...wishes, ...backup]).size !== wishes.length + backup.length) {
                event.preventDefault();
                alert('Không chọn trùng đề tài giữa nguyện vọng và phương án dự phòng.');
            }
        });
        </script>
        <?php else: ?><div class="alert alert-info">Cần có tên trong danh sách đủ điều kiện và đợt phải còn mở để sửa nguyện vọng.</div><?php endif ?>
        <a class="btn btn-outline-primary mt-3" href="<?= $escape($baseUrl) ?>/assignments/my-result?period_id=<?= $period ?>">Xem kết quả đã công bố</a>
    <?php else: ?>
        <?php if ($role !== 'lecturer'): ?>
        <div class="card card-body mb-3">
            <h2 class="h3">Tình trạng đầu vào theo đợt</h2>
            <?php $enrolled = count(array_intersect($input['eligible'], array_keys($input['registered']))); ?>
            <div>Đủ điều kiện: <?= count($input['eligible']) ?> · Đã đăng ký: <?= $enrolled ?> · Chưa đăng ký: <?= count($input['eligible']) - $enrolled ?></div>
            <div>Chỉ tiêu đề tài hợp lệ: <?= array_sum(array_column($topics,'max_students')) ?> · Chỉ tiêu giảng viên: <?= array_sum($input['quota']) ?></div>
            <div>Suất đề tài còn lại: <?= array_sum(array_map(static fn(int $n): int => max(0,$n),$input['topicRemaining'])) ?> · Suất giảng viên còn lại: <?= array_sum(array_map(static fn(int $n): int => max(0,$n),$input['remaining'])) ?></div>
            <div>Có lựa chọn hợp lệ chờ bố trí: <?= count($input['options']) ?> · Phân công giữ lại: <?= count($input['fixed']) ?></div>
        </div>
        <?php endif ?>
        <?php if ($role === 'department_head'): ?>
            <?php require __DIR__ . '/management.php' ?>
        <?php endif ?>
        <?php if (in_array($role, ['lecturer','department_head'], true)): ?>
            <?php require __DIR__ . '/reviews.php' ?>
        <?php endif ?>
    <?php endif ?>
</div>
<script src="<?= $escape($baseUrl) ?>/assets/js/wish-order.js"></script>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
