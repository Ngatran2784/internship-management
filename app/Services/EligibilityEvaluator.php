<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Xét điều kiện tham gia đợt thực tập/đồ án từ quy định của đợt và dữ liệu học tập chính thức.
 *
 * Hàm thuần (không đọc CSDL) để kiểm thử và dùng chung cho cả thực tập lẫn đồ án.
 * Kết quả: 'eligible' (đủ điều kiện) · 'ineligible' (chưa đủ, kèm lý do) · 'missing_data' (thiếu dữ liệu để xét).
 * Không có điều kiện cứng nào được ghi trong mã: mọi ngưỡng đến từ cấu hình của từng đợt.
 */
final class EligibilityEvaluator
{
    public const ELIGIBLE = 'eligible';
    public const INELIGIBLE = 'ineligible';
    public const MISSING = 'missing_data';

    public const ACADEMIC_STATUSES = ['studying' => 'Đang học', 'suspended' => 'Bảo lưu / tạm dừng', 'dropped' => 'Thôi học', 'graduated' => 'Đã tốt nghiệp'];

    public const DEFAULT_RULES = [
        'majors' => [], 'cohorts' => [], 'classes' => [], 'program_credits' => null, 'min_credits' => null,
        'min_credit_ratio' => null, 'min_gpa' => null, 'prerequisites' => [], 'completed_blocks' => [], 'allowed_statuses' => ['studying'],
    ];

    /** Tách danh sách nhãn/mã nhập bằng dấu phẩy, chấm phẩy hoặc xuống dòng; bỏ trùng không phân biệt hoa thường. */
    public static function list(mixed $value): array
    {
        $parts = is_array($value) ? $value : (preg_split('/[,;\r\n]+/u', (string)$value) ?: []);
        $out = [];
        foreach ($parts as $part) {
            $part = trim(preg_replace('/\s+/u', ' ', (string)$part) ?? '');
            if ($part !== '' && !isset($out[mb_strtolower($part, 'UTF-8')])) {
                $out[mb_strtolower($part, 'UTF-8')] = $part;
            }
        }
        return array_values($out);
    }

    /**
     * Chuẩn hóa và kiểm tra quy định nhập từ biểu mẫu hoặc JSON đã lưu.
     * @throws InvalidArgumentException khi giá trị ngoài miền hợp lệ
     */
    public static function normalizeRules(array $input): array
    {
        $number = static function (string $key, float $min, float $max, bool $integer) use ($input): int|float|null {
            $raw = $input[$key] ?? null;
            if ($raw === null || trim((string)$raw) === '') {
                return null;
            }
            $raw = str_replace(',', '.', trim((string)$raw));
            if (!is_numeric($raw) || (float)$raw < $min || (float)$raw > $max || ($integer && floor((float)$raw) !== (float)$raw)) {
                throw new InvalidArgumentException('Giá trị "' . $key . '" phải là ' . ($integer ? 'số nguyên' : 'số') . ' trong khoảng ' . $min . ' – ' . $max . '.');
            }
            return $integer ? (int)$raw : round((float)$raw, 2);
        };
        $rules = self::DEFAULT_RULES;
        foreach (['majors', 'cohorts', 'classes', 'prerequisites', 'completed_blocks'] as $key) {
            $rules[$key] = self::list($input[$key] ?? []);
        }
        $rules['program_credits'] = $number('program_credits', 1, 400, true);
        $rules['min_credits'] = $number('min_credits', 0, 400, true);
        $rules['min_credit_ratio'] = $number('min_credit_ratio', 0, 100, false);
        $rules['min_gpa'] = $number('min_gpa', 0, 4, false);
        if ($rules['min_credit_ratio'] !== null && $rules['program_credits'] === null) {
            throw new InvalidArgumentException('Muốn xét theo tỷ lệ tín chỉ cần nhập tổng số tín chỉ toàn chương trình.');
        }
        if ($rules['min_credits'] !== null && $rules['program_credits'] !== null && $rules['min_credits'] > $rules['program_credits']) {
            throw new InvalidArgumentException('Số tín chỉ tích lũy tối thiểu không được lớn hơn tổng số tín chỉ chương trình.');
        }
        $statuses = array_values(array_intersect(self::list($input['allowed_statuses'] ?? self::DEFAULT_RULES['allowed_statuses']), array_keys(self::ACADEMIC_STATUSES)));
        $rules['allowed_statuses'] = $statuses ?: self::DEFAULT_RULES['allowed_statuses'];
        return $rules;
    }

    /** Đọc quy định đã lưu (JSON) kèm giá trị mặc định cho khóa còn thiếu. */
    public static function rulesFromJson(?string $json): array
    {
        $decoded = $json === null || $json === '' ? [] : (json_decode($json, true) ?: []);
        return array_replace(self::DEFAULT_RULES, is_array($decoded) ? $decoded : []);
    }

    /** Quy định đợt có yêu cầu dữ liệu học tập chính thức (tín chỉ, GPA, học phần, trạng thái) hay không. */
    public static function needsAcademicData(array $rules): bool
    {
        return $rules['min_credits'] !== null || $rules['min_credit_ratio'] !== null || $rules['min_gpa'] !== null
            || $rules['prerequisites'] !== [] || $rules['completed_blocks'] !== [];
    }

    /**
     * @param array $student ['active'=>bool,'major'=>string,'cohort'=>string,'class'=>string] (hồ sơ của sinh viên)
     * @param array|null $record bản ghi học tập chính thức: credits_earned, gpa, academic_status, completed_courses[],
     *                           major, cohort, class_name (null nếu chưa có)
     * @return array{status:string,reasons:string[],in_scope:bool}
     */
    public static function evaluate(array $rules, array $student, ?array $record): array
    {
        $rules = array_replace(self::DEFAULT_RULES, $rules);
        $reasons = [];
        $missing = [];
        $out = [];

        // Phạm vi: ưu tiên dữ liệu chính thức, nếu chưa có dùng hồ sơ sinh viên.
        $scope = [
            'majors' => ['Ngành', $record['major'] ?? '', $student['major'] ?? ''],
            'cohorts' => ['Khóa', $record['cohort'] ?? '', $student['cohort'] ?? ''],
            'classes' => ['Lớp', $record['class_name'] ?? '', $student['class'] ?? ''],
        ];
        foreach ($scope as $key => [$label, $official, $profile]) {
            if ($rules[$key] === []) {
                continue;
            }
            $value = trim((string)($official !== '' ? $official : $profile));
            $allowed = array_map(static fn(string $v): string => mb_strtolower($v, 'UTF-8'), $rules[$key]);
            if ($value === '') {
                $missing[] = 'Chưa có thông tin ' . mb_strtolower($label, 'UTF-8') . ' của sinh viên để xét.';
            } elseif (!in_array(mb_strtolower($value, 'UTF-8'), $allowed, true)) {
                $out[] = 'Không đúng ' . mb_strtolower($label, 'UTF-8') . ' của đợt (' . $value . ').';
            }
        }
        if (empty($student['active'])) {
            $reasons[] = 'Tài khoản sinh viên đang bị khóa.';
        }
        $inScope = $out === [];

        if (self::needsAcademicData($rules) || $rules['allowed_statuses'] !== ['studying'] || $record !== null) {
            if ($record === null) {
                if (self::needsAcademicData($rules)) {
                    $missing[] = 'Chưa có dữ liệu học tập chính thức.';
                }
            } else {
                $credits = (int)($record['credits_earned'] ?? 0);
                if ($rules['min_credits'] !== null && $credits < $rules['min_credits']) {
                    $reasons[] = 'Chưa đạt số tín chỉ yêu cầu (' . $credits . '/' . $rules['min_credits'] . ' tín chỉ).';
                }
                if ($rules['min_credit_ratio'] !== null && $rules['program_credits']) {
                    $ratio = 100 * $credits / (int)$rules['program_credits'];
                    if ($ratio + 1e-9 < (float)$rules['min_credit_ratio']) {
                        $reasons[] = sprintf('Chưa đạt tỷ lệ tín chỉ yêu cầu (%.1f%% < %s%% của %d tín chỉ).', $ratio, rtrim(rtrim(number_format((float)$rules['min_credit_ratio'], 2, '.', ''), '0'), '.'), $rules['program_credits']);
                    }
                }
                if ($rules['min_gpa'] !== null) {
                    if (($record['gpa'] ?? null) === null) {
                        $missing[] = 'Chưa có GPA chính thức.';
                    } elseif ((float)$record['gpa'] + 1e-9 < (float)$rules['min_gpa']) {
                        $reasons[] = 'GPA chưa đạt mức tối thiểu (' . number_format((float)$record['gpa'], 2) . ' < ' . number_format((float)$rules['min_gpa'], 2) . ').';
                    }
                }
                $done = array_map(static fn($c): string => mb_strtolower(trim((string)$c), 'UTF-8'), $record['completed_courses'] ?? []);
                $absent = array_values(array_filter($rules['prerequisites'], static fn(string $c): bool => !in_array(mb_strtolower($c, 'UTF-8'), $done, true)));
                if ($absent) {
                    $reasons[] = 'Chưa hoàn thành học phần tiên quyết: ' . implode(', ', $absent) . '.';
                }
                $already = array_values(array_filter($rules['completed_blocks'], static fn(string $c): bool => in_array(mb_strtolower($c, 'UTF-8'), $done, true)));
                if ($already) {
                    $reasons[] = 'Đã hoàn thành học phần tương ứng: ' . implode(', ', $already) . '.';
                }
                $status = (string)($record['academic_status'] ?? 'studying');
                if (!in_array($status, $rules['allowed_statuses'], true)) {
                    $reasons[] = 'Trạng thái học tập "' . (self::ACADEMIC_STATUSES[$status] ?? $status) . '" không được tham gia đợt.';
                }
            }
        }

        $reasons = array_merge($out, $reasons);
        if ($reasons !== []) {
            return ['status' => self::INELIGIBLE, 'reasons' => array_merge($reasons, $missing), 'in_scope' => $inScope];
        }
        if ($missing !== []) {
            return ['status' => self::MISSING, 'reasons' => $missing, 'in_scope' => $inScope];
        }
        return ['status' => self::ELIGIBLE, 'reasons' => ['Đáp ứng mọi điều kiện của đợt.'], 'in_scope' => true];
    }
}
