<?php
/**
 * Dashboard thống kê và bộ lọc (tích hợp /statistics, /statistics/data, /statistics/export).
 *
 * Biến kỳ vọng từ StatisticsController::index():
 * - array $reports   [key => ['title' => ..., 'roles' => [...]]]
 * - string $report   Khóa báo cáo đang chọn
 * - array|null $data Kết quả từ StatisticsService::run() hoặc null khi lỗi
 * - string|null $error
 * - array $options   ['periods' => [...], 'enterprises' => [...]]
 * - array $query     ['period_id' => string, 'enterprise_id' => string]
 */

$pageTitle = $pageHeading = 'Thống kê và xuất Excel';
$activePage = 'statistics';
require dirname(__DIR__) . '/layouts/header.php';

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string)$value : '',
    ENT_QUOTES,
    'UTF-8'
);

$reports = is_array($reports ?? null) ? $reports : [];
$report = is_string($report ?? null) ? $report : (array_key_first($reports) ?? 'students');
$data = is_array($data ?? null) ? $data : null;
$error = isset($error) && $error !== '' ? (string)$error : null;
$options = is_array($options ?? null) ? $options : ['periods' => [], 'enterprises' => []];
$options['periods'] = is_array($options['periods'] ?? null) ? $options['periods'] : [];
$options['enterprises'] = is_array($options['enterprises'] ?? null) ? $options['enterprises'] : [];
$query = is_array($query ?? null) ? $query : ['period_id' => '', 'enterprise_id' => ''];

$format = static function (mixed $value, string $type): string {
    if ($value === null || $value === '') {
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

$queryFor = static fn (array $extra): string => http_build_query(array_filter(
    $extra + [
        'period_id' => $query['period_id'] ?? '',
        'enterprise_id' => $query['enterprise_id'] ?? '',
    ],
    static fn ($v): bool => $v !== '' && $v !== null
));

$stateBadges = [
    'ready' => ['bg-success-lt text-success', 'Có dữ liệu'],
    'empty' => ['bg-secondary-lt text-secondary', 'Không có dữ liệu phù hợp'],
    'pending_dependency' => ['bg-warning-lt text-warning', 'Chờ chức năng phụ thuộc'],
];

$summaryMeta = [
    'students' => [
        ['key' => 'participants', 'label' => 'SV tham gia', 'icon' => 'ti-users', 'color' => 'primary'],
        ['key' => 'published', 'label' => 'Đã công bố', 'icon' => 'ti-circle-check', 'color' => 'success'],
        ['key' => 'draft', 'label' => 'Dự thảo', 'icon' => 'ti-edit', 'color' => 'warning'],
        ['key' => 'unassigned', 'label' => 'Chưa phân công', 'icon' => 'ti-user-question', 'color' => 'orange'],
        ['key' => 'placed', 'label' => 'Đang thực tập DN', 'icon' => 'ti-building', 'color' => 'azure'],
    ],
    'topics' => [
        ['key' => 'topics_total', 'label' => 'Tổng đề tài', 'icon' => 'ti-books', 'color' => 'primary'],
        ['key' => 'approved', 'label' => 'Đã duyệt', 'icon' => 'ti-check', 'color' => 'success'],
        ['key' => 'pending', 'label' => 'Chờ duyệt', 'icon' => 'ti-clock', 'color' => 'warning'],
        ['key' => 'approved_capacity', 'label' => 'Chỉ tiêu đã duyệt', 'icon' => 'ti-users-group', 'color' => 'azure'],
        ['key' => 'assigned', 'label' => 'Đã phân công', 'icon' => 'ti-user-check', 'color' => 'teal'],
        ['key' => 'remaining', 'label' => 'Còn trống', 'icon' => 'ti-circle-plus', 'color' => 'purple'],
    ],
    'positions' => [
        ['key' => 'positions_total', 'label' => 'Tổng vị trí', 'icon' => 'ti-briefcase', 'color' => 'primary'],
        ['key' => 'open', 'label' => 'Đang nhận', 'icon' => 'ti-door-enter', 'color' => 'success'],
        ['key' => 'capacity', 'label' => 'Tổng chỉ tiêu', 'icon' => 'ti-users', 'color' => 'azure'],
        ['key' => 'occupied', 'label' => 'Đã tiếp nhận', 'icon' => 'ti-user-check', 'color' => 'teal'],
        ['key' => 'remaining_open', 'label' => 'Còn trống (đang mở)', 'icon' => 'ti-circle-plus', 'color' => 'warning'],
    ],
    'submissions' => [
        ['key' => 'required', 'label' => 'Lượt cần nộp', 'icon' => 'ti-file-text', 'color' => 'primary'],
        ['key' => 'submitted', 'label' => 'Đã nộp', 'icon' => 'ti-file-check', 'color' => 'azure'],
        ['key' => 'on_time', 'label' => 'Đúng hạn', 'icon' => 'ti-clock-check', 'color' => 'success'],
        ['key' => 'late', 'label' => 'Trễ hạn', 'icon' => 'ti-clock-exclamation', 'color' => 'warning'],
        ['key' => 'missing_overdue', 'label' => 'Chưa nộp quá hạn', 'icon' => 'ti-alert-triangle', 'color' => 'danger'],
        ['key' => 'approved', 'label' => 'Đã duyệt', 'icon' => 'ti-award', 'color' => 'teal'],
    ],
    'results' => [
        ['key' => 'assignments', 'label' => 'Phân công công bố', 'icon' => 'ti-users', 'color' => 'primary'],
        ['key' => 'supervisor_published', 'label' => 'Phiếu GVHD công bố', 'icon' => 'ti-user-check', 'color' => 'success'],
        ['key' => 'reviewer_published', 'label' => 'Phiếu GVPB công bố', 'icon' => 'ti-clipboard-check', 'color' => 'azure'],
        ['key' => 'final_published', 'label' => 'Có điểm tổng kết', 'icon' => 'ti-award', 'color' => 'teal'],
    ],
];

$safeJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
?>

<div class="container-xl my-3 stats-dashboard"
     id="statistics-dashboard"
     data-base-url="<?= $escape($baseUrl) ?>"
     data-current-report="<?= $escape($report) ?>">

    <!-- Điều hướng các loại báo cáo theo vai trò -->
    <ul class="nav nav-tabs mb-3" id="stats-report-tabs" role="tablist">
        <?php foreach ($reports as $key => $meta): ?>
            <li class="nav-item" role="presentation">
                <a class="nav-link<?= $key === $report ? ' active' : '' ?>"
                   data-report-tab="<?= $escape($key) ?>"
                   href="<?= $escape($baseUrl . '/statistics?' . $queryFor(['report' => $key])) ?>">
                    <?= $escape($meta['title'] ?? $key) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <!-- Thanh bộ lọc -->
    <form class="card border-0 shadow-sm mb-4" id="stats-filter-form" method="get" action="<?= $escape($baseUrl . '/statistics') ?>">
        <div class="card-body">
            <input type="hidden" name="report" id="stats-report-input" value="<?= $escape($report) ?>">
            <div class="ui-filter-bar">
                <div class="ui-filter-field">
                    <label class="form-label" for="filter-period">Đợt thực tập / đồ án</label>
                    <select class="form-select" id="filter-period" name="period_id">
                        <option value="">Tất cả các đợt</option>
                        <?php foreach ($options['periods'] as $period): ?>
                            <option value="<?= (int)$period['id'] ?>" <?= (string)$period['id'] === (string)($query['period_id'] ?? '') ? 'selected' : '' ?>>
                                <?= $escape(($period['code'] ?? '') . ' - ' . ($period['name'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($options['enterprises'] !== []): ?>
                    <div class="ui-filter-field">
                        <label class="form-label" for="filter-enterprise">Doanh nghiệp</label>
                        <select class="form-select" id="filter-enterprise" name="enterprise_id">
                            <option value="">Tất cả trong phạm vi</option>
                            <?php foreach ($options['enterprises'] as $enterprise): ?>
                                <option value="<?= (int)$enterprise['id'] ?>" <?= (string)$enterprise['id'] === (string)($query['enterprise_id'] ?? '') ? 'selected' : '' ?>>
                                    <?= $escape(($enterprise['code'] ?? '') . ' - ' . ($enterprise['name'] ?? '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="ui-filter-actions">
                    <button class="btn btn-primary" type="submit" id="btn-apply-filter">
                        <i class="ti ti-filter me-1"></i>Áp dụng bộ lọc
                    </button>
                    <a class="btn btn-outline-secondary"
                       id="btn-reset-filter"
                       href="<?= $escape($baseUrl . '/statistics?report=' . rawurlencode($report)) ?>">
                        <i class="ti ti-rotate-clockwise me-1"></i>Đặt lại
                    </a>
                    <a class="btn btn-success<?= $data === null ? ' d-none' : '' ?>"
                       id="btn-export-excel"
                       href="<?= $escape($baseUrl . '/statistics/export?' . $queryFor(['report' => $report])) ?>">
                        <i class="ti ti-file-spreadsheet me-1"></i>Xuất Excel
                    </a>
                </div>
            </div>
        </div>
    </form>

    <!-- Trạng thái đang tải -->
    <div id="stats-loading" class="card border-0 shadow-sm mb-4 d-none" aria-live="polite">
        <div class="card-body text-center py-5">
            <div class="spinner-border text-primary mb-2" role="status"></div>
            <div class="text-secondary">Đang tải dữ liệu thống kê...</div>
        </div>
    </div>

    <!-- Thông báo lỗi API / Export -->
    <div id="stats-error-box" class="alert alert-danger <?= $error === null ? 'd-none' : '' ?> mb-4" role="alert">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <i class="ti ti-alert-circle me-2"></i>
                <span id="stats-error-text"><?= $escape($error ?? '') ?></span>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger" id="btn-retry-stats">
                <i class="ti ti-refresh me-1"></i>Thử tải lại
            </button>
        </div>
    </div>

    <!-- Vùng nội dung dữ liệu thật (bị xóa/ẩn khi tải thất bại để không hiển thị số cũ) -->
    <div id="stats-content" class="<?= $error !== null || $data === null ? 'd-none' : '' ?>">
        <!-- Thẻ tổng quan KPI -->
        <div class="row row-deck row-cards mb-4" id="stats-kpi-cards">
            <?php if ($data !== null): ?>
                <?php
                $summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
                $cards = $summaryMeta[$report] ?? [];
                foreach ($cards as $card):
                    if (!array_key_exists($card['key'], $summary)) {
                        continue;
                    }
                    $val = $summary[$card['key']];
                ?>
                    <div class="col-6 col-md-4 col-xl">
                        <div class="card card-sm border-0 shadow-sm">
                            <div class="card-body">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="avatar bg-<?= $escape($card['color']) ?>-lt text-<?= $escape($card['color']) ?>">
                                        <i class="ti <?= $escape($card['icon']) ?> fs-2"></i>
                                    </span>
                                    <div>
                                        <div class="subheader"><?= $escape($card['label']) ?></div>
                                        <div class="h2 mb-0"><?= $val === null ? '—' : $escape(number_format((int)$val, 0, ',', '.')) ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Biểu đồ trực quan -->
        <div class="card border-0 shadow-sm mb-4" id="stats-chart-card">
            <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h2 class="card-title h4 mb-0" id="stats-chart-title">
                    Biểu đồ: <?= $escape($data['title'] ?? '') ?>
                </h2>
                <div class="d-flex flex-wrap gap-2 small" id="stats-chart-legend"></div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <div id="stats-chart-container" class="w-100" style="min-height: 220px;"></div>
                </div>
                <div id="stats-chart-empty" class="text-center text-secondary py-4 d-none">
                    Không có dữ liệu để vẽ biểu đồ cho phạm vi bộ lọc hiện tại.
                </div>
            </div>
        </div>

        <!-- Bảng số liệu chi tiết -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h2 class="card-title h4 mb-0" id="stats-table-title"><?= $escape($data['title'] ?? '') ?></h2>
                    <div class="text-secondary small mt-1" id="stats-generated-at">
                        <?= !empty($data['generated_at']) ? 'Cập nhật lúc: ' . $escape($format($data['generated_at'], 'datetime')) : '' ?>
                    </div>
                </div>
                <?php
                $state = (string)($data['state'] ?? 'empty');
                [$badgeClass, $stateLabel] = $stateBadges[$state] ?? ['bg-secondary-lt text-secondary', $state];
                ?>
                <span class="badge <?= $escape($badgeClass) ?>" id="stats-state-badge"><?= $escape($stateLabel) ?></span>
            </div>

            <div class="table-responsive">
                <table class="table table-vcenter table-hover card-table" id="stats-table">
                    <thead>
                        <tr id="stats-table-head">
                            <?php if ($data !== null): ?>
                                <?php foreach ($data['columns'] as $column): ?>
                                    <th title="<?= $escape($data['definitions'][$column['key']] ?? '') ?>">
                                        <?= $escape($column['label']) ?>
                                    </th>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="stats-table-body">
                        <?php if ($data !== null): ?>
                            <?php if ($data['rows'] === []): ?>
                                <tr>
                                    <td colspan="<?= max(1, count($data['columns'])) ?>" class="text-center text-secondary py-4">
                                        <?= $data['state'] === 'pending_dependency'
                                            ? 'Chưa có dữ liệu do chức năng phụ thuộc chưa sẵn sàng.'
                                            : 'Không có dữ liệu phù hợp bộ lọc.' ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($data['rows'] as $row): ?>
                                    <tr>
                                        <?php foreach ($data['columns'] as $column): ?>
                                            <td><?= $escape($format($row[$column['key']] ?? null, (string)$column['type'])) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="card-footer text-secondary small <?= empty($data['notes']) ? 'd-none' : '' ?>" id="stats-notes">
                <?php if (!empty($data['notes'])): ?>
                    <?php foreach ($data['notes'] as $note): ?>
                        <div><i class="ti ti-info-circle me-1"></i><?= $escape($note) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Chú giải định nghĩa chỉ số -->
        <div class="card border-0 shadow-sm <?= empty($data['definitions']) ? 'd-none' : '' ?>" id="stats-definitions-card">
            <div class="card-header py-2">
                <h3 class="card-title h5 mb-0">
                    <i class="ti ti-help-circle text-primary me-1"></i>Định nghĩa chỉ số thống kê
                </h3>
            </div>
            <div class="card-body py-2">
                <dl class="row mb-0 small" id="stats-definitions-list">
                    <?php if ($data !== null && !empty($data['definitions'])): ?>
                        <?php
                        $colLabels = array_column($data['columns'], 'label', 'key');
                        foreach ($data['definitions'] as $defKey => $defText):
                        ?>
                            <dt class="col-sm-3 text-dark"><?= $escape($colLabels[$defKey] ?? $defKey) ?></dt>
                            <dd class="col-sm-9 text-secondary"><?= $escape($defText) ?></dd>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
</div>

<script>
(() => {
    const root = document.getElementById('statistics-dashboard');
    if (!root) return;

    const baseUrl = root.dataset.baseUrl || '';
    const form = document.getElementById('stats-filter-form');
    const reportInput = document.getElementById('stats-report-input');
    const periodSelect = document.getElementById('filter-period');
    const enterpriseSelect = document.getElementById('filter-enterprise');
    const exportBtn = document.getElementById('btn-export-excel');
    const resetBtn = document.getElementById('btn-reset-filter');
    const retryBtn = document.getElementById('btn-retry-stats');

    const loadingBox = document.getElementById('stats-loading');
    const errorBox = document.getElementById('stats-error-box');
    const errorText = document.getElementById('stats-error-text');
    const contentBox = document.getElementById('stats-content');

    const kpiContainer = document.getElementById('stats-kpi-cards');
    const chartTitle = document.getElementById('stats-chart-title');
    const chartLegend = document.getElementById('stats-chart-legend');
    const chartContainer = document.getElementById('stats-chart-container');
    const chartEmpty = document.getElementById('stats-chart-empty');
    const tableTitle = document.getElementById('stats-table-title');
    const generatedAt = document.getElementById('stats-generated-at');
    const stateBadge = document.getElementById('stats-state-badge');
    const tableHead = document.getElementById('stats-table-head');
    const tableBody = document.getElementById('stats-table-body');
    const notesBox = document.getElementById('stats-notes');
    const defsCard = document.getElementById('stats-definitions-card');
    const defsList = document.getElementById('stats-definitions-list');

    const SUMMARY_META = <?= json_encode($summaryMeta, $safeJsonFlags) ?: '{}' ?>;
    const INITIAL_DATA = <?= json_encode($data, $safeJsonFlags) ?: 'null' ?>;

    const CHART_SERIES = {
        students: {
            labelKeys: ['period_code', 'period_name'],
            series: [
                { key: 'published', label: 'Đã công bố', color: '#2fb344' },
                { key: 'draft', label: 'Dự thảo', color: '#f59f00' },
                { key: 'unassigned', label: 'Chưa phân công', color: '#d63939' },
                { key: 'placed', label: 'Đang thực tập DN', color: '#003B71' }
            ]
        },
        topics: {
            labelKeys: ['period_code', 'period_name'],
            series: [
                { key: 'approved', label: 'Đã duyệt', color: '#2fb344' },
                { key: 'pending', label: 'Chờ duyệt', color: '#f59f00' },
                { key: 'assigned', label: 'Đã phân công', color: '#003B71' },
                { key: 'remaining', label: 'Còn trống', color: '#1769AA' }
            ]
        },
        positions: {
            labelKeys: ['enterprise_code', 'period_code'],
            series: [
                { key: 'capacity', label: 'Chỉ tiêu', color: '#003B71' },
                { key: 'occupied', label: 'Đã tiếp nhận', color: '#2fb344' },
                { key: 'remaining_open', label: 'Còn trống', color: '#f59f00' }
            ]
        },
        submissions: {
            labelKeys: ['milestone_title', 'period_code'],
            series: [
                { key: 'on_time', label: 'Đúng hạn', color: '#2fb344' },
                { key: 'late', label: 'Trễ hạn', color: '#f59f00' },
                { key: 'missing_overdue', label: 'Quá hạn chưa nộp', color: '#d63939' },
                { key: 'approved', label: 'Đã duyệt', color: '#003B71' }
            ]
        },
        results: {
            labelKeys: ['student_code', 'student_name'],
            series: [
                { key: 'supervisor_score', label: 'Điểm GVHD', color: '#003B71' },
                { key: 'reviewer_score', label: 'Điểm GVPB', color: '#1769AA' },
                { key: 'final_score', label: 'Điểm tổng kết', color: '#2fb344' }
            ]
        }
    };

    const STATE_META = {
        ready: ['bg-success-lt text-success', 'Có dữ liệu'],
        empty: ['bg-secondary-lt text-secondary', 'Không có dữ liệu phù hợp'],
        pending_dependency: ['bg-warning-lt text-warning', 'Chờ chức năng phụ thuộc']
    };

    const buildQueryParams = (reportOverride) => {
        const params = new URLSearchParams();
        const report = reportOverride || (reportInput ? reportInput.value : 'students');
        params.set('report', report);
        if (periodSelect && periodSelect.value) {
            params.set('period_id', periodSelect.value);
        }
        if (enterpriseSelect && enterpriseSelect.value) {
            params.set('enterprise_id', enterpriseSelect.value);
        }
        return params;
    };

    const formatCell = (value, type) => {
        if (value === null || value === undefined || value === '') return '—';
        if (type === 'int') return Number(value).toLocaleString('vi-VN');
        if (type === 'decimal') return Number(value).toLocaleString('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        if (type === 'datetime') {
            const dt = new Date(String(value).replace(' ', 'T'));
            if (!Number.isNaN(dt.getTime())) {
                const pad = (n) => String(n).padStart(2, '0');
                return `${pad(dt.getDate())}/${pad(dt.getMonth() + 1)}/${dt.getFullYear()} ${pad(dt.getHours())}:${pad(dt.getMinutes())}`;
            }
        }
        return String(value);
    };

    const clearStaleContent = () => {
        if (kpiContainer) kpiContainer.innerHTML = '';
        if (chartContainer) chartContainer.innerHTML = '';
        if (chartLegend) chartLegend.innerHTML = '';
        if (tableHead) tableHead.innerHTML = '';
        if (tableBody) tableBody.innerHTML = '';
        if (notesBox) notesBox.innerHTML = '';
        if (defsList) defsList.innerHTML = '';
        contentBox?.classList.add('d-none');
    };

    const showError = (message) => {
        clearStaleContent();
        if (errorText) errorText.textContent = message || 'Không thể tải dữ liệu thống kê.';
        errorBox?.classList.remove('d-none');
        exportBtn?.classList.add('d-none');
    };

    const renderChart = (payload) => {
        if (!chartContainer || !chartLegend || !chartEmpty) return;
        chartContainer.innerHTML = '';
        chartLegend.innerHTML = '';

        const cfg = CHART_SERIES[payload.report];
        const rows = Array.isArray(payload.rows) ? payload.rows : [];
        if (!cfg || rows.length === 0) {
            chartEmpty.classList.remove('d-none');
            return;
        }

        const activeSeries = cfg.series.filter((s) => rows.some((r) => r[s.key] !== null && r[s.key] !== undefined));
        if (activeSeries.length === 0) {
            chartEmpty.classList.remove('d-none');
            return;
        }
        chartEmpty.classList.add('d-none');

        activeSeries.forEach((s) => {
            const item = document.createElement('span');
            item.className = 'd-inline-flex align-items-center gap-1';
            const swatch = document.createElement('span');
            swatch.style.cssText = `display:inline-block;width:10px;height:10px;border-radius:2px;background:${s.color};`;
            item.appendChild(swatch);
            item.appendChild(document.createTextNode(s.label));
            chartLegend.appendChild(item);
        });

        const maxBars = rows.slice(0, 10);
        let maxVal = 0;
        maxBars.forEach((row) => {
            activeSeries.forEach((s) => {
                const v = Number(row[s.key] ?? 0);
                if (!Number.isNaN(v) && v > maxVal) maxVal = v;
            });
        });
        if (maxVal <= 0) maxVal = 1;

        const svgNS = 'http://www.w3.org/2000/svg';
        const groupWidth = Math.max(76, activeSeries.length * 18 + 26);
        const padLeft = 44;
        const padRight = 16;
        const padTop = 20;
        const padBottom = 48;
        const plotHeight = 160;
        const width = Math.max(540, padLeft + padRight + maxBars.length * groupWidth);
        const height = padTop + plotHeight + padBottom;

        const svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        svg.setAttribute('width', '100%');
        svg.setAttribute('height', String(height));
        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', 'Biểu đồ ' + (payload.title || ''));

        // Trục Y và lưới ngang
        for (let step = 0; step <= 4; step++) {
            const y = padTop + plotHeight - (plotHeight * step) / 4;
            const line = document.createElementNS(svgNS, 'line');
            line.setAttribute('x1', String(padLeft));
            line.setAttribute('x2', String(width - padRight));
            line.setAttribute('y1', String(y));
            line.setAttribute('y2', String(y));
            line.setAttribute('stroke', '#e2e8f0');
            line.setAttribute('stroke-width', '1');
            svg.appendChild(line);

            const label = document.createElementNS(svgNS, 'text');
            label.setAttribute('x', String(padLeft - 6));
            label.setAttribute('y', String(y + 4));
            label.setAttribute('text-anchor', 'end');
            label.setAttribute('font-size', '11');
            label.setAttribute('fill', '#64748b');
            const tickVal = (maxVal * step) / 4;
            label.textContent = Number.isInteger(tickVal) ? String(tickVal) : tickVal.toFixed(1);
            svg.appendChild(label);
        }

        // Các nhóm cột dữ liệu
        maxBars.forEach((row, idx) => {
            const groupX = padLeft + idx * groupWidth + 10;
            const barW = Math.max(10, Math.floor((groupWidth - 22) / activeSeries.length));

            activeSeries.forEach((s, sIdx) => {
                const rawVal = row[s.key];
                if (rawVal === null || rawVal === undefined) return;
                const val = Number(rawVal);
                const barH = Math.max(2, (val / maxVal) * plotHeight);
                const x = groupX + sIdx * (barW + 2);
                const y = padTop + plotHeight - barH;

                const rect = document.createElementNS(svgNS, 'rect');
                rect.setAttribute('x', String(x));
                rect.setAttribute('y', String(y));
                rect.setAttribute('width', String(barW));
                rect.setAttribute('height', String(barH));
                rect.setAttribute('rx', '2');
                rect.setAttribute('fill', s.color);

                const titleEl = document.createElementNS(svgNS, 'title');
                titleEl.textContent = `${s.label}: ${formatCell(val, payload.report === 'results' ? 'decimal' : 'int')}`;
                rect.appendChild(titleEl);
                svg.appendChild(rect);

                if (barW >= 14) {
                    const vText = document.createElementNS(svgNS, 'text');
                    vText.setAttribute('x', String(x + barW / 2));
                    vText.setAttribute('y', String(Math.max(12, y - 4)));
                    vText.setAttribute('text-anchor', 'middle');
                    vText.setAttribute('font-size', '10');
                    vText.setAttribute('fill', '#334155');
                    vText.textContent = String(val);
                    svg.appendChild(vText);
                }
            });

            const rawLabel = cfg.labelKeys.map((k) => row[k]).find((v) => v) || ('#' + (idx + 1));
            const shortLabel = String(rawLabel).length > 14 ? String(rawLabel).slice(0, 13) + '…' : String(rawLabel);
            const xLabel = document.createElementNS(svgNS, 'text');
            xLabel.setAttribute('x', String(groupX + ((activeSeries.length * (barW + 2)) / 2)));
            xLabel.setAttribute('y', String(padTop + plotHeight + 18));
            xLabel.setAttribute('text-anchor', 'middle');
            xLabel.setAttribute('font-size', '11');
            xLabel.setAttribute('fill', '#475569');
            xLabel.textContent = shortLabel;
            svg.appendChild(xLabel);
        });

        chartContainer.appendChild(svg);
    };

    const renderDashboard = (payload) => {
        if (!payload || !payload.ok) {
            showError((payload && payload.error) || 'Không thể tải dữ liệu thống kê.');
            return;
        }
        errorBox?.classList.add('d-none');
        contentBox?.classList.remove('d-none');

        if (reportInput) reportInput.value = payload.report;
        root.dataset.currentReport = payload.report;

        document.querySelectorAll('[data-report-tab]').forEach((tab) => {
            tab.classList.toggle('active', tab.dataset.reportTab === payload.report);
            const tabParams = buildQueryParams(tab.dataset.reportTab);
            tab.href = baseUrl + '/statistics?' + tabParams.toString();
        });

        const activeParams = buildQueryParams(payload.report);
        if (exportBtn) {
            exportBtn.href = baseUrl + '/statistics/export?' + activeParams.toString();
            exportBtn.classList.remove('d-none');
        }
        if (resetBtn) {
            resetBtn.href = baseUrl + '/statistics?report=' + encodeURIComponent(payload.report);
        }

        // KPI Cards
        if (kpiContainer) {
            kpiContainer.innerHTML = '';
            const cards = SUMMARY_META[payload.report] || [];
            const summary = payload.summary || {};
            cards.forEach((c) => {
                if (!(c.key in summary)) return;
                const val = summary[c.key];
                const col = document.createElement('div');
                col.className = 'col-6 col-md-4 col-xl';
                col.innerHTML = `
                    <div class="card card-sm border-0 shadow-sm">
                        <div class="card-body">
                            <div class="d-flex align-items-center gap-3">
                                <span class="avatar bg-${c.color}-lt text-${c.color}">
                                    <i class="ti ${c.icon} fs-2"></i>
                                </span>
                                <div>
                                    <div class="subheader"></div>
                                    <div class="h2 mb-0"></div>
                                </div>
                            </div>
                        </div>
                    </div>`;
                col.querySelector('.subheader').textContent = c.label;
                col.querySelector('.h2').textContent = val === null ? '—' : Number(val).toLocaleString('vi-VN');
                kpiContainer.appendChild(col);
            });
        }

        if (chartTitle) chartTitle.textContent = 'Biểu đồ: ' + (payload.title || '');
        if (tableTitle) tableTitle.textContent = payload.title || '';
        if (generatedAt) generatedAt.textContent = payload.generated_at ? 'Cập nhật lúc: ' + formatCell(payload.generated_at, 'datetime') : '';

        if (stateBadge) {
            const [cls, txt] = STATE_META[payload.state] || ['bg-secondary-lt text-secondary', payload.state];
            stateBadge.className = 'badge ' + cls;
            stateBadge.textContent = txt;
        }

        // Bảng dữ liệu
        const cols = Array.isArray(payload.columns) ? payload.columns : [];
        const defs = payload.definitions || {};
        if (tableHead) {
            tableHead.innerHTML = '';
            cols.forEach((col) => {
                const th = document.createElement('th');
                th.textContent = col.label || col.key;
                if (defs[col.key]) th.title = defs[col.key];
                tableHead.appendChild(th);
            });
        }

        if (tableBody) {
            tableBody.innerHTML = '';
            const rows = Array.isArray(payload.rows) ? payload.rows : [];
            if (rows.length === 0) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = Math.max(1, cols.length);
                td.className = 'text-center text-secondary py-4';
                td.textContent = payload.state === 'pending_dependency'
                    ? 'Chưa có dữ liệu do chức năng phụ thuộc chưa sẵn sàng.'
                    : 'Không có dữ liệu phù hợp bộ lọc.';
                tr.appendChild(td);
                tableBody.appendChild(tr);
            } else {
                rows.forEach((row) => {
                    const tr = document.createElement('tr');
                    cols.forEach((col) => {
                        const td = document.createElement('td');
                        td.textContent = formatCell(row[col.key], col.type || 'text');
                        tr.appendChild(td);
                    });
                    tableBody.appendChild(tr);
                });
            }
        }

        // Ghi chú
        if (notesBox) {
            notesBox.innerHTML = '';
            const notes = Array.isArray(payload.notes) ? payload.notes : [];
            notesBox.classList.toggle('d-none', notes.length === 0);
            notes.forEach((note) => {
                const div = document.createElement('div');
                div.innerHTML = '<i class="ti ti-info-circle me-1"></i>';
                div.appendChild(document.createTextNode(String(note)));
                notesBox.appendChild(div);
            });
        }

        // Định nghĩa chỉ số
        if (defsCard && defsList) {
            defsList.innerHTML = '';
            const entries = Object.entries(defs);
            defsCard.classList.toggle('d-none', entries.length === 0);
            const labelMap = Object.fromEntries(cols.map((c) => [c.key, c.label]));
            entries.forEach(([k, v]) => {
                const dt = document.createElement('dt');
                dt.className = 'col-sm-3 text-dark';
                dt.textContent = labelMap[k] || k;
                const dd = document.createElement('dd');
                dd.className = 'col-sm-9 text-secondary';
                dd.textContent = String(v);
                defsList.appendChild(dt);
                defsList.appendChild(dd);
            });
        }

        renderChart(payload);
    };

    // Giữ vị trí cuộn: khóa chiều cao vùng thống kê trong lúc tải để trang không co lại và nhảy lên đầu.
    const jumpTo = (y) => window.scrollTo({ top: Math.max(0, y), left: 0, behavior: 'instant' });
    // Chỉ hiển thị kết quả của lần tải mới nhất: đổi tab/bộ lọc liên tiếp sẽ hủy request cũ,
    // tránh phản hồi đến muộn ghi đè dữ liệu của bộ lọc đang chọn.
    let activeLoad = null;
    const loadStatistics = async (reportOverride, { push = false, y = null } = {}) => {
        activeLoad?.abort();
        const controller = new AbortController();
        activeLoad = controller;
        const params = buildQueryParams(reportOverride);
        const queryString = params.toString();
        const keepY = Number.isFinite(y) ? y : window.scrollY;
        if (root) root.style.minHeight = root.offsetHeight + 'px';

        loadingBox?.classList.remove('d-none');
        errorBox?.classList.add('d-none');
        clearStaleContent();

        if (window.history && window.history.replaceState) {
            const nextUrl = baseUrl + '/statistics?' + queryString;
            if (push && nextUrl !== location.pathname + location.search) {
                window.PageNav?.patchState({ y: Math.round(window.scrollY) });
                window.history.pushState({ y: Math.round(keepY) }, '', nextUrl);
            } else {
                window.history.replaceState({ ...(window.history.state || {}), y: Math.round(keepY) }, '', nextUrl);
            }
        }

        try {
            const response = await fetch(baseUrl + '/statistics/data?' + queryString, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal
            });
            const payload = await response.json().catch(() => null);
            if (controller !== activeLoad) return;
            if (!response.ok || !payload || !payload.ok) {
                showError((payload && payload.error) || `Không thể tải dữ liệu thống kê (HTTP ${response.status}).`);
                return;
            }
            renderDashboard(payload);
        } catch (err) {
            if (controller !== activeLoad) return;
            showError('Lỗi kết nối khi tải dữ liệu thống kê. Vui lòng thử lại.');
        } finally {
            // Lần tải mới hơn đang chạy sẽ tự dọn trạng thái chờ và vị trí cuộn.
            if (controller === activeLoad) {
                activeLoad = null;
                loadingBox?.classList.add('d-none');
                if (root) root.style.minHeight = '';
                jumpTo(keepY);
                window.PageNav?.fitInView(document.getElementById('stats-report-tabs'), root || undefined);
            }
        }
    };

    // Back/Forward giữa các tab báo cáo: tải lại báo cáo theo URL, khôi phục vị trí cuộn của mục lịch sử.
    window.addEventListener('popstate', (event) => {
        const params = new URLSearchParams(location.search);
        if (periodSelect) periodSelect.value = params.get('period_id') || '';
        if (enterpriseSelect) enterpriseSelect.value = params.get('enterprise_id') || '';
        loadStatistics(params.get('report') || 'students', { y: event.state && event.state.y });
    });

    if (form) {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            loadStatistics();
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', (event) => {
            event.preventDefault();
            if (periodSelect) periodSelect.value = '';
            if (enterpriseSelect) enterpriseSelect.value = '';
            loadStatistics();
        });
    }

    document.querySelectorAll('[data-report-tab]').forEach((tab) => {
        tab.addEventListener('click', (event) => {
            event.preventDefault();
            loadStatistics(tab.dataset.reportTab, { push: true });
        });
    });

    if (retryBtn) {
        retryBtn.addEventListener('click', () => loadStatistics());
    }

    if (exportBtn) {
        exportBtn.addEventListener('click', async (event) => {
            event.preventDefault();
            const url = exportBtn.href;
            try {
                const response = await fetch(url, { credentials: 'same-origin' });
                if (!response.ok) {
                    const msg = await response.text();
                    if (errorText) errorText.textContent = msg || `Xuất Excel thất bại (HTTP ${response.status}).`;
                    errorBox?.classList.remove('d-none');
                    return;
                }
                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition') || '';
                const match = /filename="([^"]+)"/.exec(disposition);
                const filename = match ? match[1] : 'thong-ke.xlsx';
                const blobUrl = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = blobUrl;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(blobUrl);
            } catch (err) {
                if (errorText) errorText.textContent = 'Không thể xuất tệp Excel do lỗi kết nối.';
                errorBox?.classList.remove('d-none');
            }
        });
    }

    if (INITIAL_DATA && INITIAL_DATA.report) {
        renderChart({ ...INITIAL_DATA, ok: true });
    }
})();
</script>

<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
