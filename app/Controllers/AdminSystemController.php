<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use DateTimeImmutable;
use PDOException;

/**
 * Nhật ký hệ thống và Cấu hình hệ thống. Chỉ vai trò admin.
 *
 * GET  /admin/audit-logs        Danh sách, thống kê, bộ lọc, phân trang nhật ký.
 * GET  /admin/settings          Form cấu hình.
 * POST /admin/settings          Lưu cấu hình (CSRF).
 * POST /admin/settings/reset    Khôi phục mặc định (CSRF).
 */
final class AdminSystemController extends Controller
{
    private const FILTER_KEYS = ['q', 'actor', 'role', 'action', 'result', 'from', 'to'];

    public function audit(): void
    {
        AuthController::requireRole('admin');
        $filters = [];
        foreach (self::FILTER_KEYS as $key) {
            $filters[$key] = is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
        }
        $errors = $this->validateFilters($filters);
        $data = ['rows' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'limit' => 25];
        $summary = null;
        $status = $errors ? 422 : 200;
        try {
            $summary = AuditLog::summary();
            if (!$errors) {
                $limit = SystemSetting::int('audit_page_size');
                $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
                $data = AuditLog::page($filters, $page, $limit);
            }
        } catch (PDOException $e) {
            error_log('Audit log read failed: ' . $e->getMessage());
            $status = 503;
            $errors[] = self::databaseMessage($e, 'nhật ký');
        }
        http_response_code($status);
        $this->render('admin/audit', $data + compact('filters', 'errors', 'summary'));
    }

    public function settings(): void
    {
        AuthController::requireRole('admin');
        $errors = [];
        try {
            $values = SystemSetting::all();
        } catch (PDOException $e) {
            http_response_code(503);
            $values = SystemSetting::DEFAULTS;
            $errors['_'] = self::databaseMessage($e, 'cấu hình');
        }
        $this->render('admin/settings', [
            'values' => $values,
            'errors' => $errors,
            'success' => AuthController::pullFlash('system_settings_success'),
            'tableReady' => self::settingsTableReady(),
        ]);
    }

    public function updateSettings(): void
    {
        AuthController::requireRole('admin');
        if (!AuthController::verifyCsrf()) {
            AuditLog::admin('settings', 'system_settings', null, false, 'Từ chối lưu cấu hình: CSRF không hợp lệ.');
            http_response_code(403);
            echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
            return;
        }
        [$values, $errors] = SystemSetting::validate($_POST);
        unset($values['__errors']);
        $changed = [];
        if ($errors) {
            http_response_code(422);
        } else {
            try {
                $changed = SystemSetting::save($values);
            } catch (PDOException $e) {
                error_log('System settings write failed: ' . $e->getMessage());
                http_response_code(503);
                $errors['_'] = self::databaseMessage($e, 'cấu hình');
            }
        }
        $labels = array_map(static fn(string $k): string => SystemSetting::SCHEMA[$k]['label'], $errors ? array_keys(array_diff_key($errors, ['_' => 1])) : $changed);
        AuditLog::admin('settings', 'system_settings', null, !$errors, $errors
            ? 'Lưu cấu hình không thành công' . ($labels ? ': ' . implode(', ', $labels) : '') . '.'
            : ($labels ? 'Thay đổi: ' . implode(', ', $labels) . '.' : 'Lưu cấu hình, không có giá trị thay đổi.'));
        if ($errors) {
            $this->render('admin/settings', compact('values', 'errors') + ['success' => null, 'tableReady' => self::settingsTableReady()]);
            return;
        }
        AuthController::setFlash('system_settings_success', $changed
            ? 'Đã lưu cấu hình hệ thống (' . count($changed) . ' mục thay đổi).' : 'Đã lưu cấu hình. Không có mục nào thay đổi.');
        AuthController::go('/admin/settings');
    }

    public function resetSettings(): void
    {
        AuthController::requireRole('admin');
        if (!AuthController::verifyCsrf()) {
            AuditLog::admin('settings_reset', 'system_settings', null, false, 'Từ chối khôi phục: CSRF không hợp lệ.');
            http_response_code(403);
            echo 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
            return;
        }
        try {
            $changed = SystemSetting::reset();
        } catch (PDOException $e) {
            error_log('System settings reset failed: ' . $e->getMessage());
            AuditLog::admin('settings_reset', 'system_settings', null, false, 'Khôi phục mặc định không thành công.');
            http_response_code(503);
            $this->render('admin/settings', [
                'values' => SystemSetting::DEFAULTS, 'errors' => ['_' => self::databaseMessage($e, 'cấu hình')],
                'success' => null, 'tableReady' => false,
            ]);
            return;
        }
        AuditLog::admin('settings_reset', 'system_settings', null, true, $changed
            ? 'Khôi phục mặc định: ' . implode(', ', array_map(static fn(string $k): string => SystemSetting::SCHEMA[$k]['label'], $changed)) . '.'
            : 'Khôi phục mặc định, các giá trị đã là mặc định.');
        AuthController::setFlash('system_settings_success', 'Đã khôi phục cấu hình mặc định.');
        AuthController::go('/admin/settings');
    }

    /** @return list<string> */
    private function validateFilters(array &$filters): array
    {
        $errors = [];
        foreach (['q' => 100, 'actor' => 50] as $key => $max) {
            if (!mb_check_encoding($filters[$key], 'UTF-8') || mb_strlen($filters[$key]) > $max) {
                $errors[] = 'Từ khóa tìm kiếm tối đa ' . $max . ' ký tự.';
                $filters[$key] = '';
            }
        }
        $allowed = [
            'role' => array_keys(AuditLog::ROLE_LABELS),
            'action' => array_keys(AuditLog::ACTIONS),
            'result' => ['success', 'failure'],
        ];
        foreach ($allowed as $key => $options) {
            if ($filters[$key] !== '' && !in_array($filters[$key], $options, true)) {
                $errors[] = 'Giá trị bộ lọc không hợp lệ.';
                $filters[$key] = '';
            }
        }
        foreach (['from', 'to'] as $key) {
            $value = $filters[$key];
            if ($value !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
                || (DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null)?->format('Y-m-d') !== $value)) {
                $errors[] = 'Ngày lọc không hợp lệ (định dạng năm-tháng-ngày).';
                $filters[$key] = '';
            }
        }
        if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) {
            $errors[] = 'Từ ngày phải trước hoặc bằng Đến ngày.';
        }
        return array_values(array_unique($errors));
    }

    private static function databaseMessage(PDOException $e, string $subject): string
    {
        return match ($e->getCode()) {
            '42S02' => "Chưa thể đọc $subject: thiếu bảng trong cơ sở dữ liệu. Chạy database/migrations/upgrade_admin_audit_security.sql.",
            '42S22' => "Chưa thể đọc $subject: bảng thiếu cột mới. Chạy database/migrations/upgrade_admin_audit_security.sql.",
            default => "Không truy cập được dữ liệu $subject (mã lỗi " . preg_replace('/[^A-Z0-9]/', '', (string)$e->getCode()) . ').',
        };
    }

    private static function settingsTableReady(): bool
    {
        try {
            \App\Core\Database::getConnection()->query('SELECT 1 FROM system_settings LIMIT 1');
            return true;
        } catch (PDOException) {
            return false;
        }
    }
}
