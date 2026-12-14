<?php
use App\Controllers\AuthController;
use App\Models\TopicWish;
use App\Services\ProjectMatchingService;

$pageTitle = ($role ?? '') === 'lecturer' ? 'Chuyên môn & xét chọn đồ án' : 'Hồ sơ & nguyện vọng đồ án';
$pageHeading = $pageTitle;
require dirname(__DIR__) . '/layouts/header.php';
$url = $baseUrl . '/project-matching';
// Chỉ vai trò có chức năng riêng tại trang này; Trưởng bộ môn/Quản trị viên dùng trang "Phân công đề tài".
$labels = ['student'=>'Sinh viên','lecturer'=>'Giảng viên'];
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
                    <?php if (!$period): ?><option value="0" selected>Chọn đợt để xem danh mục</option><?php endif ?>
                    <?php foreach ($periods as $item): ?>
                        <option value="<?= (int)$item['id'] ?>" <?= (int)$item['id'] === $period ? 'selected' : '' ?>><?= $escape($item['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <?php $ownModes = array_filter($labels, static fn($label, $key) => AuthController::hasRole($key), ARRAY_FILTER_USE_BOTH); ?>
            <?php if (count($ownModes) > 1): // Chỉ hiện khi tài khoản thật sự có nhiều vai trò; máy chủ vẫn kiểm tra vai trò ở mode(). ?>
            <label class="col-md-4 form-label">Vai trò
                <select name="mode" class="form-select">
                    <?php foreach ($ownModes as $key => $label): ?>
                        <option value="<?= $key ?>" <?= $key === $role ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <?php else: ?><input type="hidden" name="mode" value="<?= $escape($role) ?>"><?php endif ?>
            <div class="col-auto mb-2"><button class="btn btn-primary">Xem</button></div>
        </div>
    </form>

    <?php if (in_array($role, ['student','lecturer'], true)):
        $suggest = ($suggestions ?? []) + ['fields' => [], 'known' => [], 'technology' => []];
        $list = static function (string $id, array $items) use ($escape): void {
            echo '<datalist id="' . $escape($id) . '">';
            foreach ($items as $item) { echo '<option value="' . $escape($item) . '">'; }
            echo '</datalist>';
        };
        $joined = static fn(array $keys): string => implode(', ', array_values(array_unique(array_merge(...array_map(static fn($k) => (array)($profile[$k] ?? []), $keys)))));
        $researchText = (string)($profile['research_text'] ?? implode(', ', (array)($profile['research'] ?? [])));
        $profileEmpty = !array_filter(array_map(static fn($k) => $profile[$k] ?? [], ['fields','skills','technology','research']));
        $isStudent = $role === 'student';
    ?>
    <details class="card mb-3" id="profile-card" <?= $profileEmpty || $error ? 'open' : '' ?>>
        <summary class="card-header"><span><strong class="d-block"><?= $isStudent ? 'Sở thích và kỹ năng' : 'Hồ sơ chuyên môn' ?></strong>
            <small class="text-secondary"><?= $isStudent ? 'Giúp hệ thống gợi ý đề tài phù hợp. Không bắt buộc để xem và đăng ký đề tài.' : 'Sinh viên dùng thông tin này để tìm đề tài và giảng viên phù hợp.' ?></small></span></summary>
        <form class="card-body ui-form-section" method="post" action="<?= $escape($url) ?>">
            <?php $hidden('profile') ?>
            <?php if ($isStudent): ?>
                <?php $list('sg-fields', $suggest['fields']); $list('sg-known', $suggest['known']); ?>
                <div><label class="form-label" for="pf-fields">Lĩnh vực em quan tâm</label>
                    <input class="form-control" id="pf-fields" name="fields" maxlength="1000" data-tag-input data-suggest-list="sg-fields" value="<?= $escape(implode(', ', (array)($profile['fields'] ?? []))) ?>">
                    <small class="ui-field-hint">Chọn từ gợi ý theo đề tài trong đợt hoặc gõ lĩnh vực khác rồi nhấn Enter.</small></div>
                <div><label class="form-label" for="pf-known">Kỹ năng/công nghệ đã biết</label>
                    <input class="form-control" id="pf-known" name="known" maxlength="1000" data-tag-input data-suggest-list="sg-known" value="<?= $escape($joined(['skills','technology'])) ?>">
                    <small class="ui-field-hint">Chỉ cần liệt kê, không phải tự đánh giá mức độ. Chưa biết công nghệ nào vẫn đăng ký đề tài được.</small></div>
                <div><label class="form-label" for="pf-research">Điều em muốn tìm hiểu thêm <span class="text-secondary fw-normal">(không bắt buộc)</span></label>
                    <textarea class="form-control" id="pf-research" name="research" maxlength="300" rows="2" placeholder="Ví dụ: muốn tìm hiểu về xử lý ảnh, ứng dụng di động"><?= $escape($researchText) ?></textarea></div>
                <div><label class="form-label" for="pf-lecturer">Giảng viên mong muốn hướng dẫn <span class="text-secondary fw-normal">(không bắt buộc)</span></label>
                    <select class="form-select" id="pf-lecturer" name="preferred_lecturer" data-searchable-select <?= empty($canEditPreferred) ? 'disabled' : '' ?>>
                        <option value="0">Chưa chọn</option>
                        <?php foreach ($preferredLecturers ?? [] as $id => $lecturer): ?>
                            <option value="<?= (int)$id ?>" <?= (int)($preferredState['selected'] ?? 0) === (int)$id ? 'selected' : '' ?>><?= $escape($lecturer['full_name']) ?></option>
                        <?php endforeach ?>
                    </select>
                    <small class="ui-field-hint">Bạn có thể lựa chọn giảng viên mong muốn trong số các giảng viên có đề tài hợp lệ thuộc đợt hiện tại. Thông tin này được sử dụng để hỗ trợ gợi ý đề tài và ưu tiên phân công, không đảm bảo kết quả phân công cuối cùng.</small>
                    <small class="ui-field-hint">Trong phân công đồ án, mong muốn chỉ cộng điểm phù hợp để ưu tiên phương án dự phòng; không thay thế thứ tự NV1–NV3 hoặc chỉ tiêu hướng dẫn. Lựa chọn được lưu riêng cho từng đợt.</small>
                    <?php if (!$period): ?>
                        <div class="text-secondary small mt-1">Bạn chưa tham gia đợt đồ án nào. Chưa thể lựa chọn giảng viên theo đợt.</div>
                    <?php elseif (empty($preferredLecturers)): ?>
                        <div class="text-secondary small mt-1">Hiện chưa có giảng viên có đề tài đủ điều kiện trong đợt này.</div>
                    <?php endif ?>
                    <?php if ($period && empty($canEditPreferred)): ?>
                        <div class="text-secondary small mt-1">Chỉ cập nhật lựa chọn khi bạn đủ điều kiện đăng ký, đợt còn mở đăng ký và phân công chưa được bảo vệ.</div>
                    <?php endif ?>
                    <?php if (!empty($preferredState['invalid'])): ?>
                        <div class="alert alert-warning mt-2 mb-0">Lựa chọn đã lưu không còn hợp lệ trong đợt này và không được dùng để gợi ý hoặc ưu tiên phân công. Dữ liệu cũ vẫn được giữ. <?= !empty($canEditPreferred) ? 'Vui lòng cập nhật lựa chọn.' : 'Kết quả phân công đã công bố không thay đổi.' ?></div>
                    <?php elseif ($period && !empty($preferredState['legacy'])): ?>
                        <small class="ui-field-hint">Đang tham khảo sở thích chung đã lưu trước đây, sau khi kiểm tra hợp lệ trong đợt này. Khi lưu, lựa chọn mới chỉ áp dụng cho đợt đang xem; sở thích chung cũ được giữ nguyên.</small>
                    <?php endif ?>
                </div>
            <?php else: ?>
                <?php $list('sg-fields', $suggest['fields']); $list('sg-tech', $suggest['technology']); ?>
                <div><label class="form-label" for="pf-fields">Lĩnh vực chuyên môn</label>
                    <input class="form-control" id="pf-fields" name="fields" maxlength="1000" data-tag-input data-suggest-list="sg-fields" value="<?= $escape(implode(', ', (array)($profile['fields'] ?? []))) ?>">
                    <small class="ui-field-hint">Chọn từ gợi ý hoặc gõ lĩnh vực khác rồi nhấn Enter.</small></div>
                <div><label class="form-label" for="pf-tech">Công nghệ sử dụng</label>
                    <input class="form-control" id="pf-tech" name="technology" maxlength="1000" data-tag-input data-suggest-list="sg-tech" value="<?= $escape($joined(['technology','skills'])) ?>"></div>
                <div><label class="form-label" for="pf-research">Mô tả ngắn hướng nghiên cứu</label>
                    <textarea class="form-control" id="pf-research" name="research" maxlength="300" rows="2"><?= $escape($researchText) ?></textarea></div>
            <?php endif ?>
            <?php if (!empty($profile['keywords'])): ?>
                <div><label class="form-label" for="pf-keywords">Từ khóa đã khai báo trước đây <span class="text-secondary fw-normal">(không bắt buộc)</span></label>
                    <input class="form-control" id="pf-keywords" name="keywords" maxlength="1000" data-tag-input value="<?= $escape(implode(', ', (array)$profile['keywords'])) ?>">
                    <small class="ui-field-hint">Có thể để trống. Mục này chỉ còn để giữ dữ liệu cũ.</small></div>
            <?php endif ?>
            <div><button class="btn btn-primary"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Lưu hồ sơ</button></div>
        </form>
    </details>
    <?php endif ?>

    <?php if (!$period): ?>
    <div class="alert alert-info">Chưa có đợt đồ án.</div>
    <?php elseif ($role === 'student'): ?>
        <?php
        $catalog = [];
        $subject = is_string($_GET['subject'] ?? null) ? mb_substr(trim($_GET['subject']), 0, 100) : '';
        $subjectKey = $subject === '' ? '' : ProjectMatchingService::labelKey($subject);
        // Lọc giảng viên theo mã số: chỉ nhận giảng viên đang hướng dẫn đề tài trong danh mục của đợt (kiểm tra ở máy chủ).
        $supervisorIds = array_values(array_unique(array_map(static fn($t) => (int)$t['supervisor_id'], $topics)));
        $supervisorFilter = filter_var($_GET['supervisor_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $supervisorInvalid = $supervisorFilter && !in_array($supervisorFilter, $supervisorIds, true);
        if ($supervisorInvalid) {
            $supervisorFilter = 0;
        }
        usort($supervisorIds, static fn($a, $b) => strcmp($name('lecturer', $a), $name('lecturer', $b)));
        $reasonText = static function (string $why): string {
            [$kind, $what] = array_pad(explode(': ', $why, 2), 2, '');
            return match ($kind) {
                'lĩnh vực' => 'Phù hợp lĩnh vực em quan tâm: ' . $what,
                'kỹ năng' => 'Dùng kỹ năng em đã biết: ' . $what,
                'công nghệ' => 'Dùng công nghệ em đã biết: ' . $what,
                'từ khóa và hướng nghiên cứu' => 'Gần với điều em muốn tìm hiểu: ' . $what,
                'chuyên môn giảng viên' => 'Giảng viên có chuyên môn em quan tâm',
                'Giảng viên mong muốn' => 'Giảng viên em mong muốn',
                default => $why,
            };
        };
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
            // Không ẩn đề tài khi hồ sơ chưa có kỹ năng bắt buộc: sinh viên vẫn xem/đăng ký được, kèm lưu ý rõ ràng.
            $missing = array_values(array_filter($topic['metadata']['requirements'] ?? [], static fn($req) =>
                !in_array(ProjectMatchingService::labelKey($req), ProjectMatchingService::labelKeys(array_merge($profile['skills'] ?? [], $profile['technology'] ?? [])), true)));
            [$score,$why] = ProjectMatchingService::similarity($profile, $topic['metadata'], $input['profiles']['lecturer'][$supervisor] ?? [], $topic);
            $catalog[$id] = $topic + compact('score','why','missing');
        }
        uasort($catalog, static fn(array $a,array $b): int => [$b['score'],$a['code']] <=> [$a['score'],$b['code']]);
        $registrationReason = ProjectMatchingService::registrationBlockReason($s, $input, $actor);
        $canSave = $registrationReason === null;
        ?>
        <?php
        $visible = array_filter($catalog, static fn($t) =>
            ($subjectKey === '' || array_filter($t['metadata']['fields'] ?? [], static fn($f) => str_contains(ProjectMatchingService::labelKey($f), $subjectKey)))
            && (!$supervisorFilter || (int)$t['supervisor_id'] === $supervisorFilter));
        $hasProfile = (bool)array_filter(array_map(static fn($k) => $profile[$k] ?? [], ['fields','skills','technology','keywords','research','preferred_lecturer']));
        ?>
        <section class="card mb-3" id="catalog-region" data-nav-region aria-labelledby="catalog-title">
            <div class="card-header"><div><h2 class="card-title" id="catalog-title">Danh mục đề tài và gợi ý</h2>
                <p class="ui-section-description mb-0">Đề tài đồ án đã duyệt trong đợt. Gợi ý chỉ để tham khảo, em có thể chọn bất kỳ đề tài nào.</p></div></div>
            <form method="get" action="<?= $escape($url) ?>" class="card-body ui-filter-bar" data-nav-anchor>
                <input type="hidden" name="mode" value="student"><input type="hidden" name="period_id" value="<?= $period ?>">
                <div class="ui-filter-field"><label class="form-label" for="cat-subject">Lĩnh vực</label>
                    <input class="form-control" id="cat-subject" name="subject" list="sg-fields" maxlength="100" value="<?= $escape($subject) ?>" placeholder="Tất cả lĩnh vực"></div>
                <div class="ui-filter-field"><label class="form-label" for="cat-supervisor">Giảng viên</label>
                    <select class="form-select" id="cat-supervisor" name="supervisor_id" data-searchable-select>
                        <option value="">Tất cả giảng viên</option>
                        <?php foreach ($supervisorIds as $sid): ?><option value="<?= (int)$sid ?>" <?= $supervisorFilter === $sid ? 'selected' : '' ?>><?= $escape($name('lecturer', $sid)) ?></option><?php endforeach ?>
                    </select></div>
                <div class="ui-filter-actions"><button class="btn btn-primary"><i class="ti ti-filter me-1" aria-hidden="true"></i>Lọc</button>
                    <?php if ($subject !== '' || $supervisorFilter || $supervisorInvalid): ?><a class="btn btn-outline-secondary" href="<?= $escape($url) ?>?mode=student&amp;period_id=<?= $period ?>">Đặt lại</a><?php endif ?></div>
            </form>
            <div data-nav-content>
            <?php if ($supervisorInvalid): ?><div class="alert alert-warning mx-3">Giảng viên đã chọn không có đề tài trong đợt này nên bộ lọc giảng viên được bỏ qua.</div><?php endif ?>
            <p class="text-secondary small mx-3">Tỷ lệ là điểm khớp nhãn trong hồ sơ, không phải xác suất được phân công. Lĩnh vực 30%, kỹ năng 25%, công nghệ 20%, từ khóa/nghiên cứu 15%, chuyên môn giảng viên 5%, giảng viên mong muốn 5%.</p>
            <?php if ($registrationReason !== null): ?><div class="alert alert-info mx-3"><?= $escape($registrationReason) ?></div><?php endif ?>
            <?php if (!$hasProfile): ?>
                <div class="alert alert-info mx-3"><i class="ti ti-info-circle me-1" aria-hidden="true"></i>Em chưa khai báo sở thích và kỹ năng nên danh mục đang hiển thị theo mã đề tài. Bổ sung ở mục “Sở thích và kỹ năng” để nhận gợi ý; không bắt buộc để đăng ký.</div>
            <?php elseif (!array_filter(array_column($catalog, 'score'))): ?>
                <div class="alert alert-info mx-3"><i class="ti ti-info-circle me-1" aria-hidden="true"></i>Chưa tìm thấy đề tài khớp với hồ sơ của em. Em vẫn có thể xem và chọn trong toàn bộ danh mục.</div>
            <?php endif ?>
            <div class="table-responsive">
                <table class="table card-table ui-data-table"><thead><tr><th>Đề tài và giảng viên</th><th>Lĩnh vực, kỹ năng</th><th>Gợi ý</th><th class="text-end">Suất còn lại</th><th class="w-1">Thao tác</th></tr></thead><tbody>
                <?php foreach ($visible as $id => $topic): $lecturer = $name('lecturer', (int)$topic['supervisor_id']); ?>
                    <tr><td><strong class="text-body"><?= $escape($topic['name']) ?></strong><span class="ui-table-subtitle"><?= $escape($topic['code']) ?> · <?= $escape($lecturer) ?></span></td>
                    <td><?= $escape(implode(', ', $topic['metadata']['fields'] ?? [])) ?: '<span class="text-secondary">—</span>' ?>
                        <?php if ($topic['metadata']['skills'] ?? []): ?><span class="ui-table-subtitle"><?= $escape(implode(', ', $topic['metadata']['skills'])) ?></span><?php endif ?>
                        <?php if ($topic['missing']): ?><small class="d-block text-warning-emphasis mt-1"><i class="ti ti-alert-triangle me-1" aria-hidden="true"></i>Yêu cầu: <?= $escape(implode(', ', $topic['missing'])) ?> — chưa có trong hồ sơ của em</small><?php endif ?>
                    </td>
                    <td><?php if ($hasProfile): ?><span class="ui-badge ui-tone-green"><?= (int)$topic['score'] ?>% phù hợp</span>
                        <?php foreach (array_slice($topic['why'], 0, 2) as $why): ?><small class="d-block mt-1 text-secondary"><?= $escape($reasonText($why)) ?></small><?php endforeach ?>
                        <?php else: ?><span class="text-secondary">—</span><?php endif ?></td>
                    <td class="text-end"><?= max(0, min($input['topicRemaining'][$id], $input['remaining'][(int)$topic['supervisor_id']] ?? 0)) ?></td>
                    <td class="text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="<?= $escape($baseUrl) ?>/topics/detail?id=<?= $id ?>">Chi tiết</a>
                    <?php if ($canSave): $registeredPriority = array_search((int)$id, $priorities, true); ?>
                        <button class="btn btn-sm btn-outline-primary" type="button" data-pick-topic="<?= $id ?>" <?= $registeredPriority === false && count($priorities) >= 3 ? 'disabled title="Bạn đã đạt số lượng nguyện vọng tối đa."' : '' ?>><?= $registeredPriority !== false ? 'Đã đăng ký · NV' . (int)$registeredPriority : 'Thêm nguyện vọng' ?></button>
                    <?php endif ?></td></tr>
                <?php endforeach ?>
                <?php if (!$visible): ?><tr><td colspan="5" class="ui-empty-state"><i class="ti ti-search-off" aria-hidden="true"></i><?= $catalog ? 'Không có đề tài phù hợp bộ lọc. Thử bỏ bớt điều kiện lọc.' : 'Đợt này chưa có đề tài đồ án được duyệt.' ?></td></tr><?php endif ?>
                </tbody></table>
            </div>
            </div>
        </section>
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
        const refreshWishButtons = () => {
            const chosen = projectWishes.map(select => select.value);
            const count = chosen.filter(id => id !== '0').length;
            document.querySelectorAll('[data-pick-topic]').forEach(button => {
                const priority = chosen.indexOf(button.dataset.pickTopic);
                const label = priority >= 0 ? `Đã đăng ký · NV${priority + 1}` : 'Thêm nguyện vọng';
                if (button.textContent !== label) button.textContent = label;
                button.disabled = priority < 0 && count >= 3;
                button.title = button.disabled ? 'Bạn đã đạt số lượng nguyện vọng tối đa.' : '';
            });
        };
        projectForm.addEventListener('wish-order:changed', refreshWishButtons);
        new MutationObserver(refreshWishButtons).observe(document.getElementById('catalog-region'), {childList: true, subtree: true});
        refreshWishButtons();
        // Ủy quyền sự kiện: danh mục có thể được tải lại tại chỗ khi lọc.
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-pick-topic]');
            if (!button) return;
            const id = button.dataset.pickTopic;
            let slot = projectWishes.find(select => select.value === id);
            slot ??= projectWishes.find(select => select.value === '0');
            if (slot) { slot.value = id; slot.dispatchEvent(new Event('change', {bubbles: true})); }
            const target = slot ?? projectWishes[0];
            target.scrollIntoView({block: 'center', behavior: 'instant'});
            target.focus({preventScroll: true});
        });
        projectForm.addEventListener('submit', event => {
            const wishes = projectWishes.map(select => select.value).filter(value => value !== '0');
            const backup = [...projectForm.elements['fallbacks[]'].selectedOptions].map(option => option.value);
            if (new Set([...wishes, ...backup]).size !== wishes.length + backup.length) {
                event.preventDefault();
                alert('Không chọn trùng đề tài giữa nguyện vọng và phương án dự phòng.');
            }
        });
        </script>
        <?php else: ?><div class="alert alert-info"><?= $escape($registrationReason) ?></div><?php endif ?>
        <a class="btn btn-outline-primary mt-3" href="<?= $escape($baseUrl) ?>/assignments/my-result?period_id=<?= $period ?>">Xem kết quả đã công bố</a>
    <?php elseif ($role === 'lecturer'): ?>
        <?php // Trưởng bộ môn và Quản trị viên được chuyển sang trang gộp /assignments (xem ProjectMatchingController::index). ?>
        <?php require __DIR__ . '/reviews.php' ?>
    <?php endif ?>
</div>
<script src="<?= $escape($baseUrl) ?>/assets/js/wish-order.js"></script>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
