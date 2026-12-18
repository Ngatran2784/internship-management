<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\EligibilityEvaluator;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Danh sách sinh viên đủ điều kiện dùng chung cho thực tập và đồ án (bảng project_eligible_students giữ tên cũ).
 * Hệ thống tự xét theo quy định của đợt (EligibilityEvaluator); Trưởng bộ môn xác nhận hàng loạt hoặc xử lý ngoại lệ có lý do.
 */
final class PeriodEligibility
{
    public static function contains(int $period, int $student): bool
    {
        $s=Database::getConnection()->prepare('SELECT 1 FROM project_eligible_students e JOIN users u ON u.id=e.student_id
            WHERE e.period_id=? AND e.student_id=? AND u.status=1 AND EXISTS
            (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name=\'student\')');
        $s->execute([$period,$student]);
        return (bool)$s->fetchColumn();
    }

    /** Quy định điều kiện của đợt (JSON trong internship_periods.eligibility_rules). */
    public static function rules(int $period): array
    {
        $s = Database::getConnection()->prepare('SELECT eligibility_rules FROM internship_periods WHERE id = ?');
        $s->execute([$period]);
        return EligibilityEvaluator::rulesFromJson($s->fetchColumn() ?: null);
    }

    /**
     * Tự động xét toàn bộ sinh viên theo quy định của đợt và dữ liệu học tập chính thức.
     * Không ghi CSDL: danh sách chính thức (project_eligible_students) chỉ đổi khi Trưởng bộ môn xác nhận.
     * Mỗi dòng: thông tin sinh viên, kết quả xét (status, reasons, in_scope), enrolled (đã xác nhận),
     * drift (đã xác nhận nhưng kết quả xét hiện tại không còn đạt), registered, assigned.
     */
    public static function evaluate(int $period, array $filters = []): array
    {
        $pdo = Database::getConnection();
        $rules = self::rules($period);
        $s = $pdo->prepare("SELECT u.id, u.username, u.full_name, u.status,
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.fields,'$.major')),'') major,
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.fields,'$.cohort')),'') cohort,
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.fields,'$.class')),'') class,
                a.student_id has_record, a.major r_major, a.cohort r_cohort, a.class_name r_class, a.credits_earned, a.gpa, a.academic_status, a.completed_courses,
                e.student_id enrolled, e.exception_reason, e.confirmed_at,
                EXISTS(SELECT 1 FROM topic_wishes w WHERE w.period_id=? AND w.student_id=u.id) registered,
                EXISTS(SELECT 1 FROM topic_assignments x WHERE x.period_id=? AND x.student_id=u.id AND x.status<>'cancelled') assigned
            FROM users u
            LEFT JOIN project_profiles p ON p.user_id=u.id AND p.kind='student'
            LEFT JOIN student_academic_records a ON a.student_id=u.id
            LEFT JOIN project_eligible_students e ON e.period_id=? AND e.student_id=u.id
            WHERE EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name='student')"
            . (isset($filters['student_id']) ? ' AND u.id = ?' : '') . "
            ORDER BY u.username,u.id");
        $s->execute(array_merge([$period, $period, $period], isset($filters['student_id']) ? [(int)$filters['student_id']] : []));
        $keyword = mb_strtolower(trim($filters['keyword'] ?? ''), 'UTF-8');
        $rows = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $record = $r['has_record'] === null ? null : ['major' => $r['r_major'], 'cohort' => $r['r_cohort'], 'class_name' => $r['r_class'],
                'credits_earned' => $r['credits_earned'], 'gpa' => $r['gpa'], 'academic_status' => $r['academic_status'],
                'completed_courses' => $r['completed_courses'] ? (json_decode($r['completed_courses'], true) ?: []) : []];
            $eval = EligibilityEvaluator::evaluate($rules, ['active' => (int)$r['status'] === 1, 'major' => $r['major'], 'cohort' => $r['cohort'], 'class' => $r['class']], $record);
            $row = ['id' => (int)$r['id'], 'username' => $r['username'], 'full_name' => $r['full_name'], 'status' => (int)$r['status'],
                'major' => $record['major'] ?? '' ?: $r['major'], 'cohort' => $record['cohort'] ?? '' ?: $r['cohort'], 'class' => $record['class_name'] ?? '' ?: $r['class'],
                'credits' => $record === null ? null : (int)$record['credits_earned'], 'gpa' => $record['gpa'] ?? null,
                'evaluation' => $eval['status'], 'reasons' => $eval['reasons'], 'in_scope' => $eval['in_scope'],
                'enrolled' => $r['enrolled'] !== null, 'exception_reason' => $r['exception_reason'], 'confirmed_at' => $r['confirmed_at'],
                'registered' => (bool)$r['registered'], 'assigned' => (bool)$r['assigned']];
            $row['drift'] = $row['enrolled'] && $eval['status'] !== EligibilityEvaluator::ELIGIBLE && $r['exception_reason'] === null;
            foreach (['major', 'cohort', 'class'] as $key) {
                if (($filters[$key] ?? '') !== '' && $row[$key] !== $filters[$key]) continue 2;
            }
            if ($keyword !== '' && !str_contains(mb_strtolower($row['username'] . ' ' . $row['full_name'], 'UTF-8'), $keyword)) continue;
            $keep = match ($filters['scope'] ?? 'all') {
                'eligible', 'ineligible', 'missing_data' => $row['in_scope'] && $row['evaluation'] === $filters['scope'],
                'confirmed' => $row['enrolled'],
                'pending_confirm' => $row['in_scope'] && $row['evaluation'] === EligibilityEvaluator::ELIGIBLE && !$row['enrolled'],
                'drift' => $row['drift'],
                'registered' => $row['enrolled'] && $row['registered'],
                'unregistered' => $row['enrolled'] && !$row['registered'],
                'assigned' => $row['enrolled'] && $row['assigned'],
                'out_of_scope' => !$row['in_scope'],
                'everyone' => true,
                default => $row['in_scope'] || $row['enrolled'],
            };
            if ($keep) $rows[] = $row;
        }
        return $rows;
    }

    public static function summary(array $students): array
    {
        $count = static fn(callable $f): int => count(array_filter($students, $f));
        $eligible = array_filter($students, static fn($r) => (bool)$r['enrolled']);
        $registered = count(array_filter($eligible, static fn($r) => (bool)$r['registered']));
        return [
            'eligible' => count($eligible), 'registered' => $registered, 'unregistered' => count($eligible) - $registered,
            'assigned' => count(array_filter($eligible, static fn($r) => (bool)$r['assigned'])),
            'auto_eligible' => $count(static fn($r) => $r['in_scope'] && $r['evaluation'] === EligibilityEvaluator::ELIGIBLE),
            'auto_ineligible' => $count(static fn($r) => $r['in_scope'] && $r['evaluation'] === EligibilityEvaluator::INELIGIBLE),
            'auto_missing' => $count(static fn($r) => $r['in_scope'] && $r['evaluation'] === EligibilityEvaluator::MISSING),
            'pending_confirm' => $count(static fn($r) => $r['in_scope'] && $r['evaluation'] === EligibilityEvaluator::ELIGIBLE && !$r['enrolled']),
            'drift' => $count(static fn($r) => $r['drift']),
        ];
    }

    /**
     * Sinh viên được phát sinh nghiệp vụ MỚI trong đợt (đăng ký nguyện vọng, ứng tuyển vị trí, được phân công mới) hay không:
     * có tên trong danh sách chính thức, tài khoản hoạt động, và (kết quả xét hiện tại vẫn ĐỦ ĐIỀU KIỆN hoặc đã được TBM
     * xác nhận ngoại lệ có lý do). Sinh viên "lệch" (đã xác nhận nhưng nay không còn đạt) bị chặn nghiệp vụ mới;
     * dữ liệu đã có (nguyện vọng, phân công, nhật ký, báo cáo, điểm) KHÔNG bị xóa hay đổi.
     */
    public static function allows(int $period, int $student): bool
    {
        return self::blockedReason($period, $student) === null;
    }

    /** null nếu được phép; ngược lại là lý do hiển thị cho người dùng. */
    public static function blockedReason(int $period, int $student): ?string
    {
        $r = self::studentStatus($period, $student);
        if (empty($r['enrolled'])) {
            return self::notEligibleMessage($period, $student, $r);
        }
        if (($r['status'] ?? 0) !== 1) {
            return 'Tài khoản sinh viên đang bị khóa.';
        }
        if (!empty($r['drift'])) {
            return 'Sinh viên đã có tên trong danh sách nhưng theo dữ liệu học vụ hiện tại không còn đủ điều kiện ('
                . implode(' ', $r['reasons']) . ') nên bị chặn đăng ký và phân công mới; dữ liệu đã có được giữ nguyên. '
                . 'Trưởng bộ môn có thể xác nhận ngoại lệ có lý do nếu cần.';
        }
        return null;
    }

    /** Mã sinh viên trong danh sách chính thức nhưng không còn được phát sinh nghiệp vụ mới (lệch điều kiện hoặc bị khóa). */
    public static function blockedIds(int $period): array
    {
        return array_values(array_map(static fn(array $r): int => $r['id'], array_filter(
            self::evaluate($period, ['scope' => 'confirmed']),
            static fn(array $r): bool => $r['drift'] || $r['status'] !== 1
        )));
    }

    /** Thông báo cho sinh viên chưa trong danh sách chính thức: nêu rõ kết quả xét và lý do. */
    public static function notEligibleMessage(int $period, int $student, ?array $r = null): string
    {
        $r ??= self::studentStatus($period, $student);
        if (($r['evaluation'] ?? '') === EligibilityEvaluator::ELIGIBLE && !empty($r['in_scope'])) {
            return 'Hệ thống xét bạn đủ điều kiện tham gia đợt này; đang chờ Trưởng bộ môn xác nhận danh sách. Bạn sẽ đăng ký được ngay sau khi danh sách được xác nhận.';
        }
        $label = ($r['evaluation'] ?? '') === EligibilityEvaluator::MISSING ? 'chưa đủ dữ liệu để xét' : 'chưa đủ điều kiện';
        return 'Bạn ' . $label . ' tham gia đợt này: ' . implode(' ', $r['reasons'] ?? []);
    }

    /** Kết quả xét của một sinh viên trong một đợt (cho trang của sinh viên). */
    public static function studentStatus(int $period, int $student): array
    {
        return self::evaluate($period, ['scope' => 'everyone', 'student_id' => $student])[0]
            ?? ['evaluation' => EligibilityEvaluator::MISSING, 'reasons' => ['Không tìm thấy hồ sơ sinh viên.'], 'enrolled' => false, 'in_scope' => false, 'drift' => false, 'status' => 0];
    }

    /**
     * Trưởng bộ môn xác nhận hàng loạt: chỉ thêm sinh viên mà hệ thống xét ĐỦ ĐIỀU KIỆN (trong phạm vi đợt).
     * Không xóa ai; không đụng tới phân công đã công bố. $studentIds = null: xác nhận mọi sinh viên đủ điều kiện chưa xác nhận.
     * @return array{confirmed:int,skipped:int}
     */
    public static function confirmEligible(int $period, ?array $studentIds, int $actor): array
    {
        $pdo = Database::getConnection();
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT status FROM internship_periods WHERE id=? FOR UPDATE');
            $lock->execute([$period]);
            $status = $lock->fetchColumn();
            if ($status === false) throw new InvalidArgumentException('Đợt thực tập/đồ án không tồn tại.');
            if ($status === 'closed') throw new InvalidArgumentException('Đợt đã kết thúc, không thể thay đổi danh sách.');
            $candidates = array_filter(self::evaluate($period, ['scope' => 'pending_confirm']),
                static fn(array $r): bool => (int)$r['status'] === 1 && ($studentIds === null || in_array($r['id'], $studentIds, true)));
            $insert = $pdo->prepare('INSERT IGNORE INTO project_eligible_students (period_id, student_id, confirmed_by, confirmed_at) VALUES (?,?,?,NOW())');
            $done = 0;
            foreach ($candidates as $r) {
                $insert->execute([$period, $r['id'], $actor]);
                $done += $insert->rowCount();
            }
            if ($own) $pdo->commit();
            return ['confirmed' => $done, 'skipped' => ($studentIds === null ? 0 : count($studentIds) - $done)];
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Ngoại lệ có lý do: đưa một sinh viên chưa đạt/thiếu dữ liệu vào danh sách; lưu lý do và người xác nhận. */
    public static function confirmException(int $period, int $student, string $reason, int $actor): void
    {
        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('Lý do ngoại lệ phải từ 10 đến 255 ký tự.');
        }
        $pdo = Database::getConnection();
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT status FROM internship_periods WHERE id=? FOR UPDATE');
            $lock->execute([$period]);
            $status = $lock->fetchColumn();
            if ($status === false) throw new InvalidArgumentException('Đợt thực tập/đồ án không tồn tại.');
            if ($status === 'closed') throw new InvalidArgumentException('Đợt đã kết thúc, không thể thay đổi danh sách.');
            $u = $pdo->prepare("SELECT status FROM users u WHERE id=? AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name='student') FOR UPDATE");
            $u->execute([$student]);
            $active = $u->fetchColumn();
            if ($active === false) throw new InvalidArgumentException('Tài khoản không phải sinh viên.');
            if ((int)$active !== 1) throw new InvalidArgumentException('Sinh viên đang bị khóa.');
            $pdo->prepare('INSERT INTO project_eligible_students (period_id, student_id, confirmed_by, confirmed_at, exception_reason) VALUES (?,?,?,NOW(),?)
                ON DUPLICATE KEY UPDATE confirmed_by=VALUES(confirmed_by), confirmed_at=VALUES(confirmed_at), exception_reason=VALUES(exception_reason)')
                ->execute([$period, $student, $actor, $reason]);
            if ($own) $pdo->commit();
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function hasBusiness(int $period,int $student): bool
    {
        $pdo=Database::getConnection();
        foreach(['topic_wishes','topic_assignments','project_fallbacks','internship_logs','internship_reports'] as $table){
            $s=$pdo->prepare("SELECT 1 FROM `$table` WHERE period_id=? AND student_id=? LIMIT 1");
            $s->execute([$period,$student]);if($s->fetchColumn())return true;
        }
        $s=$pdo->prepare('SELECT 1 FROM project_preferences pr JOIN topics t ON t.id=pr.topic_id WHERE t.period_id=? AND pr.student_id=? LIMIT 1');
        $s->execute([$period,$student]);return (bool)$s->fetchColumn();
    }

    /** Atomic bulk operation, serialized with wish save/matching by the same period lock. */
    public static function change(int $period,array $ids,bool $remove=false): array
    {
        if(!$ids||count($ids)>2000)throw new InvalidArgumentException('Chọn từ 1 đến 2000 sinh viên.');
        foreach($ids as $id)if(filter_var($id,FILTER_VALIDATE_INT)===false||(int)$id<=0)throw new InvalidArgumentException('Mã định danh sinh viên không hợp lệ.');
        $ids=array_values(array_unique(array_map('intval',$ids)));sort($ids);
        $pdo=Database::getConnection();$own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
        try{
            $s=$pdo->prepare('SELECT id FROM internship_periods WHERE id=? FOR UPDATE');$s->execute([$period]);
            if(!$s->fetchColumn())throw new InvalidArgumentException('Đợt thực tập/đồ án không tồn tại.');
            $s=$pdo->prepare('SELECT id,username,status FROM users u WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')
                AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name=\'student\') ORDER BY id FOR UPDATE');
            $s->execute($ids);$users=$s->fetchAll(PDO::FETCH_ASSOC);
            if(count($users)!==count($ids))throw new InvalidArgumentException('Danh sách chứa tài khoản không phải sinh viên hoặc không tồn tại.');
            foreach($users as $u){
                if(!$remove&&(int)$u['status']!==1)throw new InvalidArgumentException('Sinh viên '.$u['username'].' đang bị khóa.');
                if($remove&&self::hasBusiness($period,(int)$u['id']))throw new InvalidArgumentException('Không thể loại '.$u['username'].': đã phát sinh nguyện vọng, xét duyệt hoặc dữ liệu nghiệp vụ liên quan.');
            }
            $changed=0;
            $s=$pdo->prepare($remove?'DELETE FROM project_eligible_students WHERE period_id=? AND student_id=?':
                'INSERT IGNORE INTO project_eligible_students(period_id,student_id) VALUES(?,?)');
            foreach($ids as $id){$s->execute([$period,$id]);$changed+=$s->rowCount();}
            if($own)$pdo->commit();
            return ['changed'=>$changed,'unchanged'=>count($ids)-$changed];
        }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
