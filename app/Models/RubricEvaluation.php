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
                    u.username AS student_code, t.name AS topic_name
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

    public function reviewerForm(int $assignmentId, int $lecturerId): ?array
    {
        return $this->loadReviewerForm($assignmentId, $lecturerId, false);
    }

    private function loadReviewerForm(int $assignmentId, int $lecturerId, bool $lock): ?array
    {
        $suffix = $lock ? ' FOR UPDATE' : '';
        $assignment = $this->rows(
            "SELECT a.id, a.period_id, a.student_id, a.lecturer_id,
        u.full_name AS student_name,
        u.username AS student_code,
        t.name AS topic_name,
        t.code AS topic_code,
        t.description AS topic_description,
        p.name AS period_name,
        p.code AS period_code
 FROM topic_assignments a
 JOIN users u ON u.id = a.student_id
 JOIN topics t ON t.id = a.topic_id
 JOIN internship_periods p ON p.id = a.period_id
 JOIN assignment_reviewers ar ON ar.assignment_id = a.id
 WHERE a.id = ? AND ar.lecturer_id = ? AND a.status = 'published'" . $suffix,
            [$assignmentId, $lecturerId]
        )[0] ?? null;
        if (!$assignment) {
            return null;
        }

        $evaluation = $this->rows(
            "SELECT * FROM rubric_evaluations WHERE assignment_id = ? AND form_type = 'reviewer'" . $suffix,
            [$assignmentId]
        )[0] ?? null;
        if ($evaluation && (int)$evaluation['evaluator_id'] !== $lecturerId) {
            return null;
        }

        $rubrics = $evaluation
            ? $this->rows('SELECT * FROM rubrics WHERE id = ?' . $suffix, [$evaluation['rubric_id']])
            : $this->rows(
                "SELECT * FROM rubrics WHERE period_id = ? AND form_type = 'reviewer' AND status = 'active'" . $suffix,
                [$assignment['period_id']]
            );
        $rubric = $rubrics[0] ?? null;
        if (count($rubrics) !== 1 || (int)$rubric['period_id'] !== (int)$assignment['period_id']
            || $rubric['form_type'] !== 'reviewer') {
            throw new DomainException('Đợt cần đúng một bộ tiêu chí phản biện hợp lệ để chấm điểm.');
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

    public function saveReviewer(
        int $assignmentId,
        int $lecturerId,
        int $rubricId,
        array $scores,
        mixed $generalComment,
        array $comments
    ): bool {
        $this->pdo->beginTransaction();
        try {
            $form = $this->loadReviewerForm($assignmentId, $lecturerId, true);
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
                     VALUES (?, ?, 'reviewer', ?, ?, ?, 'submitted')",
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

    public function reviewerDossiers(
        int $lecturerId,
        array $filters = [],
        int $page = 1
    ): array {
        $sql = "SELECT a.id AS assignment_id,
                       a.period_id,
                       u.username AS student_code,
                       u.full_name AS student_name,
                       u.email AS student_email,
                       t.name AS topic_name,
                       t.code AS topic_code,
                       t.description AS topic_description,
                       p.code AS period_code,
                       p.name AS period_name,
                       COALESCE(e.status, 'not_started') AS review_status,
                       e.total_score AS reviewer_score,
                       r.title AS report_title,
                       r.status AS report_status,
                       s.file_name AS report_file_name,
                       1 AS can_view,
                       CASE
                           WHEN e.id IS NULL THEN 1
                           WHEN e.evaluator_id = ar.lecturer_id
                                AND e.status IN ('draft', 'submitted')
                           THEN 1 ELSE 0
                       END AS can_evaluate
                FROM topic_assignments a
                JOIN assignment_reviewers ar
                    ON ar.assignment_id = a.id
                JOIN users u ON u.id = a.student_id
                JOIN topics t ON t.id = a.topic_id
                JOIN internship_periods p ON p.id = a.period_id
                LEFT JOIN rubric_evaluations e
                    ON e.assignment_id = a.id
                    AND e.form_type = 'reviewer'
                LEFT JOIN internship_reports r ON r.id = (
                    SELECT r2.id
                    FROM internship_reports r2
                    WHERE r2.assignment_id = a.id
                      AND r2.status <> 'draft'
                    ORDER BY r2.submitted_at DESC, r2.id DESC
                    LIMIT 1
                )
                LEFT JOIN report_submissions s
                    ON s.report_id = r.id
                    AND s.version = r.current_version
                WHERE ar.lecturer_id = ?
                  AND a.status = 'published'
                  AND (e.id IS NULL OR e.evaluator_id = ar.lecturer_id)";

        $params = [$lecturerId];

        if (!empty($filters['period_id'])) {
            $sql .= " AND a.period_id = ?";
            $params[] = (int)$filters['period_id'];
        }

        $status = $filters['status'] ?? '';

        if (in_array($status, [
            'not_started', 'draft', 'submitted',
            'locked', 'published'
        ], true)) {
            $sql .= " AND COALESCE(e.status, 'not_started') = ?";
            $params[] = $status;
        }

        $keyword = trim((string)($filters['keyword'] ?? ''));

        if ($keyword !== '') {
            $sql .= " AND (
                u.username LIKE ?
                OR u.full_name LIKE ?
                OR t.name LIKE ?
            )";

            $search = '%' . $keyword . '%';

            array_push($params, $search, $search, $search);
        }

        $count = $this->rows(
            "SELECT COUNT(*) AS total FROM ($sql) AS items",
            $params
        );

        $total = (int)$count[0]['total'];
        $perPage = 15;
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $totalPages);
        $offset = ($page - 1) * $perPage;

        $dossiers = $this->rows(
            $sql . " ORDER BY a.id DESC
                     LIMIT $perPage OFFSET $offset",
            $params
        );

        foreach ($dossiers as &$item) {
            $item['report_status_label'] =
                InternshipReport::STATUS_LABELS[
                    $item['report_status'] ?? ''
                ] ?? '';
        }
        unset($item);

        $periods = $this->rows(
            "SELECT DISTINCT p.id, p.code, p.name
             FROM internship_periods p
             JOIN topic_assignments a ON a.period_id = p.id
             JOIN assignment_reviewers ar
                 ON ar.assignment_id = a.id
             WHERE ar.lecturer_id = ?
               AND a.status = 'published'
             ORDER BY p.id DESC",
            [$lecturerId]
        );

        return [
            'dossiers' => $dossiers,
            'periods' => $periods,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages
            ]
        ];
    }

    public function reviewerDossier(int $assignmentId, int $lecturerId): ?array
    {
        $dossier = $this->rows(
            "SELECT a.id AS assignment_id,
                    a.status,
                    u.username AS student_code,
                    u.full_name AS student_name,
                    u.email AS student_email,
                    t.name AS topic_name,
                    t.code AS topic_code,
                    t.description AS topic_description,
                    p.code AS period_code,
                    p.name AS period_name,
                    gv.full_name AS lecturer_name,
                    gv.email AS lecturer_email
             FROM topic_assignments a
             JOIN assignment_reviewers ar
                 ON ar.assignment_id = a.id
             JOIN users u ON u.id = a.student_id
             JOIN users gv ON gv.id = a.lecturer_id
             JOIN topics t ON t.id = a.topic_id
             JOIN internship_periods p ON p.id = a.period_id
             WHERE a.id = ?
               AND ar.lecturer_id = ?
               AND a.status = 'published'",
            [$assignmentId, $lecturerId]
        )[0] ?? null;

        if (!$dossier) {
            return null;
        }

        $reports = $this->rows(
            "SELECT r.id, r.title, r.status,
                    s.version, s.file_name,
                    s.submitted_at,
                    s.id AS submission_id
             FROM internship_reports r
             JOIN report_submissions s
                 ON s.report_id = r.id
                 AND s.version = r.current_version
             WHERE r.assignment_id = ?
               AND r.status <> 'draft'
             ORDER BY s.submitted_at DESC",
            [$assignmentId]
        );

        foreach ($reports as &$report) {
            $report['status_label'] =
                InternshipReport::STATUS_LABELS[$report['status']]
                ?? $report['status'];

            $report['view_url'] =
                '/internship-reports/detail?id=' . (int)$report['id'];

            $report['download_url'] =
                '/internship-reports/download?submission_id='
                . (int)$report['submission_id'];
        }
        unset($report);

        $evaluation = $this->rows(
            "SELECT total_score, status, general_comment, updated_at
             FROM rubric_evaluations
             WHERE assignment_id = ?
               AND evaluator_id = ?
               AND form_type = 'reviewer'",
            [$assignmentId, $lecturerId]
        )[0] ?? null;

        $canEvaluate = !$evaluation || in_array(
            $evaluation['status'],
            ['draft', 'submitted'],
            true
        );

        $dossier['status_label'] = 'Đã công bố';

        return compact(
            'dossier',
            'reports',
            'evaluation',
            'canEvaluate'
        );
    }

    public function results(array $filters = []): array
    {
        $where = ["a.status = 'published'"];
        $params = [];
        if (!empty($filters['period_id'])) {
            $where[] = 'a.period_id = ?';
            $params[] = (int)$filters['period_id'];
        }
        $keyword = trim((string)($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $where[] = '(u.username LIKE ? OR u.full_name LIKE ? OR t.name LIKE ?)';
            $like = '%' . addcslashes($keyword, '%_\\') . '%';
            array_push($params, $like, $like, $like);
        }

        $results = $this->rows(
            "SELECT a.id AS assignment_id, a.period_id,
                    u.username AS student_code, u.full_name AS student_name,
                    t.name AS topic_name, t.code AS topic_code,
                    p.code AS period_code, p.name AS period_name,
                    a.lecturer_id AS supervisor_evaluator_id,
                    ar.lecturer_id AS assigned_reviewer_id,
                    se.evaluator_id AS supervisor_evaluator_actual,
                    se.total_score AS supervisor_score,
                    se.general_comment AS supervisor_comment,
                    se.status AS supervisor_status,
                    re.evaluator_id AS reviewer_evaluator_id,
                    re.total_score AS reviewer_score,
                    re.general_comment AS reviewer_comment,
                    re.status AS reviewer_status
             FROM topic_assignments a
             JOIN users u ON u.id = a.student_id
             JOIN topics t ON t.id = a.topic_id
             JOIN internship_periods p ON p.id = a.period_id
             LEFT JOIN assignment_reviewers ar ON ar.assignment_id = a.id
             LEFT JOIN rubric_evaluations se
                 ON se.assignment_id = a.id AND se.form_type = 'supervisor'
             LEFT JOIN rubric_evaluations re
                 ON re.assignment_id = a.id AND re.form_type = 'reviewer'
             WHERE " . implode(' AND ', $where) . ' ORDER BY a.id DESC',
            $params
        );

        foreach ($results as &$result) {
            $supervisorStatus = $result['supervisor_status'] ?? null;
            $reviewerStatus = $result['reviewer_status'] ?? null;
            $bothScored = $result['supervisor_score'] !== null && $result['reviewer_score'] !== null;
            $supervisorLocked = in_array($supervisorStatus, ['locked', 'published'], true);
            $reviewerLocked = in_array($reviewerStatus, ['locked', 'published'], true);
            $bothLocked = $supervisorLocked && $reviewerLocked;
            $bothPublished = $supervisorStatus === 'published' && $reviewerStatus === 'published';

            $result['final_score'] = $bothScored
                ? self::finalScore($result['supervisor_score'], $result['reviewer_score'])
                : null;
            $result['is_locked'] = $bothLocked;
            $result['is_published'] = $bothPublished;
            $result['can_lock'] = $supervisorStatus === 'submitted'
                && $reviewerStatus === 'submitted'
                && $result['supervisor_evaluator_actual'] !== null
                && $result['reviewer_evaluator_id'] !== null
                && (int)$result['supervisor_evaluator_actual'] === (int)$result['supervisor_evaluator_id']
                && (int)$result['reviewer_evaluator_id'] === (int)$result['assigned_reviewer_id'];
            $result['can_publish'] = $supervisorStatus === 'locked' && $reviewerStatus === 'locked';
            $result['result_status'] = $bothPublished ? 'published' : ($bothLocked ? 'locked' : 'pending');
            $result['result_status_label'] = [
                'published' => 'Đã công bố',
                'locked' => 'Đã khóa',
                'pending' => 'Đang chờ hoàn tất',
            ][$result['result_status']];
        }
        unset($result);

        return $results;
    }

    public function lockResult(int $assignmentId, int $actorId): void
    {
        if ($actorId <= 0) {
            throw new DomainException('Tài khoản khóa điểm không hợp lệ.');
        }

        $this->pdo->beginTransaction();
        try {
            $assignment = $this->rows(
                "SELECT id, lecturer_id FROM topic_assignments
                 WHERE id = ? AND status = 'published' FOR UPDATE",
                [$assignmentId]
            )[0] ?? null;
            $reviewer = $this->rows(
                'SELECT lecturer_id FROM assignment_reviewers WHERE assignment_id = ? FOR UPDATE',
                [$assignmentId]
            )[0] ?? null;
            $evaluations = $this->rows(
                'SELECT id, form_type, evaluator_id, status, total_score
                 FROM rubric_evaluations WHERE assignment_id = ? ORDER BY form_type FOR UPDATE',
                [$assignmentId]
            );
            $byType = array_column($evaluations, null, 'form_type');

            if (!$assignment || !$reviewer || count($byType) !== 2
                || !isset($byType['supervisor'], $byType['reviewer'])) {
                throw new DomainException('Hồ sơ chưa có đủ phân công và hai phiếu đánh giá.');
            }
            if ((int)$byType['supervisor']['evaluator_id'] !== (int)$assignment['lecturer_id']
                || (int)$byType['reviewer']['evaluator_id'] !== (int)$reviewer['lecturer_id']) {
                throw new DomainException('Người chấm không khớp với giảng viên được phân công.');
            }
            if ($byType['supervisor']['status'] !== 'submitted'
                || $byType['reviewer']['status'] !== 'submitted') {
                throw new DomainException('Chỉ khóa điểm khi cả GVHD và GVPB đã nộp phiếu.');
            }

            $update = $this->pdo->prepare(
                "UPDATE rubric_evaluations
                 SET status = 'locked', locked_at = NOW(), locked_by = ?
                 WHERE id = ? AND status = 'submitted'"
            );
            foreach (['supervisor', 'reviewer'] as $type) {
                $update->execute([$actorId, (int)$byType[$type]['id']]);
                if ($update->rowCount() !== 1) {
                    throw new DomainException('Phiếu đánh giá vừa thay đổi. Vui lòng tải lại.');
                }
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function publishResult(int $assignmentId): void
    {
        $this->pdo->beginTransaction();
        try {
            $assignment = $this->rows(
                "SELECT id FROM topic_assignments
                 WHERE id = ? AND status = 'published' FOR UPDATE",
                [$assignmentId]
            )[0] ?? null;
            $evaluations = $this->rows(
                'SELECT id, form_type, status FROM rubric_evaluations
                 WHERE assignment_id = ? ORDER BY form_type FOR UPDATE',
                [$assignmentId]
            );
            $byType = array_column($evaluations, null, 'form_type');
            if (!$assignment || count($byType) !== 2
                || !isset($byType['supervisor'], $byType['reviewer'])) {
                throw new DomainException('Hồ sơ chưa có đủ hai phiếu đánh giá.');
            }
            if ($byType['supervisor']['status'] !== 'locked'
                || $byType['reviewer']['status'] !== 'locked') {
                throw new DomainException('Chỉ công bố kết quả sau khi khóa cả hai phiếu.');
            }

            $update = $this->pdo->prepare(
                "UPDATE rubric_evaluations SET status = 'published', published_at = NOW()
                 WHERE id = ? AND status = 'locked'"
            );
            foreach (['supervisor', 'reviewer'] as $type) {
                $update->execute([(int)$byType[$type]['id']]);
                if ($update->rowCount() !== 1) {
                    throw new DomainException('Phiếu đánh giá vừa thay đổi. Vui lòng tải lại.');
                }
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function studentResult(int $studentId, ?int $periodId = null): array
    {
        $periods = $this->rows(
            "SELECT DISTINCT p.id, p.code, p.name
             FROM internship_periods p
             JOIN topic_assignments a ON a.period_id = p.id
             WHERE a.student_id = ? AND a.status = 'published'
             ORDER BY p.id DESC",
            [$studentId]
        );
        if ($periodId === null || !in_array($periodId, array_map('intval', array_column($periods, 'id')), true)) {
            $periodId = isset($periods[0]) ? (int)$periods[0]['id'] : null;
        }

        $assignment = null;
        $publishedResult = null;
        if ($periodId !== null) {
            $assignment = $this->rows(
                "SELECT a.id AS assignment_id, u.full_name AS student_name,
                        u.username AS student_code, t.name AS topic_name,
                        p.name AS period_name, p.code AS period_code
                 FROM topic_assignments a
                 JOIN users u ON u.id = a.student_id
                 JOIN topics t ON t.id = a.topic_id
                 JOIN internship_periods p ON p.id = a.period_id
                 WHERE a.student_id = ? AND a.period_id = ? AND a.status = 'published'
                 ORDER BY a.id DESC LIMIT 1",
                [$studentId, $periodId]
            )[0] ?? null;

            if ($assignment) {
                $publishedResult = $this->rows(
                    "SELECT se.total_score AS supervisor_score,
                            re.total_score AS reviewer_score,
                            se.general_comment AS supervisor_comment,
                            re.general_comment AS reviewer_comment
                     FROM rubric_evaluations se
                     JOIN rubric_evaluations re
                         ON re.assignment_id = se.assignment_id
                         AND re.form_type = 'reviewer'
                     WHERE se.assignment_id = ?
                       AND se.form_type = 'supervisor'
                       AND se.status = 'published'
                       AND re.status = 'published'",
                    [(int)$assignment['assignment_id']]
                )[0] ?? null;
                if ($publishedResult !== null) {
                    $publishedResult['final_score'] = self::finalScore(
                        $publishedResult['supervisor_score'],
                        $publishedResult['reviewer_score']
                    );
                }
            }
        }

        return [
            'periods' => $periods,
            'selectedPeriodId' => $periodId,
            'assignment' => $assignment,
            'isPublished' => $publishedResult !== null,
            'publishedResult' => $publishedResult,
        ];
    }

    /** Cấu hình hiện tại của tỷ lệ điểm tổng kết (chưa có màn hình cấu hình; đổi tỷ lệ cần quyết định nghiệp vụ). */
    public const FINAL_SCORE_RULE = 'Cấu hình hiện tại: Điểm tổng hợp = 50% điểm GVHD + 50% điểm GVPB, làm tròn đến hai chữ số thập phân.';

    /**
     * Điểm tổng kết = 50% tổng phiếu GVHD + 50% tổng phiếu GVPB, làm tròn nửa lên đến hai chữ số thập phân.
     * Dùng chung cho quản lý kết quả, trang sinh viên và báo cáo thống kê.
     */
    public static function finalScore(mixed $supervisorScore, mixed $reviewerScore): string
    {
        return self::decimal(intdiv(self::hundredths($supervisorScore) + self::hundredths($reviewerScore) + 1, 2));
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
