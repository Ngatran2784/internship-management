<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use DateTimeImmutable;
use PDOException;

final class AdminSystemController extends Controller
{
    public function audit(): void
    {
        AuthController::requireRole('admin');
        $filters = [];
        foreach (['q', 'actor', 'action', 'from', 'to'] as $key) {
            $filters[$key] = is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
        }
        $errors = [];
        foreach (['from', 'to'] as $key) {
            $value = $filters[$key];
            if ($value !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
                || (DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null)?->format('Y-m-d') !== $value)) {
                $errors[] = 'Ngày lọc không hợp lệ.';
                break;
            }
        }
        if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) {
            $errors[] = 'Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.';
        }
        $data = ['rows' => [], 'pages' => 1, 'page' => 1];
        if (!$errors) {
            try {
                $size = SystemSetting::all()['audit_page_size'];
                $limit = in_array($size, SystemSetting::PAGE_SIZES, true) ? (int)$size : 25;
                $data = AuditLog::page($filters, filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1, $limit);
            } catch (PDOException $e) {
                error_log('Audit log read failed.');
                http_response_code(503);
                $errors[] = 'Chưa thể đọc nhật ký. Hãy kiểm tra cấu trúc cơ sở dữ liệu.';
            }
        } else {
            http_response_code(422);
        }
        $this->render('admin/audit', $data + compact('filters', 'errors'));
    }

    public function settings(): void
    {
        AuthController::requireRole('admin');
        $this->render('admin/settings', [
            'values' => SystemSetting::all(),
            'errors' => [],
            'success' => AuthController::pullFlash('system_settings_success'),
        ]);
    }

    public function updateSettings(): void
    {
        AuthController::requireRole('admin');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            return;
        }
        $values = [];
        foreach (array_keys(SystemSetting::DEFAULTS) as $key) {
            $values[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
        }
        $errors = [];
        if ($values['site_name'] === '' || !mb_check_encoding($values['site_name'], 'UTF-8')
            || mb_strlen($values['site_name'], 'UTF-8') > 100
            || preg_match('/[\x00-\x1F\x7F]/', $values['site_name'])) {
            $errors[] = 'Tên hiển thị phải có từ 1 đến 100 ký tự và nằm trên một dòng.';
        }
        if (!in_array($values['audit_page_size'], SystemSetting::PAGE_SIZES, true)) {
            $errors[] = 'Chọn số dòng nhật ký hợp lệ.';
        }
        if ($errors) {
            http_response_code(422);
        } else {
            try {
                SystemSetting::save($values);
            } catch (PDOException $e) {
                error_log('System settings write failed.');
                http_response_code(503);
                $errors[] = 'Chưa lưu được cấu hình. Hãy kiểm tra cấu trúc cơ sở dữ liệu.';
            }
        }
        AuditLog::admin('settings', 'system_settings', null, !$errors);
        if ($errors) {
            $this->render('admin/settings', compact('values', 'errors') + ['success' => null]);
            return;
        }
        AuthController::setFlash('system_settings_success', 'Đã lưu cấu hình hệ thống.');
        AuthController::go('/admin/settings');
    }
}
