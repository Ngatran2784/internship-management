<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DomainException;
use PDO;
use Throwable;

/**
 * Bộ tiêu chí (Rubric) theo đợt và loại phiếu: supervisor (GVHD), reviewer (GVPB), enterprise (doanh nghiệp).
 *
 * Quy tắc:
 *  - Mỗi (đợt, loại phiếu) có tối đa MỘT bộ đang áp dụng (active).
 *  - Chỉ kích hoạt khi tổng trọng số đúng 100% và tổng điểm tối đa theo trọng số không vượt thang của bộ.
 *  - Bộ đã có phiếu chấm thì KHÔNG sửa tiêu chí (bảo toàn điểm lịch sử); muốn thay đổi thì tạo phiên bản mới
 *    (sao chép), sửa bản mới rồi kích hoạt — phiếu cũ vẫn trỏ tới bộ cũ và giữ trọng số đã chụp lại.
 */
final class Rubric
{
    public const STATUS_LABELS = ['draft' => 'Nháp', 'active' => 'Đang áp dụng', 'archived' => 'Lưu trữ'];

    public static function forPeriod(int $periodId): array
    {
        $s = Database::getConnection()->prepare(
            "SELECT r.*, (SELECT COALESCE(SUM(c.weight), 0) FROM rubric_criteria c WHERE c.rubric_id = r.id) AS total_weight,
                    (SELECT COUNT(*) FROM rubric_criteria c WHERE c.rubric_id = r.id) AS criteria_count,
                    (SELECT COUNT(*) FROM rubric_evaluations e WHERE e.rubric_id = r.id) AS used
             FROM rubrics r WHERE r.period_id = ? ORDER BY FIELD(r.form_type, 'supervisor', 'reviewer', 'enterprise'), r.status = 'active' DESC, r.id DESC"
        );
        $s->execute([$periodId]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        $pdo = Database::getConnection();
        $s = $pdo->prepare('SELECT r.*, (SELECT COUNT(*) FROM rubric_evaluations e WHERE e.rubric_id = r.id) AS used FROM rubrics r WHERE r.id = ?');
        $s->execute([$id]);
        $rubric = $s->fetch(PDO::FETCH_ASSOC);
        if (!$rubric) {
            return null;
        }
        $c = $pdo->prepare('SELECT * FROM rubric_criteria WHERE rubric_id = ? ORDER BY sort_order, id');
        $c->execute([$id]);
        $rubric['criteria'] = $c->fetchAll(PDO::FETCH_ASSOC);
        return $rubric;
    }

    public static function create(int $periodId, string $type, string $name, string $maxScore, int $actor): int
    {
        if (!isset(RubricEvaluation::FORM_TYPES[$type])) {
            throw new DomainException('Loại phiếu không hợp lệ.');
        }
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new DomainException('Tên bộ tiêu chí bắt buộc, tối đa 255 ký tự.');
        }
        $max = self::number($maxScore, 'Thang điểm', 0.01, 100);
        $pdo = Database::getConnection();
        $period = $pdo->prepare('SELECT type FROM internship_periods WHERE id = ?');
        $period->execute([$periodId]);
        $periodType = $period->fetchColumn();
        if ($periodType === false) {
            throw new DomainException('Đợt không tồn tại.');
        }
        if ($type === 'enterprise' && $periodType !== 'internship') {
            throw new DomainException('Phiếu đánh giá của doanh nghiệp chỉ áp dụng cho đợt thực tập.');
        }
        $pdo->prepare("INSERT INTO rubrics (period_id, form_type, name, max_score, status, created_by) VALUES (?, ?, ?, ?, 'draft', ?)")
            ->execute([$periodId, $type, $name, $max, $actor]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * Ghi đè toàn bộ tiêu chí của bộ CHƯA được dùng để chấm. $rows: [['code','title','description','weight','max_score'], ...].
     * Cho phép lưu khi tổng chưa đủ 100% (đang soạn); kích hoạt mới bắt buộc 100%.
     */
    public static function saveCriteria(int $rubricId, string $name, string $description, array $rows): void
    {
        $pdo = Database::getConnection();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $rubric = self::lockEditable($pdo, $rubricId);
            $name = trim($name);
            if ($name === '' || mb_strlen($name) > 255) {
                throw new DomainException('Tên bộ tiêu chí bắt buộc, tối đa 255 ký tự.');
            }
            $clean = [];
            foreach ($rows as $i => $row) {
                $title = trim((string)($row['title'] ?? ''));
                $weight = trim((string)($row['weight'] ?? ''));
                if ($title === '' && $weight === '') {
                    continue;
                }
                $line = count($clean) + 1;
                if ($title === '' || mb_strlen($title) > 255) {
                    throw new DomainException("Tiêu chí $line: tên bắt buộc, tối đa 255 ký tự.");
                }
                $clean[] = [
                    'code' => mb_substr(trim((string)($row['code'] ?? '')), 0, 30) ?: 'TC' . $line,
                    'title' => $title,
                    'description' => trim((string)($row['description'] ?? '')) ?: null,
                    'weight' => self::number($weight, "Tiêu chí $line: trọng số", 0.01, 100),
                    'max_score' => self::number((string)($row['max_score'] ?? '10'), "Tiêu chí $line: điểm tối đa", 0.01, 100),
                ];
            }
            if (!$clean) {
                throw new DomainException('Bộ tiêu chí cần ít nhất một tiêu chí.');
            }
            if ($rubric['status'] === 'active') {
                RubricEvaluation::assertWeights($clean, $rubric['max_score']);
            }
            $pdo->prepare('UPDATE rubrics SET name = ?, description = ? WHERE id = ?')->execute([$name, trim($description) ?: null, $rubricId]);
            $pdo->prepare('DELETE FROM rubric_criteria WHERE rubric_id = ?')->execute([$rubricId]);
            $insert = $pdo->prepare('INSERT INTO rubric_criteria (rubric_id, code, title, description, weight, max_score, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($clean as $i => $c) {
                $insert->execute([$rubricId, $c['code'], $c['title'], $c['description'], $c['weight'], $c['max_score'], $i + 1]);
            }
            if ($own) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Kích hoạt: kiểm tra 100%, chuyển bộ đang áp dụng cùng (đợt, loại) sang lưu trữ. */
    public static function activate(int $rubricId): void
    {
        $pdo = Database::getConnection();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $s = $pdo->prepare('SELECT * FROM rubrics WHERE id = ? FOR UPDATE');
            $s->execute([$rubricId]);
            $rubric = $s->fetch(PDO::FETCH_ASSOC);
            if (!$rubric) {
                throw new DomainException('Bộ tiêu chí không tồn tại.');
            }
            $c = $pdo->prepare('SELECT weight, max_score FROM rubric_criteria WHERE rubric_id = ?');
            $c->execute([$rubricId]);
            $criteria = $c->fetchAll(PDO::FETCH_ASSOC);
            if (!$criteria) {
                throw new DomainException('Bộ tiêu chí chưa có tiêu chí nào.');
            }
            RubricEvaluation::assertWeights($criteria, $rubric['max_score']);
            $pdo->prepare("UPDATE rubrics SET status = 'archived' WHERE period_id = ? AND form_type = ? AND status = 'active' AND id <> ?")
                ->execute([$rubric['period_id'], $rubric['form_type'], $rubricId]);
            $pdo->prepare("UPDATE rubrics SET status = 'active' WHERE id = ?")->execute([$rubricId]);
            if ($own) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function archive(int $rubricId): void
    {
        $s = Database::getConnection()->prepare("UPDATE rubrics SET status = 'archived' WHERE id = ? AND status <> 'archived'");
        $s->execute([$rubricId]);
        if ($s->rowCount() !== 1) {
            throw new DomainException('Bộ tiêu chí không tồn tại hoặc đã lưu trữ.');
        }
    }

    /** Tạo phiên bản mới (nháp) sao chép tiêu chí, dùng khi bộ cũ đã có phiếu chấm. */
    public static function duplicate(int $rubricId, int $actor): int
    {
        $pdo = Database::getConnection();
        $source = self::find($rubricId);
        if (!$source) {
            throw new DomainException('Bộ tiêu chí không tồn tại.');
        }
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $pdo->prepare("INSERT INTO rubrics (period_id, form_type, name, description, max_score, status, created_by) VALUES (?, ?, ?, ?, ?, 'draft', ?)")
                ->execute([$source['period_id'], $source['form_type'], mb_substr($source['name'] . ' (bản mới)', 0, 255), $source['description'], $source['max_score'], $actor]);
            $id = (int)$pdo->lastInsertId();
            $insert = $pdo->prepare('INSERT INTO rubric_criteria (rubric_id, code, title, description, weight, max_score, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($source['criteria'] as $c) {
                $insert->execute([$id, $c['code'], $c['title'], $c['description'], $c['weight'], $c['max_score'], $c['sort_order']]);
            }
            if ($own) {
                $pdo->commit();
            }
            return $id;
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function lockEditable(PDO $pdo, int $rubricId): array
    {
        $s = $pdo->prepare('SELECT * FROM rubrics WHERE id = ? FOR UPDATE');
        $s->execute([$rubricId]);
        $rubric = $s->fetch(PDO::FETCH_ASSOC);
        if (!$rubric) {
            throw new DomainException('Bộ tiêu chí không tồn tại.');
        }
        $used = $pdo->prepare('SELECT COUNT(*) FROM rubric_evaluations WHERE rubric_id = ?');
        $used->execute([$rubricId]);
        if ((int)$used->fetchColumn() > 0) {
            throw new DomainException('Bộ tiêu chí đã được dùng để chấm điểm nên không sửa được. Hãy tạo phiên bản mới.');
        }
        if ($rubric['status'] === 'archived') {
            throw new DomainException('Bộ tiêu chí đã lưu trữ.');
        }
        return $rubric;
    }

    /** Số dương tối đa 2 chữ số thập phân trong [min, max], trả chuỗi chuẩn "12.50". */
    private static function number(string $raw, string $label, float $min, float $max): string
    {
        $raw = str_replace(',', '.', trim($raw));
        if (!preg_match('/\A[0-9]{1,3}(\.[0-9]{1,2})?\z/', $raw) || (float)$raw < $min || (float)$raw > $max) {
            throw new DomainException("$label phải là số từ $min đến $max, tối đa hai chữ số thập phân.");
        }
        return number_format((float)$raw, 2, '.', '');
    }
}
