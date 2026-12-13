<?php

namespace App\Models;

use App\Core\Database;
use InvalidArgumentException;
use PDO;

/**
 * User Model - Thao tác với bảng `users` và liên kết `user_roles`
 *
 * Mọi truy vấn đều dùng PDO Prepared Statement.
 * Lưu ý: Database dùng EMULATE_PREPARES = false nên MỖI tên tham số
 * chỉ được xuất hiện 1 lần trong câu SQL (vì vậy dùng :username và :email riêng).
 */
class User
{
    /**
     * Tìm người dùng theo ID (trả về cả cột password đã hash để Controller đối soát nếu cần)
     */
    public static function findById(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM `users` WHERE `id` = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Tìm người dùng theo Username hoặc Email (phục vụ đăng nhập)
     */
    public static function findByUsernameOrEmail(string $identifier): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT * FROM `users` WHERE `username` = :username OR `email` = :email LIMIT 1'
        );
        $stmt->execute(['username' => $identifier, 'email' => $identifier]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Lấy danh sách TÊN vai trò của một người dùng, ví dụ ['admin', 'lecturer']
     */
    public static function getRoles(int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT r.`name`
               FROM `roles` r
         INNER JOIN `user_roles` ur ON ur.`role_id` = r.`id`
              WHERE ur.`user_id` = :user_id
           ORDER BY r.`id` ASC'
        );
        $stmt->execute(['user_id' => $userId]);

        // Bỏ qua vai trò không thuộc 5 vai trò hợp lệ (ví dụ training_dept còn sót trong CSDL).
        return array_values(array_filter($stmt->fetchAll(PDO::FETCH_COLUMN), [Role::class, 'isValid']));
    }

    /**
     * Tạo mới người dùng, mật khẩu được băm bằng Bcrypt.
     *
     * @param array $data username, email, password, full_name (bắt buộc); phone, status (tùy chọn)
     * @return int ID người dùng vừa tạo
     * @throws InvalidArgumentException khi thiếu dữ liệu bắt buộc
     * @throws \PDOException khi trùng username/email (ràng buộc UNIQUE)
     */
    public static function create(array $data): int
    {
        foreach (['username', 'email', 'password', 'full_name'] as $field) {
            if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
                throw new InvalidArgumentException("Thiếu trường bắt buộc: {$field}");
            }
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO `users` (`username`, `email`, `password`, `full_name`, `phone`, `status`)
             VALUES (:username, :email, :password, :full_name, :phone, :status)'
        );
        $stmt->execute([
            'username'  => trim((string)$data['username']),
            'email'     => trim((string)$data['email']),
            'password'  => password_hash((string)$data['password'], PASSWORD_BCRYPT),
            'full_name' => trim((string)$data['full_name']),
            'phone'     => isset($data['phone']) && $data['phone'] !== '' ? (string)$data['phone'] : null,
            'status'    => (int)($data['status'] ?? 1),
        ]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * Danh sách người dùng kèm vai trò (KHÔNG trả về cột password).
     * Mỗi user có `roles` (mảng tên vai trò) và `roles_list` (chuỗi, ví dụ "lecturer, department_head").
     *
     * @param string|null $role    chỉ lấy người có vai trò này (tên, ví dụ 'student')
     * @param string|null $keyword tìm theo username, email hoặc họ tên
     * @param int|null    $status  lọc theo trạng thái: 1 = hoạt động, 0 = bị khóa, null = tất cả
     */
    public static function all(?string $role = null, ?string $keyword = null, ?int $status = null): array
    {
        return self::fetchUsers($role, $keyword, $status, null, 0);
    }

    /**
     * Danh sách phân trang phía máy chủ, kết hợp tìm kiếm, bộ lọc vai trò và trạng thái.
     *
     * @return array{rows:array<int,array<string,mixed>>, total:int, page:int, per_page:int, pages:int}
     */
    public static function paginate(?string $role, ?string $keyword, ?int $status, int $page, int $perPage): array
    {
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 20;
        $total   = self::countUsers($role, $keyword, $status);
        $pages   = max(1, (int)ceil($total / $perPage));
        $page    = min(max(1, $page), $pages);
        $rows    = $total > 0 ? self::fetchUsers($role, $keyword, $status, $perPage, ($page - 1) * $perPage) : [];

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages];
    }

    /** @return array{0:string,1:array<string,mixed>}|null null khi vai trò lọc không hợp lệ */
    private static function filterClause(?string $role, ?string $keyword, ?int $status): ?array
    {
        $where  = [];
        $params = [];

        if ($role !== null && $role !== '') {
            // Bộ lọc chỉ nhận 5 vai trò hợp lệ; mã khác (ví dụ vai trò cũ) không khớp tài khoản nào.
            if (!Role::isValid($role)) {
                return null;
            }
            $where[] = 'EXISTS (SELECT 1 FROM `user_roles` ur2
                                INNER JOIN `roles` r2 ON r2.`id` = ur2.`role_id`
                                WHERE ur2.`user_id` = u.`id` AND r2.`name` = :role)';
            $params['role'] = $role;
        }

        if ($keyword !== null && trim($keyword) !== '') {
            $like = '%' . addcslashes(trim($keyword), '\\%_') . '%';
            $where[] = '(u.`username` LIKE :kw_username OR u.`email` LIKE :kw_email OR u.`full_name` LIKE :kw_name)';
            $params['kw_username'] = $like;
            $params['kw_email']    = $like;
            $params['kw_name']     = $like;
        }

        if ($status === 0 || $status === 1) {
            $where[] = 'u.`status` = :status_filter';
            $params['status_filter'] = $status;
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    private static function countUsers(?string $role, ?string $keyword, ?int $status): int
    {
        $clause = self::filterClause($role, $keyword, $status);
        if ($clause === null) {
            return 0;
        }
        $stmt = Database::getConnection()->prepare('SELECT COUNT(*) FROM `users` u' . $clause[0]);
        $stmt->execute($clause[1]);
        return (int)$stmt->fetchColumn();
    }

    private static function fetchUsers(?string $role, ?string $keyword, ?int $status, ?int $limit, int $offset): array
    {
        $pdo    = Database::getConnection();
        $clause = self::filterClause($role, $keyword, $status);
        if ($clause === null) {
            return [];
        }
        [$whereSql, $params] = $clause;

        $sql = 'SELECT u.`id`, u.`username`, u.`email`, u.`full_name`, u.`phone`, u.`status`, u.`created_at`
                  FROM `users` u' . $whereSql . ' ORDER BY u.`id` ASC'
             . ($limit !== null ? ' LIMIT ' . (int)$limit . ' OFFSET ' . max(0, $offset) : '');

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($users === []) {
            return [];
        }

        // Có bộ lọc hoặc phân trang thì chỉ tải vai trò của các tài khoản vừa lấy.
        $restrict = $whereSql !== '' || $limit !== null;
        $userIds  = $restrict ? array_map(static fn(array $u): int => (int)$u['id'], $users) : [];
        $roleStmt = $pdo->prepare(
            'SELECT ur.`user_id`, r.`name`
               FROM `user_roles` ur
         INNER JOIN `roles` r ON r.`id` = ur.`role_id`'
            . ($userIds ? ' WHERE ur.`user_id` IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')' : '')
            . ' ORDER BY r.`id` ASC'
        );
        $roleStmt->execute($userIds);
        $rolesByUser = [];
        foreach ($roleStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            // Vai trò không thuộc 5 vai trò hợp lệ không được coi là vai trò đang hoạt động.
            if (Role::isValid((string)$row['name'])) {
                $rolesByUser[(int)$row['user_id']][] = $row['name'];
            }
        }

        foreach ($users as &$user) {
            $user['roles']          = $rolesByUser[(int)$user['id']] ?? [];
            $user['roles_list']     = implode(', ', $user['roles']);
            $user['has_valid_role'] = $user['roles'] !== [];
        }
        unset($user);

        return $users;
    }

    /**
     * Số liệu tài khoản toàn hệ thống (không theo bộ lọc), dùng chung cho Dashboard và trang quản lý.
     *
     * - total / active / locked: theo cột `users.status`, mỗi tài khoản đếm đúng một lần.
     * - no_valid_role: tài khoản không có liên kết với vai trò nào trong 5 vai trò hợp lệ.
     * - multi_role: tài khoản có từ hai vai trò hợp lệ trở lên.
     * Tổng số tài khoản KHÔNG bằng tổng số tài khoản theo từng vai trò vì một tài khoản có thể kiêm nhiệm.
     *
     * @return array{total:int, active:int, locked:int, no_valid_role:int, multi_role:int}
     */
    public static function statusCounts(): array
    {
        $pdo = Database::getConnection();
        $row = $pdo->query(
            'SELECT COUNT(*) AS total, COALESCE(SUM(`status` = 1), 0) AS active FROM `users`'
        )->fetch(PDO::FETCH_ASSOC);
        $total = (int)$row['total'];
        $active = (int)$row['active'];

        $names = Role::validNames();
        $in = implode(',', array_fill(0, count($names), '?'));
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS with_role, COALESCE(SUM(c > 1), 0) AS multi FROM (
                SELECT ur.`user_id`, COUNT(DISTINCT r.`id`) AS c
                  FROM `user_roles` ur
            INNER JOIN `roles` r ON r.`id` = ur.`role_id` AND r.`name` IN ($in)
            INNER JOIN `users` u ON u.`id` = ur.`user_id`
              GROUP BY ur.`user_id`
             ) t"
        );
        $stmt->execute($names);
        $roleRow = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'total'         => $total,
            'active'        => $active,
            'locked'        => $total - $active,
            'no_valid_role' => $total - (int)$roleRow['with_role'],
            'multi_role'    => (int)$roleRow['multi'],
        ];
    }
    /**
     * Số tài khoản (không trùng) theo từng vai trò bằng một truy vấn; vai trò chưa có tài khoản trả 0.
     *
     * @param string[] $roleNames
     * @return array<string,int>
     */
    public static function countsByRoles(array $roleNames): array
    {
        $roleNames = array_values(array_filter($roleNames, [Role::class, 'isValid']));
        $counts = array_fill_keys($roleNames, 0);
        if ($roleNames === []) {
            return $counts;
        }
        $stmt = Database::getConnection()->prepare(
            'SELECT r.`name`, COUNT(DISTINCT ur.`user_id`) AS total
               FROM `roles` r
         INNER JOIN `user_roles` ur ON ur.`role_id` = r.`id`
              WHERE r.`name` IN (' . implode(',', array_fill(0, count($roleNames), '?')) . ')
           GROUP BY r.`name`'
        );
        $stmt->execute(array_values($roleNames));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[$row['name']] = (int)$row['total'];
        }

        return $counts;
    }

    /**
     * Gán lại toàn bộ vai trò cho người dùng (thay thế tập vai trò cũ bằng tập mới)
     *
     * @param int[] $roleIds
     */
    public static function assignRoles(int $userId, array $roleIds): void
    {
        $pdo = Database::getConnection();
        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));
        if ($roleIds !== []) {
            // Lớp bảo vệ ở tầng model: chỉ chấp nhận ID thuộc 5 vai trò hợp lệ.
            $validIds = array_map(static fn(array $r): int => (int)$r['id'], Role::all());
            if (array_diff($roleIds, $validIds) !== []) {
                throw new InvalidArgumentException('Vai trò không hợp lệ.');
            }
        }

        $ownTransaction = !$pdo->inTransaction();

        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $delete = $pdo->prepare('DELETE FROM `user_roles` WHERE `user_id` = :user_id');
            $delete->execute(['user_id' => $userId]);

            $insert = $pdo->prepare(
                'INSERT INTO `user_roles` (`user_id`, `role_id`) VALUES (:user_id, :role_id)'
            );
            foreach (array_unique(array_map('intval', $roleIds)) as $roleId) {
                $insert->execute(['user_id' => $userId, 'role_id' => $roleId]);
            }

            if ($ownTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cập nhật hồ sơ cá nhân (họ tên, số điện thoại)
     */
    public static function updateProfile(int $id, array $data): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE `users` SET `full_name` = :full_name, `phone` = :phone WHERE `id` = :id'
        );

        return $stmt->execute([
            'full_name' => (string)$data['full_name'],
            'phone'     => ($data['phone'] ?? '') !== '' ? (string)$data['phone'] : null,
            'id'        => $id,
        ]);
    }

    /**
     * Cập nhật đường dẫn ảnh đại diện cho người dùng
     *
     * @param int $id ID người dùng
     * @param string|null $avatarPath Đường dẫn tương đối từ thư mục web (ví dụ: uploads/avatars/xxx.jpg) hoặc null khi xóa
     * @return bool
     */
    public static function updateAvatar(int $id, ?string $avatarPath): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE `users` SET `avatar_path` = :avatar_path WHERE `id` = :id'
        );

        return $stmt->execute([
            'avatar_path' => $avatarPath,
            'id'          => $id,
        ]);
    }

    /**
     * Kiểm tra username đã tồn tại chưa (không phân biệt hoa thường, giống ràng buộc UNIQUE).
     *
     * @param int|null $excludeId bỏ qua user này (dùng khi sửa chính user đó)
     */
    public static function existsUsername(string $username, ?int $excludeId = null): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT 1 FROM `users` WHERE `username` = :username AND `id` <> :exclude_id LIMIT 1'
        );
        $stmt->execute(['username' => trim($username), 'exclude_id' => $excludeId ?? 0]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Kiểm tra email đã tồn tại chưa
     *
     * @param int|null $excludeId bỏ qua user này (dùng khi sửa chính user đó)
     */
    public static function existsEmail(string $email, ?int $excludeId = null): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT 1 FROM `users` WHERE `email` = :email AND `id` <> :exclude_id LIMIT 1'
        );
        $stmt->execute(['email' => trim($email), 'exclude_id' => $excludeId ?? 0]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Cập nhật thông tin tài khoản: full_name, email, phone (bắt buộc);
     * `password` (không rỗng thì đổi mật khẩu, rỗng thì giữ nguyên); `status` (0/1, tùy chọn).
     * Username không được đổi.
     *
     * @throws InvalidArgumentException khi thiếu full_name/email hoặc status không hợp lệ
     * @throws \PDOException khi email trùng người khác (ràng buộc UNIQUE)
     */
    public static function update(int $id, array $data): bool
    {
        foreach (['full_name', 'email'] as $field) {
            if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
                throw new InvalidArgumentException("Thiếu trường bắt buộc: {$field}");
            }
        }

        $sets   = ['`full_name` = :full_name', '`email` = :email', '`phone` = :phone'];
        $params = [
            'full_name' => trim((string)$data['full_name']),
            'email'     => trim((string)$data['email']),
            'phone'     => ($data['phone'] ?? '') !== '' ? (string)$data['phone'] : null,
            'id'        => $id,
        ];

        if (isset($data['password']) && $data['password'] !== '') {
            $sets[] = '`password` = :password';
            $params['password'] = password_hash((string)$data['password'], PASSWORD_BCRYPT);
        }

        if (isset($data['status'])) {
            $status = (int)$data['status'];
            if ($status !== 0 && $status !== 1) {
                throw new InvalidArgumentException('Trạng thái chỉ được là 0 (khóa) hoặc 1 (hoạt động).');
            }
            $sets[] = '`status` = :status';
            $params['status'] = $status;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE `users` SET ' . implode(', ', $sets) . ' WHERE `id` = :id');

        return $stmt->execute($params);
    }

    /**
     * Khóa (0) hoặc mở khóa (1) tài khoản
     *
     * @throws InvalidArgumentException khi status không phải 0 hoặc 1
     */
    public static function updateStatus(int $id, int $status): bool
    {
        if ($status !== 0 && $status !== 1) {
            throw new InvalidArgumentException('Trạng thái chỉ được là 0 (khóa) hoặc 1 (hoạt động).');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE `users` SET `status` = :status WHERE `id` = :id');

        return $stmt->execute(['status' => $status, 'id' => $id]);
    }

    /**
     * Tạo người dùng và gán vai trò trong cùng một transaction (lỗi giữa chừng thì hoàn tác toàn bộ)
     *
     * @param int[] $roleIds
     * @return int ID người dùng vừa tạo
     */
    public static function createWithRoles(array $data, array $roleIds): int
    {
        $pdo = Database::getConnection();
        $ownTransaction = !$pdo->inTransaction();

        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $id = self::create($data);
            if ($roleIds) {
                self::assignRoles($id, $roleIds);
            }

            if ($ownTransaction) {
                $pdo->commit();
            }

            return $id;
        } catch (\Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
