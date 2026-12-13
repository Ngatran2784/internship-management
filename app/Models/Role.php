<?php

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Role Model - Thao tác với bảng `roles`
 */
class Role
{
    public const LABELS = [
        'admin' => 'Quản trị viên',
        'department_head' => 'Trưởng bộ môn',
        'lecturer' => 'Giảng viên',
        'enterprise' => 'Đại diện doanh nghiệp',
        'student' => 'Sinh viên',
    ];

    /**
     * Lấy toàn bộ danh sách vai trò hệ thống (sắp theo id tăng dần)
     */
    public static function all(): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->query('SELECT * FROM `roles` ORDER BY `id` ASC');

        // Hệ thống dùng đúng 5 vai trò; vai trò cũ còn trong CSDL (ví dụ training_dept) không được gán/hiển thị.
        // Tên hiển thị lấy từ LABELS để giao diện luôn thống nhất, kể cả khi CSDL ghi tên khác.
        $roles = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $role) {
            if (self::isValid((string)$role['name'])) {
                $role['display_name'] = self::LABELS[$role['name']];
                $roles[] = $role;
            }
        }

        return $roles;
    }

    public static function isValid(string $name): bool
    {
        return array_key_exists($name, self::LABELS);
    }

    /** Nhãn hiển thị của vai trò hợp lệ; mã không hợp lệ trả về null (không lộ mã kỹ thuật ra giao diện). */
    public static function label(string $name): ?string
    {
        return self::LABELS[$name] ?? null;
    }

    /** @return string[] Mã các vai trò hợp lệ */
    public static function validNames(): array
    {
        return array_keys(self::LABELS);
    }

    /**
     * Tìm vai trò theo tên định danh (ví dụ: 'admin', 'student')
     */
    public static function findByName(string $name): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM `roles` WHERE `name` = :name LIMIT 1');
        $stmt->execute(['name' => $name]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false || !self::isValid((string)$row['name']) ? null : $row;
    }
}
