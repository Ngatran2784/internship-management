<?php
declare(strict_types=1);

namespace App\Models;

use DomainException;
use PDO;
use PDOException;

/**
 * Hồ sơ doanh nghiệp và liên kết tài khoản đại diện.
 *
 * Quy tắc:
 * - Mã doanh nghiệp và mã số thuế (nếu có) là duy nhất.
 * - Không xóa cứng. Ngừng hợp tác bằng setStatus($id, 'inactive'): vị trí và lịch sử
 *   tiếp nhận vẫn giữ nguyên, nhưng không mở thêm vị trí hay tiếp nhận mới.
 * - Đại diện phải là tài khoản đang hoạt động có vai trò `enterprise`.
 *   Mỗi tài khoản đại diện tối đa một doanh nghiệp đang hoạt động.
 *
 * Lỗi nghiệp vụ ném DomainException với thông điệp tiếng Việt hiển thị được.
 */
final class Enterprise
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_INACTIVE];

    private const FIELDS = [
        'code' => 50, 'name' => 255, 'tax_code' => 20, 'industry' => 150, 'address' => 255,
        'website' => 255, 'contact_email' => 100, 'contact_phone' => 20, 'description' => 65535,
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Chuẩn hóa và kiểm tra dữ liệu hồ sơ. Trả về [dữ liệu sạch, lỗi theo trường].
     *
     * @return array{0: array<string, string|null>, 1: array<string, string>}
     */
    public function validate(array $input, ?int $currentId = null): array
    {
        $data = [];
        $errors = [];
        foreach (self::FIELDS as $field => $max) {
            $value = $input[$field] ?? null;
            if ($value !== null && !is_scalar($value)) {
                $errors[$field] = 'Giá trị không hợp lệ.';
                continue;
            }
            $value = trim((string)$value);
            if (mb_strlen($value) > $max) {
                $errors[$field] = "Tối đa {$max} ký tự.";
            }
            $data[$field] = $value === '' ? null : $value;
        }

        if ($data['code'] === null) {
            $errors['code'] = 'Mã doanh nghiệp là bắt buộc.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]+$/', $data['code'])) {
            $errors['code'] = 'Mã chỉ gồm chữ, số, dấu chấm, gạch ngang, gạch dưới.';
        } else {
            $data['code'] = strtoupper($data['code']);
        }
        if ($data['name'] === null) {
            $errors['name'] = 'Tên doanh nghiệp là bắt buộc.';
        }
        if ($data['tax_code'] !== null && !preg_match('/^\d{10}(-\d{3})?$/', $data['tax_code'])) {
            $errors['tax_code'] = 'Mã số thuế gồm 10 chữ số hoặc 10 chữ số kèm -XXX.';
        }
        if ($data['contact_email'] !== null && !filter_var($data['contact_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['contact_email'] = 'Email không hợp lệ.';
        }
        if ($data['website'] !== null && !preg_match('~^https?://[^\s]+$~i', $data['website'])) {
            $errors['website'] = 'Website phải bắt đầu bằng http:// hoặc https://.';
        }
        if ($data['contact_phone'] !== null && !preg_match('/^[0-9+().\s-]{8,20}$/', $data['contact_phone'])) {
            $errors['contact_phone'] = 'Số điện thoại không hợp lệ.';
        }

        if (!isset($errors['code']) && $this->exists('code', $data['code'], $currentId)) {
            $errors['code'] = 'Mã doanh nghiệp đã tồn tại.';
        }
        if ($data['tax_code'] !== null && !isset($errors['tax_code'])
            && $this->exists('tax_code', $data['tax_code'], $currentId)) {
            $errors['tax_code'] = 'Mã số thuế đã được dùng cho doanh nghiệp khác.';
        }

        return [$data, $errors];
    }

    /** Tạo hồ sơ. Ném DomainException kèm lỗi đầu tiên nếu dữ liệu sai. */
    public function create(array $input, ?int $actorId): int
    {
        [$data, $errors] = $this->validate($input);
        $this->failOn($errors);
        $columns = array_keys($data);
        $sql = 'INSERT INTO enterprises (' . implode(', ', $columns) . ', status, created_by) VALUES ('
            . implode(', ', array_fill(0, count($columns), '?')) . ", 'active', ?)";
        $this->write($sql, [...array_values($data), $actorId]);

        return (int)$this->pdo->lastInsertId();
    }

    public function update(int $id, array $input): void
    {
        if ($this->find($id) === null) {
            throw new DomainException('Không tìm thấy doanh nghiệp.');
        }
        [$data, $errors] = $this->validate($input, $id);
        $this->failOn($errors);
        $sets = implode(', ', array_map(static fn(string $c): string => "$c = ?", array_keys($data)));
        $this->write("UPDATE enterprises SET $sets WHERE id = ?", [...array_values($data), $id]);
    }

    /** Ngừng/khôi phục hợp tác. Không ảnh hưởng vị trí và lịch sử tiếp nhận. */
    public function setStatus(int $id, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new DomainException('Trạng thái doanh nghiệp không hợp lệ.');
        }
        if ($this->find($id) === null) {
            throw new DomainException('Không tìm thấy doanh nghiệp.');
        }
        $this->write('UPDATE enterprises SET status = ? WHERE id = ?', [$status, $id]);
    }

    public function find(int $id): ?array
    {
        return $this->rows('SELECT * FROM enterprises WHERE id = ?', [$id])[0] ?? null;
    }

    /**
     * Danh sách doanh nghiệp kèm số vị trí và đại diện đang hoạt động.
     * Bộ lọc: status ('active'|'inactive'), keyword (mã/tên/MST), ids (int[] giới hạn phạm vi).
     */
    public function list(array $filters = []): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (isset($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $where[] = 'e.status = ?';
            $params[] = $filters['status'];
        }
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $where[] = '(e.code LIKE ? OR e.name LIKE ? OR e.tax_code LIKE ?)';
            $like = '%' . addcslashes($keyword, '%_\\') . '%';
            array_push($params, $like, $like, $like);
        }
        if (array_key_exists('ids', $filters)) {
            $ids = array_values(array_filter(array_map('intval', (array)$filters['ids']), static fn(int $v): bool => $v > 0));
            if ($ids === []) {
                return [];
            }
            $where[] = 'e.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        return $this->rows(
            "SELECT e.*,
                    (SELECT COUNT(*) FROM internship_positions p WHERE p.enterprise_id = e.id) AS position_count,
                    (SELECT COUNT(*) FROM enterprise_representatives r
                      WHERE r.enterprise_id = e.id AND r.status = 'active') AS active_representative_count
             FROM enterprises e WHERE " . implode(' AND ', $where) . ' ORDER BY e.name, e.id',
            $params
        );
    }

    /**
     * Gắn tài khoản đại diện. Kích hoạt lại liên kết cũ nếu đã từng có.
     * Ném DomainException nếu tài khoản không hợp lệ hoặc đang đại diện doanh nghiệp khác.
     */
    public function addRepresentative(int $enterpriseId, int $userId, ?string $jobTitle = null, bool $isPrimary = false): void
    {
        $enterprise = $this->find($enterpriseId);
        if ($enterprise === null) {
            throw new DomainException('Không tìm thấy doanh nghiệp.');
        }
        if ($enterprise['status'] !== self::STATUS_ACTIVE) {
            throw new DomainException('Doanh nghiệp đã ngừng hợp tác.');
        }
        $account = $this->rows(
            "SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id
             JOIN roles r ON r.id = ur.role_id AND r.name = 'enterprise'
             WHERE u.id = ? AND u.status = 1",
            [$userId]
        );
        if ($account === []) {
            throw new DomainException('Tài khoản đại diện phải đang hoạt động và có vai trò Đại diện doanh nghiệp.');
        }
        $jobTitle = $jobTitle !== null ? mb_substr(trim($jobTitle), 0, 150) : null;

        $jobTitle = $jobTitle !== '' ? $jobTitle : null;
        $other = array_diff($this->enterpriseIdsForUser($userId), [$enterpriseId]);
        if ($other !== []) {
            throw new DomainException('Tài khoản này đang đại diện một doanh nghiệp khác.');
        }

        try {
            $existing = $this->rows(
                'SELECT id, status FROM enterprise_representatives WHERE enterprise_id = ? AND user_id = ?',
                [$enterpriseId, $userId]
            )[0] ?? null;
            if ($existing === null) {
                $this->write(
                    "INSERT INTO enterprise_representatives (enterprise_id, user_id, job_title, is_primary, status)
                     VALUES (?, ?, ?, ?, 'active')",
                    [$enterpriseId, $userId, $jobTitle, $isPrimary ? 1 : 0]
                );
            } else {
                $restart = $existing['status'] !== self::STATUS_ACTIVE;
                $this->write(
                    "UPDATE enterprise_representatives SET job_title = ?, is_primary = ?, status = 'active', ended_at = NULL"
                    . ($restart ? ', started_at = NOW()' : '') . ' WHERE id = ?',
                    [$jobTitle, $isPrimary ? 1 : 0, (int)$existing['id']]
                );
            }
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new DomainException('Tài khoản này đang đại diện một doanh nghiệp khác.');
            }
            throw $exception;
        }
    }

    /** Kết thúc liên kết đại diện, giữ lại bản ghi lịch sử. */
    public function endRepresentative(int $enterpriseId, int $userId): void
    {
        $this->write(
            "UPDATE enterprise_representatives SET status = 'inactive', ended_at = NOW(), is_primary = 0
             WHERE enterprise_id = ? AND user_id = ? AND status = 'active'",
            [$enterpriseId, $userId]
        );
    }

    /** Đại diện của doanh nghiệp (mặc định chỉ đang hoạt động). */
    public function representatives(int $enterpriseId, bool $includeInactive = false): array
    {
        return $this->rows(
            'SELECT r.id, r.enterprise_id, r.user_id, r.job_title, r.is_primary, r.status, r.started_at, r.ended_at,
                    u.username, u.full_name, u.email, u.phone
             FROM enterprise_representatives r JOIN users u ON u.id = r.user_id
             WHERE r.enterprise_id = ?' . ($includeInactive ? '' : " AND r.status = 'active'")
            . ' ORDER BY r.is_primary DESC, u.full_name',
            [$enterpriseId]
        );
    }

    /**
     * ID doanh nghiệp mà tài khoản đang đại diện (liên kết active).
     * Dùng để giới hạn phạm vi dữ liệu của vai trò enterprise. Trả về [] nếu chưa liên kết.
     *
     * @return int[]
     */
    public function enterpriseIdsForUser(int $userId): array
    {
        return array_map('intval', array_column($this->rows(
            "SELECT enterprise_id FROM enterprise_representatives WHERE user_id = ? AND status = 'active'",
            [$userId]
        ), 'enterprise_id'));
    }

    public function isRepresentative(int $enterpriseId, int $userId): bool
    {
        return in_array($enterpriseId, $this->enterpriseIdsForUser($userId), true);
    }

    private function exists(string $column, string $value, ?int $excludeId): bool
    {
        $sql = "SELECT 1 FROM enterprises WHERE $column = ?" . ($excludeId ? ' AND id <> ?' : '');
        return $this->rows($sql, $excludeId ? [$value, $excludeId] : [$value]) !== [];
    }

    private function failOn(array $errors): void
    {
        if ($errors !== []) {
            throw new DomainException((string)reset($errors));
        }
    }

    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function write(string $sql, array $params): void
    {
        $this->pdo->prepare($sql)->execute($params);
    }
}
