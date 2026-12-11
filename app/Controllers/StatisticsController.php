<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Enterprise;
use App\Services\StatisticsAccessException;
use App\Services\StatisticsFilterException;
use App\Services\StatisticsService;
use App\Services\XlsxWriter;
use DateTimeImmutable;
use Throwable;

/**
 * Thống kê và xuất Excel.
 *
 * GET /statistics           Trang xem (Tabler tối thiểu). ?report=&period_id=&enterprise_id=
 * GET /statistics/data      JSON cho Dashboard. Cùng tham số.
 * GET /statistics/export    Tệp .xlsx. Cùng tham số, cùng phạm vi với dữ liệu xem.
 *
 * Mã lỗi: 403 sai vai trò/ngoài phạm vi, 404 báo cáo không tồn tại, 422 bộ lọc sai.
 * Chỉ đọc dữ liệu nên không cần CSRF; mọi kiểm tra quyền nằm ở backend.
 */
final class StatisticsController extends Controller
{
    public const ROLES = ['admin', 'department_head', 'lecturer', 'enterprise'];

    public function index(): void
    {
        AuthController::requireRole(...self::ROLES);
        $scope = $this->scope();
        $available = StatisticsService::reportsFor($scope['roles']);
        $report = is_string($_GET['report'] ?? null) ? $_GET['report'] : ($available[0] ?? 'students');
        $service = $this->service();
        $data = null;
        $error = null;
        $status = 200;
        try {
            $report = $this->reportKey($available[0] ?? 'students');
            [$service, $filters] = $this->prepare($report, $scope, $service);
            $data = $service->run($report, $filters, $scope);
        } catch (StatisticsAccessException $exception) {
            $status = 403;
            $error = $exception->getMessage();
        } catch (StatisticsFilterException $exception) {
            $status = 422;
            $error = $exception->getMessage();
        } catch (ReportNotFound) {
            $status = 404;
            $error = 'Báo cáo không tồn tại.';
        }
        http_response_code($status);
        $this->render('statistics/index', [
            'reports' => array_intersect_key(StatisticsService::REPORTS, array_flip($available)),
            'report' => $report,
            'data' => $data,
            'error' => $error,
            'options' => $service->filterOptions($scope),
            'query' => [
                'period_id' => is_string($_GET['period_id'] ?? null) ? $_GET['period_id'] : '',
                'enterprise_id' => is_string($_GET['enterprise_id'] ?? null) ? $_GET['enterprise_id'] : '',
            ],
        ]);
    }

    public function data(): void
    {
        AuthController::requireRole(...self::ROLES);
        $scope = $this->scope();
        $available = StatisticsService::reportsFor($scope['roles']);
        try {
            $report = $this->reportKey($available[0] ?? 'students');
            [$service, $filters] = $this->prepare($report, $scope);
            $this->json(200, ['ok' => true] + $service->run($report, $filters, $scope));
        } catch (StatisticsAccessException $exception) {
            $this->json(403, ['ok' => false, 'error' => $exception->getMessage()]);
        } catch (StatisticsFilterException $exception) {
            $this->json(422, ['ok' => false, 'error' => $exception->getMessage()]);
        } catch (ReportNotFound) {
            $this->json(404, ['ok' => false, 'error' => 'Báo cáo không tồn tại.']);
        }
    }

    public function export(): void
    {
        AuthController::requireRole(...self::ROLES);
        $scope = $this->scope();
        try {
            $report = $this->reportKey(null);
            [$service, $filters] = $this->prepare($report, $scope);
            $data = $service->run($report, $filters, $scope);
        } catch (StatisticsAccessException $exception) {
            $this->plain(403, $exception->getMessage());
            return;
        } catch (StatisticsFilterException $exception) {
            $this->plain(422, $exception->getMessage());
            return;
        } catch (ReportNotFound) {
            $this->plain(404, 'Báo cáo không tồn tại.');
            return;
        }

        $binary = self::workbook($data)->toString();
        // Tên tệp không dấu, đọc được: loại báo cáo + mã đợt (nếu lọc) + thời điểm xuất. Nội dung luôn là XLSX thật (ZIP OOXML).
        $slugs = ['students' => 'sinh-vien', 'topics' => 'de-tai', 'positions' => 'vi-tri-doanh-nghiep',
            'submissions' => 'nop-bao-cao', 'results' => 'ket-qua-danh-gia'];
        $name = 'thong-ke-' . ($slugs[$report] ?? $report)
            . ($filters['period'] ? '-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$filters['period']['code']) : '-tat-ca-dot')
            . '-' . date('Ymd-His') . '.xlsx';
        http_response_code(200);
        header('Content-Type: ' . XlsxWriter::MIME);
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo $binary;
    }

    /**
     * Dựng tệp Excel từ kết quả StatisticsService::run().
     * Sheet 1: tiêu đề, bộ lọc, ngày xuất, bảng dữ liệu (hoặc dòng "không có dữ liệu"), tổng, ghi chú.
     * Sheet 2: định nghĩa chỉ số.
     */
    public static function workbook(array $data): XlsxWriter
    {
        $rows = [];
        $rows[] = ['cells' => [$data['title']], 'style' => 'title'];
        $rows[] = ['cells' => ['Đợt', $data['filters']['period']
            ? $data['filters']['period']['code'] . ' - ' . $data['filters']['period']['name'] : 'Tất cả các đợt']];
        $rows[] = ['cells' => ['Doanh nghiệp', $data['filters']['enterprise']
            ? $data['filters']['enterprise']['code'] . ' - ' . $data['filters']['enterprise']['name'] : 'Tất cả trong phạm vi']];
        $rows[] = ['cells' => ['Thời điểm xuất', new DateTimeImmutable($data['generated_at'])]];
        $rows[] = ['cells' => ['Tình trạng', self::stateLabel($data['state'])]];
        $rows[] = ['cells' => []];
        $rows[] = ['cells' => array_column($data['columns'], 'label'), 'style' => 'header'];
        foreach ($data['rows'] as $row) {
            $cells = [];
            foreach ($data['columns'] as $column) {
                $cells[] = self::cellValue($row[$column['key']] ?? null, $column['type']);
            }
            $rows[] = ['cells' => $cells];
        }
        if ($data['rows'] === []) {
            $rows[] = ['cells' => [$data['state'] === StatisticsService::STATE_PENDING
                ? 'Chưa có dữ liệu do chức năng phụ thuộc chưa sẵn sàng.'
                : 'Không có dữ liệu phù hợp bộ lọc.']];
        } elseif ($data['summary'] !== []) {
            $cells = [];
            foreach ($data['columns'] as $i => $column) {
                $cells[] = $i === 0 ? 'Tổng' : (array_key_exists($column['key'], $data['summary'])
                    ? self::cellValue($data['summary'][$column['key']], $column['type']) : null);
            }
            if (array_filter(array_slice($cells, 1), static fn($v): bool => $v !== null) !== []) {
                $rows[] = ['cells' => $cells, 'style' => 'bold'];
            }
        }
        foreach ($data['notes'] as $note) {
            $rows[] = ['cells' => []];
            $rows[] = ['cells' => ['Ghi chú', $note]];
        }
        $widths = array_map(static fn(array $c): float => $c['type'] === 'text' ? 28.0 : 16.0, $data['columns']);
        $widths[0] = max($widths[0], 18.0);

        $writer = new XlsxWriter();
        $writer->addSheet('Báo cáo', $rows, $widths);
        $definitions = [['cells' => ['Chỉ số', 'Định nghĩa'], 'style' => 'header']];
        $labels = array_column($data['columns'], 'label', 'key');
        foreach ($data['definitions'] as $key => $text) {
            $definitions[] = ['cells' => [$labels[$key] ?? $key, $text]];
        }
        $writer->addSheet('Định nghĩa', $definitions, [28, 110]);
        return $writer;
    }

    private static function cellValue(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }
        return match ($type) {
            'int' => (int)$value,
            'decimal' => ['decimal' => (float)$value],
            'date', 'datetime' => new DateTimeImmutable((string)$value),
            default => (string)$value,
        };
    }

    private static function stateLabel(string $state): string
    {
        return match ($state) {
            StatisticsService::STATE_READY => 'Có dữ liệu',
            StatisticsService::STATE_EMPTY => 'Không có dữ liệu phù hợp',
            default => 'Chờ chức năng phụ thuộc',
        };
    }

    /** @return array{0: StatisticsService, 1: array} */
    private function prepare(string $report, array $scope, ?StatisticsService $service = null): array
    {
        if (!isset(StatisticsService::REPORTS[$report])) {
            throw new ReportNotFound();
        }
        if (!in_array($report, StatisticsService::reportsFor($scope['roles']), true)) {
            throw new StatisticsAccessException('Bạn không có quyền xem báo cáo này.');
        }
        $service ??= $this->service();
        $query = array_map(static fn($v) => is_string($v) ? $v : '#', $_GET);
        return [$service, $service->normalizeFilters($report, $query, $scope)];
    }

    private function reportKey(?string $default): string
    {
        $raw = $_GET['report'] ?? $default;
        if (!is_string($raw) || !isset(StatisticsService::REPORTS[$raw])) {
            throw new ReportNotFound();
        }
        return $raw;
    }

    /** Phạm vi dữ liệu dựng từ phiên. Không đọc từ tham số người dùng gửi lên. */
    private function scope(): array
    {
        $roles = array_values(array_intersect(self::ROLES, AuthController::roles()));
        $userId = (int)AuthController::id();
        $enterpriseIds = [];
        if (in_array('enterprise', $roles, true)) {
            try {
                $enterpriseIds = (new Enterprise(Database::getConnection()))->enterpriseIdsForUser($userId);
            } catch (Throwable) {
                $enterpriseIds = []; // CSDL chưa có bảng doanh nghiệp: chỉ còn phạm vi đề tài cũ.
            }
        }
        return [
            'all' => array_intersect(['admin', 'department_head'], $roles) !== [],
            'roles' => $roles,
            'user_id' => $userId,
            'enterprise_ids' => $enterpriseIds,
        ];
    }

    private function service(): StatisticsService
    {
        return new StatisticsService(Database::getConnection());
    }

    private function json(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    private function plain(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
    }
}

/** Báo cáo không tồn tại (HTTP 404), dùng nội bộ trong controller. */
final class ReportNotFound extends \RuntimeException
{
}
