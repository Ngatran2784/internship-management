<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOException;

final class SystemSetting
{
    public const DEFAULTS = [
        'site_name' => 'QUẢN LÝ THỰC TẬP & ĐỒ ÁN',
        'audit_page_size' => '25',
    ];
    public const PAGE_SIZES = ['10', '25', '50', '100'];

    public static function all(): array
    {
        try {
            $saved = Database::getConnection()->query('SELECT setting_key, setting_value FROM system_settings')
                ->fetchAll(PDO::FETCH_KEY_PAIR);
            return array_replace(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS));
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') {
                return self::DEFAULTS;
            }
            throw $e;
        }
    }

    public static function save(array $values): void
    {
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $statement = $db->prepare(
                'INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
                $statement->execute([$key, $value]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
