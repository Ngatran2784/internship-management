<?php
/**
 * Ứng tuyển vị trí thực tập: sinh viên ứng tuyển / rút đơn; doanh nghiệp tiếp nhận / từ chối; nhà trường theo dõi.
 */
use App\Models\PositionApplication;

$titles = ['student' => 'Ứng tuyển vị trí thực tập', 'enterprise' => 'Đơn ứng tuyển vào doanh nghiệp', 'school' => 'Theo dõi đơn ứng tuyển'];
$pageTitle = $titles[$mode];
$pageHeading = $titles[$mode];
$pageDescription = $mode === 'student'
    ? 'Ứng tuyển vị trí đã được nhà trường duyệt trong đợt bạn được phân công thực tập'
    : ($mode === 'enterprise' ? 'Tiếp nhận hoặc từ chối sinh viên ứng tuyển vào vị trí của doanh nghiệp' : 'Nhà trường theo dõi; doanh nghiệp là bên xét đơn');
$activePage = 'applications';
require dirname(__DIR__) . '/layouts/header.php';
$escape = static fn(mixed $v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES, 'UTF-8');
$badge = ['pending' => 'bg-yellow-lt', 'accepted' => 'bg-green-lt', 'rejected' => 'bg-red-lt', 'withdrawn' => 'bg-secondary-lt'];
$hidden = '<input type="hidden" name="_csrf" value="' . $escape($csrf) . '">';
?>
<div class="container-xl my-4">
    <?php if (!empty($success)): ?><div class="alert alert-success"><?= $escape($success) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger" data-application-error><?= $escape($error) ?></div><?php endif; ?>

    <?php if ($mode === 'student'): ?>
    <section class="card mb-3">
        <div class="card-header"><h2 class="card-title">Vị trí đang tiếp nhận</h2></div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table" data-open-positions>
                <thead><tr><th>Doanh nghiệp</th><th>Vị trí</th><th>Đợt</th><th>Còn nhận</th><th>Ứng tuyển</th></tr></thead>
                <tbody>
                <?php foreach ($positions as $p): ?>
                    <tr data-position-id="<?= (int)$p['id'] ?>">
                        <td><?= $escape($p['enterprise_name']) ?></td>
                        <td><a href="<?= $escape($baseUrl) ?>/positions/detail?id=<?= (int)$p['id'] ?>"><?= $escape($p['code'] . ' · ' . $p['title']) ?></a>
                            <?php if (!empty($p['topic_code'])): ?><div class="small text-secondary">Đề tài: <?= $escape($p['topic_code']) ?></div><?php endif; ?></td>
                        <td><?= $escape($p['period_code']) ?></td>
                        <td><?= (int)$p['remaining'] ?>/<?= (int)$p['capacity'] ?></td>
                        <td>
                            <?php if ($p['block_reason'] === null): ?>
                                <form method="post" action="<?= $escape($baseUrl) ?>/applications/apply" class="d-flex gap-2">
                                    <?= $hidden ?><input type="hidden" name="position_id" value="<?= (int)$p['id'] ?>">
                                    <input class="form-control form-control-sm" name="motivation" maxlength="1000" placeholder="Giới thiệu ngắn (không bắt buộc)">
                                    <button class="btn btn-sm btn-primary">Ứng tuyển</button>
                                </form>
                            <?php else: ?><span class="text-secondary small"><?= $escape($p['block_reason']) ?></span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$positions): ?><tr><td colspan="5" class="text-secondary">Chưa có vị trí đang tiếp nhận trong đợt bạn được phân công thực tập (vị trí cần được nhà trường duyệt và bạn cần có phân công đã công bố).</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <section class="card">
        <div class="card-header d-flex justify-content-between">
            <h2 class="card-title"><?= $mode === 'student' ? 'Đơn của tôi' : 'Đơn ứng tuyển' ?></h2>
            <form method="get" class="d-flex gap-2"><input type="hidden" name="mode" value="<?= $escape($mode) ?>">
                <select class="form-select form-select-sm" name="status" onchange="this.form.submit()">
                    <option value="">Tất cả trạng thái</option>
                    <?php foreach (PositionApplication::STATUS_LABELS as $code => $label): ?><option value="<?= $escape($code) ?>" <?= $status === $code ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?>
                </select></form>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table" data-applications>
                <thead><tr><?php if ($mode !== 'student'): ?><th>Sinh viên</th><?php endif; ?><th>Doanh nghiệp · vị trí</th><th>Đề tài</th><th>Thư giới thiệu</th><th>Trạng thái</th><th>Xử lý</th></tr></thead>
                <tbody>
                <?php foreach ($applications as $a): ?>
                    <tr data-application-id="<?= (int)$a['id'] ?>">
                        <?php if ($mode !== 'student'): ?><td><?= $escape($a['student_code']) ?><div class="small text-secondary"><?= $escape($a['student_name']) ?></div></td><?php endif; ?>
                        <td><?= $escape($a['enterprise_name']) ?><div class="small text-secondary"><?= $escape($a['position_code'] . ' · ' . $a['position_title']) ?></div></td>
                        <td><?= $escape($a['topic_code']) ?></td>
                        <td class="small"><?= $escape($a['motivation'] ?? '') ?></td>
                        <td><span class="badge <?= $badge[$a['status']] ?? '' ?>"><?= $escape(PositionApplication::STATUS_LABELS[$a['status']] ?? $a['status']) ?></span>
                            <?php if (!empty($a['decision_note'])): ?><div class="small text-secondary"><?= $escape($a['decision_note']) ?></div><?php endif; ?></td>
                        <td>
                            <?php if ($a['status'] === 'pending' && $mode === 'student'): ?>
                                <form method="post" action="<?= $escape($baseUrl) ?>/applications/withdraw"><?= $hidden ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm btn-outline-secondary">Rút đơn</button></form>
                            <?php elseif ($a['status'] === 'pending' && $mode === 'enterprise'): ?>
                                <form method="post" action="<?= $escape($baseUrl) ?>/applications/decide" class="d-flex gap-1">
                                    <?= $hidden ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                    <input class="form-control form-control-sm" name="note" maxlength="255" placeholder="Ghi chú / lý do từ chối">
                                    <button class="btn btn-sm btn-success" name="decision" value="accept">Tiếp nhận</button>
                                    <button class="btn btn-sm btn-outline-danger" name="decision" value="reject">Từ chối</button>
                                </form>
                            <?php else: ?><span class="small text-secondary"><?= $escape(trim(($a['decided_by_name'] ?? '') . ' ' . ($a['decided_at'] ?? ''))) ?></span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$applications): ?><tr><td colspan="6" class="text-secondary">Chưa có đơn ứng tuyển.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= \App\Core\Pager::footer($pager, $baseUrl . '/applications', ['mode' => $mode, 'status' => $status]) ?>
    </section>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
