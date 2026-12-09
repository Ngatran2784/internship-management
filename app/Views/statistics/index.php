<?php
/**
 * Trang thống kê tối thiểu: chọn báo cáo, lọc theo đợt/doanh nghiệp và xuất Excel. Dashboard biểu đồ dùng lại /statistics/data.
 * Biến: $reports [key => [title, roles]], $report, $data (kết quả StatisticsService::run hoặc null),
 *       $error, $options [periods, enterprises], $query [period_id, enterprise_id].
 */
$pageTitle = $pageHeading = 'Thống kê và xuất Excel';
$activePage = 'statistics';
require dirname(__DIR__) . '/layouts/header.php';

$format = static function (mixed $value, string $type): string {
    if ($value === null) {
        return '—';
    }
    return match ($type) {
        'int' => number_format((int)$value, 0, ',', '.'),
        'decimal' => number_format((float)$value, 2, ',', '.'),
        'datetime' => date('d/m/Y H:i', strtotime((string)$value) ?: 0),
        'date' => date('d/m/Y', strtotime((string)$value) ?: 0),
        default => (string)$value,
    };
};
$queryFor = static fn(array $extra): string => http_build_query(array_filter(
    $extra + ['period_id' => $query['period_id'], 'enterprise_id' => $query['enterprise_id']],
    static fn($v): bool => $v !== '' && $v !== null
));
$stateBadges = [
    'ready' => ['bg-success-lt', 'Có dữ liệu'],
    'empty' => ['bg-secondary-lt', 'Không có dữ liệu phù hợp'],
    'pending_dependency' => ['bg-warning-lt', 'Chờ chức năng phụ thuộc'],
];
?>
<div class="container-xl">
    <ul class="nav nav-tabs mb-3" role="tablist">
        <?php foreach ($reports as $key => $meta): ?>
            <li class="nav-item">
                <a class="nav-link<?= $key === $report ? ' active' : '' ?>"
                   href="<?= $escape($baseUrl . '/statistics?' . $queryFor(['report' => $key])) ?>"><?= $escape($meta['title']) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>

    <form class="card card-body mb-3" method="get" action="<?= $escape($baseUrl . '/statistics') ?>">
        <input type="hidden" name="report" value="<?= $escape($report) ?>">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="filter-period">Đợt</label>
                <select class="form-select" id="filter-period" name="period_id">
                    <option value="">Tất cả các đợt</option>
                    <?php foreach ($options['periods'] as $period): ?>
                        <option value="<?= (int)$period['id'] ?>" <?= (string)$period['id'] === $query['period_id'] ? 'selected' : '' ?>>
                            <?= $escape($period['code'] . ' - ' . $period['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($options['enterprises'] !== []): ?>
                <div class="col-md-4">
                    <label class="form-label" for="filter-enterprise">Doanh nghiệp</label>
                    <select class="form-select" id="filter-enterprise" name="enterprise_id">
                        <option value="">Tất cả trong phạm vi</option>
                        <?php foreach ($options['enterprises'] as $enterprise): ?>
                            <option value="<?= (int)$enterprise['id'] ?>" <?= (string)$enterprise['id'] === $query['enterprise_id'] ? 'selected' : '' ?>>
                                <?= $escape($enterprise['code'] . ' - ' . $enterprise['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-md-4 d-flex gap-2">
                <button class="btn btn-primary" type="submit"><i class="ti ti-filter me-1"></i>Lọc</button>
                <?php if ($data !== null): ?>
                    <a class="btn btn-success" href="<?= $escape($baseUrl . '/statistics/export?' . $queryFor(['report' => $report])) ?>">
                        <i class="ti ti-file-spreadsheet me-1"></i>Xuất Excel
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= $escape($error) ?></div>
    <?php elseif ($data !== null): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= $escape($data['title']) ?></h3>
                <?php [$badge, $label] = $stateBadges[$data['state']] ?? ['bg-secondary-lt', $data['state']]; ?>
                <span class="badge <?= $escape($badge) ?> ms-auto"><?= $escape($label) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                    <tr>
                        <?php foreach ($data['columns'] as $column): ?>
                            <th title="<?= $escape($data['definitions'][$column['key']] ?? '') ?>"><?= $escape($column['label']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($data['rows'] === []): ?>
                        <tr><td colspan="<?= count($data['columns']) ?>" class="text-center text-secondary py-4">
                            <?= $data['state'] === 'pending_dependency' ? 'Chưa có dữ liệu do chức năng phụ thuộc chưa sẵn sàng.' : 'Không có dữ liệu phù hợp bộ lọc.' ?>
                        </td></tr>
                    <?php endif; ?>
                    <?php foreach ($data['rows'] as $row): ?>
                        <tr>
                            <?php foreach ($data['columns'] as $column): ?>
                                <td><?= $escape($format($row[$column['key']] ?? null, $column['type'])) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($data['notes'] !== []): ?>
                <div class="card-footer text-secondary">
                    <?php foreach ($data['notes'] as $note): ?>
                        <div><i class="ti ti-info-circle me-1"></i><?= $escape($note) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
