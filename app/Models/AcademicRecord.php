<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\EligibilityEvaluator;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Dữ liệu học tập chính thức của sinh viên (tín chỉ tích lũy, GPA, trạng thái, học phần đã hoàn thành).
 * Chỉ Quản trị viên cập nhật (nhập tay hoặc Excel). Sinh viên chỉ xem; không có đường nào để sinh viên sửa.
 */
final class AcademicRecord
{
    /** Tiêu đề cột Excel (chấp nhận không dấu). */
    public const COLUMNS = ['Mã sinh viên', 'Ngành', 'Khóa', 'Lớp', 'Số tín chỉ tích lũy', 'GPA', 'Trạng thái học tập', 'Học phần đã hoàn thành'];

    public static function find(int $studentId): ?array
    {
        $s = Database::getConnection()->prepare('SELECT * FROM student_academic_records WHERE student_id = ?');
        $s->execute([$studentId]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        return $row ? self::decode($row) : null;
    }

    /** Sinh viên kèm bản ghi học tập (nếu có), lọc theo từ khóa, ngành, khóa, lớp, trạng thái dữ liệu. */
    public static function listing(array $filters = []): array
    {
        $where = ["EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.name = 'student')"];
        $params = [];
        if (($filters['keyword'] ?? '') !== '') {
            $where[] = '(u.username LIKE ? OR u.full_name LIKE ?)';
            $like = '%' . addcslashes($filters['keyword'], '%_\\') . '%';
            array_push($params, $like, $like);
        }
        foreach (['major' => 'a.major', 'cohort' => 'a.cohort', 'class' => 'a.class_name'] as $key => $column) {
            if (($filters[$key] ?? '') !== '') {
                $where[] = "$column = ?";
                $params[] = $filters[$key];
            }
        }
        if (($filters['data'] ?? '') === 'missing') {
            $where[] = 'a.student_id IS NULL';
        } elseif (($filters['data'] ?? '') === 'present') {
            $where[] = 'a.student_id IS NOT NULL';
        }
        $s = Database::getConnection()->prepare('SELECT u.id, u.username, u.full_name, u.status, a.student_id AS has_record, a.major, a.cohort,
                a.class_name, a.credits_earned, a.gpa, a.academic_status, a.completed_courses, a.source, a.updated_at
            FROM users u LEFT JOIN student_academic_records a ON a.student_id = u.id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY u.username, u.id');
        $s->execute($params);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @throws InvalidArgumentException */
    public static function validate(array $d): array
    {
        $credits = trim((string)($d['credits_earned'] ?? ''));
        if ($credits === '' || !ctype_digit($credits) || (int)$credits > 400) {
            throw new InvalidArgumentException('Số tín chỉ tích lũy phải là số nguyên từ 0 đến 400.');
        }
        $gpa = str_replace(',', '.', trim((string)($d['gpa'] ?? '')));
        if ($gpa !== '' && (!is_numeric($gpa) || (float)$gpa < 0 || (float)$gpa > 4)) {
            throw new InvalidArgumentException('GPA phải nằm trong khoảng 0 – 4.');
        }
        $status = self::statusCode((string)($d['academic_status'] ?? 'studying'));
        if ($status === null) {
            throw new InvalidArgumentException('Trạng thái học tập không hợp lệ (Đang học, Bảo lưu / tạm dừng, Thôi học, Đã tốt nghiệp).');
        }
        foreach (['major' => 100, 'cohort' => 30, 'class_name' => 50] as $key => $max) {
            if (mb_strlen(trim((string)($d[$key] ?? ''))) > $max) {
                throw new InvalidArgumentException('Giá trị "' . $key . '" dài tối đa ' . $max . ' ký tự.');
            }
        }
        return [
            'major' => trim((string)($d['major'] ?? '')), 'cohort' => trim((string)($d['cohort'] ?? '')),
            'class_name' => trim((string)($d['class_name'] ?? '')), 'credits_earned' => (int)$credits,
            'gpa' => $gpa === '' ? null : round((float)$gpa, 2), 'academic_status' => $status,
            'completed_courses' => EligibilityEvaluator::list($d['completed_courses'] ?? ''),
        ];
    }

    public static function statusCode(string $value): ?string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        if ($value === '') {
            return 'studying';
        }
        foreach (EligibilityEvaluator::ACADEMIC_STATUSES as $code => $label) {
            if ($value === $code || $value === mb_strtolower($label, 'UTF-8')) {
                return $code;
            }
        }
        return null;
    }

    public static function save(int $studentId, array $data, int $actor, string $source = 'manual'): void
    {
        $v = self::validate($data);
        $pdo = Database::getConnection();
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            $s = $pdo->prepare("SELECT 1 FROM users u WHERE u.id = ? AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.name = 'student')");
            $s->execute([$studentId]);
            if (!$s->fetchColumn()) {
                throw new InvalidArgumentException('Tài khoản không phải sinh viên.');
            }
            $pdo->prepare('INSERT INTO student_academic_records (student_id, major, cohort, class_name, credits_earned, gpa, academic_status, completed_courses, source, updated_by)
                VALUES (?,?,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE major=VALUES(major), cohort=VALUES(cohort), class_name=VALUES(class_name), credits_earned=VALUES(credits_earned),
                    gpa=VALUES(gpa), academic_status=VALUES(academic_status), completed_courses=VALUES(completed_courses), source=VALUES(source), updated_by=VALUES(updated_by)')
                ->execute([$studentId, $v['major'], $v['cohort'], $v['class_name'], $v['credits_earned'], $v['gpa'], $v['academic_status'],
                    json_encode($v['completed_courses'], JSON_UNESCAPED_UNICODE), $source, $actor]);
            if ($own) $pdo->commit();
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Nhập Excel (dòng 1 là tiêu đề). Nguyên tử: một dòng sai thì không ghi dòng nào.
     * @return array{saved:int}
     */
    public static function importRows(array $rows, int $actor): array
    {
        $header = array_shift($rows) ?? [];
        $map = [];
        $aliases = [
            'student' => ['mã sinh viên', 'ma sinh vien', 'mssv', 'username'], 'major' => ['ngành', 'nganh', 'ngành học'],
            'cohort' => ['khóa', 'khoa', 'khóa học'], 'class_name' => ['lớp', 'lop'],
            'credits_earned' => ['số tín chỉ tích lũy', 'so tin chi tich luy', 'tín chỉ tích lũy', 'tín chỉ'],
            'gpa' => ['gpa', 'điểm trung bình tích lũy'], 'academic_status' => ['trạng thái học tập', 'trang thai hoc tap', 'trạng thái'],
            'completed_courses' => ['học phần đã hoàn thành', 'hoc phan da hoan thanh', 'học phần hoàn thành'],
        ];
        foreach ($header as $index => $title) {
            $title = mb_strtolower(trim(ltrim((string)$title, "\xEF\xBB\xBF")), 'UTF-8');
            foreach ($aliases as $key => $names) {
                if (in_array($title, $names, true)) $map[$key] = $index;
            }
        }
        if (!isset($map['student'], $map['credits_earned'])) {
            throw new InvalidArgumentException('Excel phải có tối thiểu hai cột: Mã sinh viên và Số tín chỉ tích lũy.');
        }
        $rows = array_values(array_filter($rows, static fn(array $r): bool => trim(implode('', $r)) !== ''));
        if (!$rows) throw new InvalidArgumentException('Excel chưa có dòng dữ liệu.');
        if (count($rows) > 2000) throw new InvalidArgumentException('Tối đa 2000 dòng mỗi lần nhập.');

        $pdo = Database::getConnection();
        $users = [];
        foreach ($pdo->query("SELECT u.id, u.username FROM users u WHERE EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.name = 'student')") as $u) {
            $users[mb_strtolower($u['username'], 'UTF-8')] = (int)$u['id'];
        }
        $prepared = [];
        $errors = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $code = trim((string)($row[$map['student']] ?? ''));
            $id = $users[mb_strtolower($code, 'UTF-8')] ?? null;
            if ($id === null) { $errors[] = "dòng $line: mã sinh viên \"$code\" không tồn tại"; continue; }
            if (isset($seen[$id])) { $errors[] = "dòng $line: mã sinh viên \"$code\" bị lặp"; continue; }
            $seen[$id] = true;
            $data = [];
            foreach (['major', 'cohort', 'class_name', 'credits_earned', 'gpa', 'academic_status', 'completed_courses'] as $key) {
                $data[$key] = isset($map[$key]) ? (string)($row[$map[$key]] ?? '') : '';
            }
            try {
                self::validate($data);
                $prepared[$id] = $data;
            } catch (InvalidArgumentException $e) {
                $errors[] = "dòng $line: " . $e->getMessage();
            }
        }
        if ($errors) {
            throw new InvalidArgumentException('Không nhập dòng nào. ' . implode('; ', array_slice($errors, 0, 15)) . (count($errors) > 15 ? '; và ' . (count($errors) - 15) . ' lỗi khác.' : '.'));
        }
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            foreach ($prepared as $id => $data) self::save($id, $data, $actor, 'excel');
            if ($own) $pdo->commit();
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        return ['saved' => count($prepared)];
    }

    private static function decode(array $row): array
    {
        $row['completed_courses'] = $row['completed_courses'] ? (json_decode($row['completed_courses'], true) ?: []) : [];
        return $row;
    }
}
