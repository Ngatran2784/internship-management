<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOException;

/**
 * Cấu hình hệ thống. Mỗi khóa trong SCHEMA đều có nơi sử dụng thực tế:
 * - system_name: tiêu đề tab trình duyệt và tiêu đề trang đăng nhập.
 * - site_name: tên hiển thị trên sidebar.
 * - audit_page_size: số dòng mỗi trang Nhật ký hệ thống.
 * - session_timeout_minutes: đăng xuất khi không thao tác quá thời gian này (AuthController::check).
 * - login_max_attempts, login_lock_minutes: khóa tạm thời sau nhiều lần đăng nhập sai (LoginThrottle).
 * - audit_business_events: ghi nhật ký nghiệp vụ (duyệt đề tài, phân công). Nhật ký bảo mật luôn bật.
 */
final class SystemSetting
{
    public const SCHEMA = [
        'system_name' => ['default' => 'HỆ THỐNG QUẢN LÝ THỰC TẬP VÀ ĐỒ ÁN', 'type' => 'text', 'max' => 150,
            'label' => 'Tên hệ thống'],
        'site_name' => ['default' => 'QUẢN LÝ THỰC TẬP & ĐỒ ÁN', 'type' => 'text', 'max' => 100,
            'label' => 'Tên hiển thị trên sidebar'],
        'audit_page_size' => ['default' => '25', 'type' => 'choice', 'options' => ['10', '25', '50', '100'],
            'label' => 'Số dòng mỗi trang nhật ký'],
        'session_timeout_minutes' => ['default' => '120', 'type' => 'int', 'min' => 5, 'max' => 480,
            'label' => 'Thời gian hết hạn phiên (phút)'],
        'login_max_attempts' => ['default' => '5', 'type' => 'int', 'min' => 3, 'max' => 10,
            'label' => 'Số lần đăng nhập sai tối đa'],
        'login_lock_minutes' => ['default' => '15', 'type' => 'int', 'min' => 1, 'max' => 60,
            'label' => 'Thời gian khóa tạm thời (phút)'],
        'audit_business_events' => ['default' => '1', 'type' => 'choice', 'options' => ['0', '1'],
            'label' => 'Ghi nhật ký nghiệp vụ'],
        'reviewer_default_quota' => ['default' => '5', 'type' => 'int', 'min' => 0, 'max' => 50,
            'label' => 'Chỉ tiêu phản biện mặc định mỗi giảng viên (khi đợt chưa đặt riêng)'],
    ];

    /** Giữ tương thích với mã cũ dùng DEFAULTS/PAGE_SIZES. */
    public const DEFAULTS = [
        'system_name' => 'HỆ THỐNG QUẢN LÝ THỰC TẬP VÀ ĐỒ ÁN',
        'site_name' => 'QUẢN LÝ THỰC TẬP & ĐỒ ÁN',
        'audit_page_size' => '25',
        'session_timeout_minutes' => '120',
        'login_max_attempts' => '5',
        'login_lock_minutes' => '15',
        'audit_business_events' => '1',
        'reviewer_default_quota' => '5',
    ];
    public const PAGE_SIZES = ['10', '25', '50', '100'];

    private static ?array $cache = null;

    /**
     * Giá trị hiện hành (đã lưu, bỏ giá trị không hợp lệ, còn lại lấy mặc định).
     * Khi bảng chưa được tạo (42S02) dùng mặc định để trang đăng nhập vẫn hoạt động.
     */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            $saved = Database::getConnection()->query('SELECT setting_key, setting_value FROM system_settings')
                ->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S02') {
                throw $e;
            }
            $saved = [];
        }
        $values = self::DEFAULTS;
        foreach (array_intersect_key($saved, self::SCHEMA) as $key => $value) {
            [$clean] = self::validate([$key => (string)$value] + self::DEFAULTS);
            if (!isset($clean['__errors'][$key])) {
                $values[$key] = $clean[$key];
            }
        }
        return self::$cache = $values;
    }

    public static function int(string $key): int
    {
        return (int)self::all()[$key];
    }

    /**
     * Kiểm tra toàn bộ giá trị gửi lên. Trả về [giá trị sạch, lỗi theo khóa].
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function validate(array $input): array
    {
        $values = [];
        $errors = [];
        foreach (self::SCHEMA as $key => $rule) {
            $raw = $input[$key] ?? null;
            $value = is_string($raw) ? trim($raw) : '';
            $values[$key] = $value;
            if ($rule['type'] === 'text') {
                if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $rule['max']
                    || preg_match('/[\x00-\x1F\x7F<>]/u', $value)) {
                    $errors[$key] = "{$rule['label']} phải có từ 1 đến {$rule['max']} ký tự, nằm trên một dòng và không chứa dấu < >.";
                }
            } elseif ($rule['type'] === 'int') {
                if (!preg_match('/^\d{1,4}$/D', $value) || (int)$value < $rule['min'] || (int)$value > $rule['max']) {
                    $errors[$key] = "{$rule['label']} phải là số nguyên từ {$rule['min']} đến {$rule['max']}.";
                } else {
                    $values[$key] = (string)(int)$value;
                }
            } elseif (!in_array($value, $rule['options'], true)) {
                $errors[$key] = "Chọn giá trị hợp lệ cho {$rule['label']}.";
            }
        }
        $values['__errors'] = $errors;
        return [$values, $errors];
    }

    /** Lưu các khóa trong SCHEMA trong một giao dịch. Trả về danh sách khóa đã đổi giá trị. */
    public static function save(array $values): array
    {
        $before = self::all();
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $statement = $db->prepare(
                'INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            foreach (array_keys(self::SCHEMA) as $key) {
                $statement->execute([$key, (string)$values[$key]]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        self::$cache = null;
        return array_keys(array_filter(self::SCHEMA, static fn(array $r, string $k): bool =>
            (string)$before[$k] !== (string)$values[$k], ARRAY_FILTER_USE_BOTH));
    }

    /** Khôi phục mặc định cho mọi khóa trong SCHEMA. */
    public static function reset(): array
    {
        return self::save(self::DEFAULTS);
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }
}
