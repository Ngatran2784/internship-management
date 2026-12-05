<?php
declare(strict_types=1);

namespace App\Models;

use DomainException;
use PDO;
use Throwable;

final class RubricEvaluation
{
    public function __construct(private PDO $pdo)
    {
    }

    public function supervisorForm(int $assignmentId, int $lecturerId): ?array
    {
        return $this->loadSupervisorForm($assignmentId, $lecturerId, false);
    }

    private function loadSupervisorForm(int $assignmentId, int $lecturerId, bool $lock): ?array
    {
        $suffix = $lock ? ' FOR UPDATE' : '';
        $assignment = $this->rows(
            "SELECT a.id, a.period_id, a.student_id, a.lecturer_id, u.full_name AS student_name,
                    t.name AS topic_name
             FROM topic_assignments a JOIN users u ON u.id = a.student_id
             JOIN topics t ON t.id = a.topic_id
             WHERE a.id = ? AND a.lecturer_id = ? AND a.status = 'published'" . $suffix,
            [$assignmentId, $lecturerId]
        )[0] ?? null;
        if (!$assignment) {
            return null;
        }

        $evaluation = $this->rows(
            "SELECT * FROM rubric_evaluations WHERE assignment_id = ? AND form_type = 'supervisor'" . $suffix,
            [$assignmentId]
        )[0] ?? null;
        if ($evaluation && (int)$evaluation['evaluator_id'] !== $lecturerId) {
            return null;
        }

        $rubrics = $evaluation
            ? $this->rows('SELECT * FROM rubrics WHERE id = ?' . $suffix, [$evaluation['rubric_id']])
            : $this->rows(
                "SELECT * FROM rubrics WHERE period_id = ? AND form_type = 'supervisor' AND status = 'active'" . $suffix,
                [$assignment['period_id']]
            );
        $rubric = $rubrics[0] ?? null;
        if (count($rubrics) !== 1 || (int)$rubric['period_id'] !== (int)$assignment['period_id']
            || $rubric['form_type'] !== 'supervisor') {
            throw new DomainException('Đợt cần đúng một bộ tiêu chí hướng dẫn hợp lệ để chấm điểm.');
        }

        $criteria = $evaluation
            ? $this->rows(
                'SELECT c.id, c.code, c.title, c.description, s.weight_snapshot AS weight,
                        s.max_score_snapshot AS max_score, s.score, s.comment
                 FROM rubric_evaluation_scores s JOIN rubric_criteria c ON c.id = s.criterion_id
                 WHERE s.evaluation_id = ? AND c.rubric_id = ? ORDER BY c.sort_order, c.id' . $suffix,
                [$evaluation['id'], $rubric['id']]
            )
            : $this->rows(
                'SELECT id, code, title, description, weight, max_score, NULL AS score, NULL AS comment
                 FROM rubric_criteria WHERE rubric_id = ? ORDER BY sort_order, id' . $suffix,
                [$rubric['id']]
            );

        $weight = 0;
        $maximum = 0;
        foreach ($criteria as $criterion) {
            $itemWeight = self::hundredths($criterion['weight']);
            $itemMaximum = self::hundredths($criterion['max_score']);
            if ($itemWeight <= 0 || $itemMaximum <= 0) {
                throw new DomainException('Trọng số và điểm tối đa của tiêu chí phải lớn hơn 0.');
            }
            $weight += $itemWeight;
            $maximum += $itemWeight * $itemMaximum;
        }
        if ($weight !== 10000) {
            throw new DomainException('Tổng trọng số của bộ tiêu chí phải bằng 100%.');
        }
        if ($maximum > self::hundredths($rubric['max_score']) * 10000) {
            throw new DomainException('Tổng điểm tối đa theo trọng số vượt thang điểm của bộ tiêu chí.');
        }

        $editable = !$evaluation || in_array($evaluation['status'], ['draft', 'submitted'], true);
        return compact('assignment', 'rubric', 'criteria', 'evaluation', 'editable');
    }

    public function saveSupervisor(
        int $assignmentId,
        int $lecturerId,
        int $rubricId,
        array $scores,
        mixed $generalComment,
        array $comments
    ): bool {
        $this->pdo->beginTransaction();
        try {
            $form = $this->loadSupervisorForm($assignmentId, $lecturerId, true);
            if (!$form) {
                $this->pdo->rollBack();
                return false;
            }
            if (!$form['editable']) {
                throw new DomainException('Phiếu đã khóa hoặc đã công bố.');
            }
            if ((int)$form['rubric']['id'] !== $rubricId) {
                throw new DomainException('Bộ tiêu chí đã thay đổi. Vui lòng tải lại phiếu.');
            }

            $criteria = array_column($form['criteria'], null, 'id');
            if (array_diff_key($scores, $criteria) || array_diff_key($criteria, $scores)
                || array_diff_key($comments, $criteria)) {
                throw new DomainException('Phiếu phải có đủ điểm và chỉ chứa tiêu chí của bộ đang áp dụng.');
            }
            $generalComment = self::comment($generalComment, 5000);
            $sum = 0;
            $details = [];
            foreach ($criteria as $id => $criterion) {
                $score = self::hundredths($scores[$id]);
                if ($score > self::hundredths($criterion['max_score'])) {
                    throw new DomainException('Điểm vượt thang của tiêu chí ' . $criterion['title'] . '.');
                }
                $sum += $score * self::hundredths($criterion['weight']);
                $details[$id] = [self::decimal($score), self::comment($comments[$id] ?? null, 500)];
            }
            $total = self::decimal(intdiv($sum + 5000, 10000));
            if ($form['evaluation']) {
                $evaluationId = (int)$form['evaluation']['id'];
                $this->execute(
                    "UPDATE rubric_evaluations SET total_score = ?, general_comment = ?, status = 'submitted' WHERE id = ?",
                    [$total, $generalComment, $evaluationId]
                );
                foreach ($details as $id => [$score, $comment]) {
                    $this->execute(
                        'UPDATE rubric_evaluation_scores SET score = ?, comment = ? WHERE evaluation_id = ? AND criterion_id = ?',
                        [$score, $comment, $evaluationId, $id]
                    );
                }
            } else {
                $this->execute(
                    "INSERT INTO rubric_evaluations
                        (assignment_id, rubric_id, form_type, evaluator_id, total_score, general_comment, status)
                     VALUES (?, ?, 'supervisor', ?, ?, ?, 'submitted')",
                    [$assignmentId, $rubricId, $lecturerId, $total, $generalComment]
                );
                $evaluationId = (int)$this->pdo->lastInsertId();
                foreach ($details as $id => [$score, $comment]) {
                    $this->execute(
                        'INSERT INTO rubric_evaluation_scores
                            (evaluation_id, criterion_id, score, weight_snapshot, max_score_snapshot, comment)
                         VALUES (?, ?, ?, ?, ?, ?)',
                        [$evaluationId, $id, $score, $criteria[$id]['weight'], $criteria[$id]['max_score'], $comment]
                    );
                }
            }
            $this->pdo->commit();
            return true;
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    private static function hundredths(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/\A([0-9]{1,3})(?:[.,]([0-9]{1,2}))?\z/', (string)$value, $parts)) {
            throw new DomainException('Điểm hoặc trọng số phải là số có tối đa hai chữ số thập phân.');
        }
        return (int)$parts[1] * 100 + (int)str_pad($parts[2] ?? '', 2, '0');
    }

    private static function decimal(int $value): string
    {
        return sprintf('%d.%02d', intdiv($value, 100), $value % 100);
    }

    private static function comment(mixed $value, int $limit): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit) {
            throw new DomainException('Nhận xét không hợp lệ hoặc vượt quá ' . $limit . ' ký tự.');
        }
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    private function rows(string $sql, array $parameters): array
    {
        return $this->execute($sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function execute(string $sql, array $parameters): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }
}
