<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\InternshipPeriod;
use App\Models\TopicWish;
use App\Services\ProjectMatchingService;
use InvalidArgumentException;

final class ProjectMatchingController extends Controller
{
    public function index(): void
    {
        AuthController::requireRole('student','lecturer','department_head','admin');
        $role = $this->mode();
        if (in_array($role, ['department_head', 'admin'], true)) {
            // Quản trị viên và Trưởng bộ môn dùng trang gộp "Phân công đề tài"; giữ đợt, tab và bộ lọc của URL cũ.
            $query = [];
            $period = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT);
            if ($period) {
                $query['period_id'] = $period;
            } else {
                $query['type'] = InternshipPeriod::TYPE_GRADUATION_PROJECT;
            }
            foreach (['tab', 'keyword', 'status'] as $key) {
                if (is_string($_GET[$key] ?? null) && $_GET[$key] !== '') {
                    $query[$key] = mb_substr($_GET[$key], 0, 100);
                }
            }
            AuthController::go('/assignments?' . http_build_query($query));
        }
        $periods = InternshipPeriod::visibleTo(AuthController::roles(), ['type' => 'graduation_project']);
        $defaultPeriods = $periods;
        if ($role === 'student') {
            $stmt = Database::getConnection()->prepare('SELECT period_id FROM project_eligible_students WHERE student_id=?
                UNION SELECT period_id FROM topic_assignments WHERE student_id=?
                UNION SELECT period_id FROM topic_wishes WHERE student_id=?');
            $stmt->execute(array_fill(0, 3, (int)AuthController::id()));
            $ownPeriods = array_fill_keys($stmt->fetchAll(\PDO::FETCH_COLUMN), true);
            $defaultPeriods = array_values(array_filter($periods, static fn(array $p): bool => isset($ownPeriods[(int)$p['id']])));
        }
        $period = filter_var($_GET['period_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if ($period && !in_array($period, array_map('intval', array_column($periods, 'id')), true)) {
            http_response_code(404);
            return;
        }
        if (!$period) {
            $selected = InternshipPeriod::defaultFor($defaultPeriods, (int)AuthController::id(), AuthController::roles());
            $period = (int)($selected['id'] ?? 0);
        }
        $pdo = Database::getConnection();
        $service = new ProjectMatchingService($pdo);
        $s = $period ? $service->snapshot($period) : [];
        if ($period && ($s['period'][0]['type'] ?? '') !== 'graduation_project') {
            http_response_code(404);
            return;
        }

        $actor = (int)AuthController::id();
        $input = $s ? ProjectMatchingService::inputs($s) : [];
        $run = $role === 'department_head' && $period ? ($service->rows(
            'SELECT * FROM project_matching_runs WHERE period_id=? ORDER BY id DESC LIMIT 1', [$period]
        )[0] ?? null) : null;
        $requests = $period && in_array($role, ['lecturer','department_head'], true) ? array_column(
            $service->rows('SELECT lecturer_id,requested_slots FROM project_quota_requests WHERE period_id=?', [$period]),
            'requested_slots', 'lecturer_id'
        ) : [];
        $profile = $input['profiles'][$role][$actor] ?? [];
        if (!$period && in_array($role, ['student','lecturer'], true)) {
            $row = $service->rows('SELECT fields FROM project_profiles WHERE user_id=? AND kind=?', [$actor, $role])[0] ?? [];
            $profile = json_decode($row['fields'] ?? '{}', true);
        }
        $preferredLecturers = $s ? ProjectMatchingService::preferredLecturers($s) : [];
        $rawProfile = $profile;
        foreach ($s['profiles'] ?? [] as $row) {
            if ($row['kind'] === 'student' && (int)$row['user_id'] === $actor) {
                $rawProfile = json_decode($row['fields'], true, 512, JSON_THROW_ON_ERROR);
                break;
            }
        }
        $preferredState = ProjectMatchingService::preferredLecturerState($rawProfile, $period, $preferredLecturers);
        $canEditPreferred = $role === 'student' && $s && ProjectMatchingService::canEditPreferredLecturer($s, $input, $actor);
        $this->render('project_matching/index', compact('periods','period','role','s','input','run','actor','profile','requests') + [
            'preferredLecturers' => $preferredLecturers, 'preferredState' => $preferredState, 'canEditPreferred' => $canEditPreferred,
            'topicSlotRequests' => $period && $role === 'lecturer' ? $service->topicSlotRequests($period) : [],
            'topicSlotRequestsReady' => $service->topicSlotRequestsReady(),
            'suggestions' => $s ? $this->suggestions($input) : [],
            'exceptionIds' => $role === 'department_head' && $period ? $service->exceptionIds($period) : [],
            'exceptionsReady' => $service->exceptionsReady(),
            'reviewerForms' => $role === 'department_head' && $period
                ? \App\Models\TopicAssignment::reviewerEvaluationStatuses($pdo, $period)
                : [],
            'csrf' => AuthController::csrfToken(),
            'error' => AuthController::pullFlash('error'),
            'success' => AuthController::pullFlash('success'),
        ]);
    }

    public function store(): void
    {
        AuthController::requireRole('student','lecturer','department_head');
        if (!AuthController::verifyCsrf()) {
            http_response_code(403);
            return;
        }
        $role = $this->mode();
        $actor = (int)AuthController::id();
        $period = 0;
        $action = $_POST['action'] ?? '';
        $service = new ProjectMatchingService(Database::getConnection());

        try {
            $period = $this->integer('period_id', 0);
            if ($period && !InternshipPeriod::canViewDrafts(AuthController::roles())
                && (InternshipPeriod::findById($period)['status'] ?? '') === InternshipPeriod::STATUS_DRAFT) {
                throw new InvalidArgumentException('Đợt này chưa được mở để sử dụng.');
            }
            if ($action === 'profile' && in_array($role, ['student','lecturer'], true)) {
                $pdo = Database::getConnection();
                $pdo->beginTransaction();
                try {
                    // Khóa đợt trước, đọc lại tư cách SV/đề tài/chỉ tiêu trong cùng giao dịch với lần lưu.
                    if ($period) $service->rows('SELECT id FROM internship_periods WHERE id=? FOR UPDATE', [$period]);
                    $s = $period ? $service->snapshot($period) : [];
                    $input = $s ? ProjectMatchingService::inputs($s) : [];
                    // Chỉ ghi các mục có trên biểu mẫu; mục không gửi (ví dụ Từ khóa cũ) được giữ nguyên để tương thích dữ liệu.
                    $old = $service->rows('SELECT fields FROM project_profiles WHERE user_id=? AND kind=? FOR UPDATE', [$actor, $role])[0]['fields'] ?? '{}';
                    $fields = (array)(json_decode($old, true) ?: []);
                    $posted = array_values(array_filter(['fields','skills','technology','keywords','research'],
                        static fn(string $key): bool => array_key_exists($key, $_POST)));
                    $fields = $this->fields($posted) + $fields;
                    if (in_array('research', $posted, true)) {
                        // Giữ nguyên câu chữ để hiển thị lại; 'research' (nhãn) vẫn được lưu như cũ cho thuật toán gợi ý.
                        $fields['research_text'] = $this->value('research', 1000);
                    }
                    if ($role === 'student' && array_key_exists('known', $_POST)) {
                        // "Kỹ năng/công nghệ đã biết" là một danh sách; tách theo danh mục đề tài để thuật toán đọc như trước:
                        // mục là công nghệ của đề tài → technology; còn lại (kể cả mục tự nhập) → skills. Không tự suy ra từ lĩnh vực.
                        $known = ProjectMatchingService::labels($this->value('known', 1000));
                        $techKeys = [];
                        foreach (($s ? ProjectMatchingService::inputs($s)['topics'] : []) as $topic) {
                            foreach ($topic['metadata']['technology'] ?? [] as $label) {
                                $techKeys[ProjectMatchingService::labelKey($label)] = true;
                            }
                        }
                        $fields['technology'] = array_values(array_filter($known, static fn(string $l): bool => isset($techKeys[ProjectMatchingService::labelKey($l)])));
                        $fields['skills'] = array_values(array_filter($known, static fn(string $l): bool => !isset($techKeys[ProjectMatchingService::labelKey($l)])));
                    }
                    if ($role === 'student' && array_key_exists('preferred_lecturer', $_POST)) {
                        $preferred = $this->integer('preferred_lecturer', 0);
                        $reason = $period ? ProjectMatchingService::registrationBlockReason($s, $input, $actor) : 'Bạn chưa tham gia đợt đồ án nào để lựa chọn giảng viên theo đợt.';
                        if ($reason !== null) throw new InvalidArgumentException($reason);
                        $lecturers = ProjectMatchingService::preferredLecturers($s);
                        if ($preferred && !isset($lecturers[$preferred])) {
                            throw new InvalidArgumentException('Giảng viên mong muốn hướng dẫn không hợp lệ: cần tài khoản hoạt động, đề tài đã duyệt và chỉ tiêu hướng dẫn trong đúng đợt.');
                        }
                        $byPeriod = is_array($fields['preferred_lecturers_by_period'] ?? null) ? $fields['preferred_lecturers_by_period'] : [];
                        $byPeriod[(string)$period] = $preferred;
                        $fields['preferred_lecturers_by_period'] = $byPeriod;
                    }
                    $service->write('INSERT INTO project_profiles (user_id,kind,fields) VALUES (?,?,?)
                        ON DUPLICATE KEY UPDATE fields=VALUES(fields)', [$actor, $role, $this->json($fields)]);
                    $pdo->commit();
                } finally {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                }
            } elseif ($role === 'department_head' && $action === 'preview') {
                $release = ($_POST['release_manual'] ?? '') === '1';
                if ($release && ($_POST['confirm_release'] ?? '') !== '1') {
                    throw new InvalidArgumentException('Cần xác nhận rõ việc đưa bản nháp thủ công chưa khóa vào tái tối ưu.');
                }
                $service->run($period, $actor, $release);
            } elseif ($role === 'department_head' && in_array($action, ['approve','publish'], true)) {
                $service->transition($period, $this->integer('run_id'), $action, $actor);
            } else {
                $service->transaction($period, function () use ($service, $period, $role, $actor, $action): void {
                    $s = $service->snapshot($period);
                    $input = ProjectMatchingService::inputs($s);
                    if ($role === 'student' && $action === 'choices') {
                        $this->saveChoices($service, $s, $input, $actor, $period);
                    } elseif ($role === 'lecturer' && $action === 'quota_request') {
                        $slots = $this->integer('slots', 0);
                        if ($slots > 65535) {
                            throw new InvalidArgumentException('Chỉ tiêu tối đa là 65535.');
                        }
                        $service->write('INSERT INTO project_quota_requests VALUES (?,?,?)
                            ON DUPLICATE KEY UPDATE requested_slots=VALUES(requested_slots)', [$period, $actor, $slots]);
                    } elseif ($role === 'lecturer' && $action === 'topic_slots') {
                        // Đề xuất số sinh viên cho đề tài do chính giảng viên hướng dẫn; không đổi giới hạn đã duyệt của đề tài.
                        if (!$service->topicSlotRequestsReady()) {
                            throw new InvalidArgumentException('Chức năng đề xuất theo đề tài chưa được kích hoạt trên hệ thống.');
                        }
                        $id = $this->integer('topic_id');
                        if ((int)($input['topics'][$id]['supervisor_id'] ?? 0) !== $actor) {
                            throw new InvalidArgumentException('Bạn chỉ được đề xuất cho đề tài mình hướng dẫn trong đợt này.');
                        }
                        $raw = $_POST['slots'] ?? '';
                        if ($raw === '' || $raw === null) {
                            $service->write('DELETE FROM project_topic_slot_requests WHERE period_id=? AND topic_id=?', [$period, $id]);
                        } else {
                            $slots = $this->integer('slots', 0);
                            if ($slots < 1 || $slots > 50) {
                                throw new InvalidArgumentException('Số sinh viên đề xuất cho một đề tài phải từ 1 đến 50.');
                            }
                            $service->write('INSERT INTO project_topic_slot_requests (period_id,topic_id,lecturer_id,requested_slots) VALUES (?,?,?,?)
                                ON DUPLICATE KEY UPDATE lecturer_id=VALUES(lecturer_id), requested_slots=VALUES(requested_slots)', [$period, $id, $actor, $slots]);
                        }
                    } elseif ($action === 'review' && in_array($role, ['lecturer','department_head'], true)) {
                        $this->review($service, $s, $input, $actor, $role);
                    } elseif ($role === 'lecturer' && $action === 'topic') {
                        $id = $this->integer('topic_id');
                        if ((int)($input['topics'][$id]['supervisor_id'] ?? 0) !== $actor) {
                            throw new InvalidArgumentException('Đề tài không thuộc phạm vi hướng dẫn.');
                        }
                        $service->write('UPDATE project_topic_details SET fields=? WHERE topic_id=?', [
                            $this->json($this->fields(['fields','keywords','technology','skills','requirements','difficulty'])), $id,
                        ]);
                    } elseif ($role === 'department_head') {
                        $this->manage($service, $s, $input, $period, $actor, $action);
                    } else {
                        throw new InvalidArgumentException('Thao tác không hợp lệ với vai trò hiện tại.');
                    }
                });
            }
            AuthController::setFlash('success', match ($action) {
                'profile' => 'Đã lưu hồ sơ.',
                'topic_slots' => 'Đã cập nhật đề xuất số sinh viên của đề tài.',
                'quota_request' => 'Đã gửi đề xuất tổng chỉ tiêu.',
                'choices' => 'Đã lưu lựa chọn đề tài.',
                'review' => 'Đã lưu đánh giá.',
                'topic' => 'Đã lưu thông tin đề tài.',
                default => 'Đã lưu thao tác.',
            });
        } catch (InvalidArgumentException $exception) {
            if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo $this->json(['error' => $exception->getMessage()]);
                return;
            }
            AuthController::setFlash('error', $exception->getMessage());
        }
        if ($role === 'department_head') {
            $tab = match ($action) {
                'eligible', 'review' => 'wishes',
                'quota', 'supervisor' => 'lecturers',
                default => 'results',
            };
            AuthController::go('/assignments?period_id=' . $period . '&tab=' . $tab);
        }
        AuthController::go('/project-matching?period_id=' . $period . '&mode=' . $role);
    }

    /**
     * Dữ liệu đồ án cho trang gộp "Phân công đề tài" (chỉ đọc; không ghi CSDL).
     * $canEdit chỉ quyết định phần hiển thị thao tác; mọi POST vẫn qua store() và kiểm tra quyền Trưởng bộ môn.
     */
    public static function hubData(int $period, bool $canEdit): array
    {
        $pdo = Database::getConnection();
        $service = new ProjectMatchingService($pdo);
        $s = $service->snapshot($period);
        $input = ProjectMatchingService::inputs($s);
        return [
            's' => $s,
            'input' => $input,
            'role' => $canEdit ? 'department_head' : 'admin',
            'actor' => (int)AuthController::id(),
            'run' => $canEdit ? ($service->rows(
                'SELECT * FROM project_matching_runs WHERE period_id=? ORDER BY id DESC LIMIT 1', [$period]
            )[0] ?? null) : null,
            'requests' => array_map('intval', array_column(
                $service->rows('SELECT lecturer_id,requested_slots FROM project_quota_requests WHERE period_id=?', [$period]),
                'requested_slots', 'lecturer_id'
            )),
            'exceptionIds' => $service->exceptionIds($period),
            'exceptionsReady' => $service->exceptionsReady(),
            'topicSlotRequests' => $service->topicSlotRequests($period),
            'reviewerForms' => \App\Models\TopicAssignment::reviewerEvaluationStatuses($pdo, $period),
            'csrf' => AuthController::csrfToken(),
        ];
    }

    private function saveChoices(ProjectMatchingService $service, array $s, array $input, int $actor, int $period): void
    {
        $reason = ProjectMatchingService::registrationBlockReason($s, $input, $actor);
        if ($reason !== null) throw new InvalidArgumentException($reason);
        $wishes = $topics = [];
        for ($i = 1; $i <= 3; $i++) {
            $id = $this->integer('wish_' . $i, 0);
            if ($id) {
                if (!isset($input['topics'][$id]) || isset($topics[$id]) || count($wishes) !== $i - 1) {
                    throw new InvalidArgumentException('Chọn đề tài hợp lệ, không trùng và theo thứ tự NV1–NV3.');
                }
                $topics[$id] = true;
                $wishes[] = ['topic_id' => $id, 'priority' => $i];
            }
        }
        $fallbacks = $_POST['fallbacks'] ?? [];
        if (!is_array($fallbacks) || count($fallbacks) > 20) {
            throw new InvalidArgumentException('Chọn tối đa 20 phương án dự phòng.');
        }
        $consent = [];
        foreach ($fallbacks as $id) {
            $id = filter_var($id, FILTER_VALIDATE_INT);
            if (!$id || !isset($input['topics'][$id]) || isset($topics[$id]) || isset($consent[$id])) {
                throw new InvalidArgumentException('Đề tài dự phòng không hợp lệ hoặc bị trùng.');
            }
            $consent[$id] = true;
        }
        if ($consent && ($_POST['consent'] ?? '') !== '1') {
            throw new InvalidArgumentException('Hãy xác nhận đồng ý sử dụng đề tài dự phòng đã chọn.');
        }
        if ($wishes) {
            TopicWish::saveWishes($actor, $period, $wishes);
        } else {
            $service->write('DELETE FROM topic_wishes WHERE period_id=? AND student_id=?', [$period, $actor]);
        }
        // A retained topic keeps its original timestamp. A newly added topic
        // or one restored after removal receives the current timestamp.
        foreach ($s['wishes'] as $row) {
            if ((int)$row['student_id'] === $actor && isset($topics[(int)$row['topic_id']])) {
                $service->write('UPDATE topic_wishes SET created_at=?,status=? WHERE period_id=? AND student_id=? AND topic_id=?',
                    [$row['created_at'], $row['status'], $period, $actor, (int)$row['topic_id']]);
            }
        }
        foreach ($s['fallbacks'] as $row) {
            if ((int)$row['student_id'] === $actor && !isset($consent[(int)$row['topic_id']])) {
                $service->write('DELETE FROM project_fallbacks WHERE period_id=? AND student_id=? AND topic_id=?',
                    [$period, $actor, (int)$row['topic_id']]);
            }
        }
        foreach (array_keys($consent) as $id) {
            $service->write('INSERT INTO project_fallbacks (period_id,student_id,topic_id) VALUES (?,?,?)
                ON DUPLICATE KEY UPDATE topic_id=VALUES(topic_id)', [$period, $actor, $id]);
        }
    }

    private function review(ProjectMatchingService $service, array $s, array $input, int $actor, string $role): void
    {
        $topic = $this->integer('topic_id');
        $student = $this->integer('student_id');
        $supervisor = (int)($input['topics'][$topic]['supervisor_id'] ?? 0);
        $decision = $_POST['decision'] ?? '';
        $rank = $this->integer('rank', 0);
        $reason = $this->value('reason', 255);
        $allowed = $role === 'lecturer' ? ['accepted','low','rejected','pending'] : ['confirmed'];
        $hasChoice = false;
        foreach (array_merge($s['wishes'], $s['fallbacks']) as $row) {
            if ((int)$row['student_id'] === $student && (int)$row['topic_id'] === $topic) {
                $hasChoice = true;
                break;
            }
        }
        $old = $input['preferences'][$student][$topic] ?? [];
        if (!$supervisor || !$hasChoice || !in_array($student, $input['eligible'], true) || !in_array($decision, $allowed, true)
            || ($role === 'lecturer' && $supervisor !== $actor) || ($role === 'department_head' && $old)
            || $rank > 10000 || (($decision === 'rejected' || $decision === 'confirmed') && $reason === '')) {
            throw new InvalidArgumentException('Kiểm tra quyền phụ trách, trạng thái lựa chọn và lý do xác nhận hoặc từ chối.');
        }
        if ($decision === 'pending') {
            $service->write('DELETE FROM project_preferences WHERE topic_id=? AND student_id=?', [$topic, $student]);
            return;
        }
        $service->write('INSERT INTO project_preferences VALUES (?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE lecturer_id=VALUES(lecturer_id),decision=VALUES(decision),
            preference_rank=VALUES(preference_rank),reason=VALUES(reason)',
            [$topic, $student, $supervisor, $decision, $decision === 'confirmed' ? 0 : $rank, $reason]);
    }

    private function manage(ProjectMatchingService $service, array $s, array $input, int $period, int $actor, mixed $action): void
    {
        if ($action === 'eligible') {
            $id = $this->integer('student_id');
            if (!isset($input['users']['student'][$id]) || isset($input['fixed'][$id])) {
                throw new InvalidArgumentException('Chọn sinh viên đang hoạt động và chưa có phân công cố định.');
            }
            if (($_POST['remove'] ?? '') === '1') {
                $service->write('DELETE FROM project_eligible_students WHERE period_id=? AND student_id=?', [$period, $id]);
            } else {
                $service->write('INSERT INTO project_eligible_students VALUES (?,?) ON DUPLICATE KEY UPDATE student_id=VALUES(student_id)', [$period, $id]);
            }
            return;
        }
        if ($action === 'quota' || $action === 'supervisor') {
            $lecturer = $this->integer('lecturer_id');
            if (!isset($input['users']['lecturer'][$lecturer])) {
                throw new InvalidArgumentException('Chọn giảng viên đang hoạt động.');
            }
            if ($action === 'quota') {
                $slots = $this->integer('slots', 0);
                if ($slots > 65535) {
                    throw new InvalidArgumentException('Chỉ tiêu tối đa là 65535.');
                }
                $service->write('INSERT INTO project_supervisor_quotas VALUES (?,?,?) ON DUPLICATE KEY UPDATE slots=VALUES(slots)', [$period, $lecturer, $slots]);
                return;
            }
            $id = $this->integer('topic_id');
            if (!in_array($id, array_map('intval', array_column($s['topics'], 'id')), true)) {
                throw new InvalidArgumentException('Đề tài không thuộc đợt.');
            }
            $service->write('INSERT INTO project_topic_details VALUES (?,?,?) ON DUPLICATE KEY UPDATE supervisor_id=VALUES(supervisor_id)',
                [$id, $lecturer, '{}']);
            return;
        }
        $student = $this->integer('student_id');
        if ($action === 'exception') {
            $reason = is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '';
            $id = $service->assignException($s, $input, $period, $student, $this->integer('topic_id'),
                $this->integer('lecturer_id'), $reason, $actor);
            \App\Models\AuditLog::event('assignment_exception', 'assignment', $id, true,
                'Phân công ngoại lệ (không theo nguyện vọng): ' . mb_substr(trim($reason), 0, 200), 'department_head');
            return;
        }
        if ($action === 'manual') {
            $topic = $this->integer('topic_id');
            $row = $input['details'][$student][$topic] ?? null;
            if (isset($input['fixed'][$student]) && !isset($input['protected'][$student])) {
                // Điều chỉnh lại bản nháp thủ công của chính sinh viên: trả lại suất đang giữ trước khi kiểm tra.
                $own = $input['fixed'][$student];
                $input['topicRemaining'][(int)$own['topic_id']] = ($input['topicRemaining'][(int)$own['topic_id']] ?? 0) + 1;
                $input['remaining'][(int)$own['lecturer_id']] = ($input['remaining'][(int)$own['lecturer_id']] ?? 0) + 1;
            }
            if (!$row || isset($input['protected'][$student]) || ($input['topicRemaining'][$topic] ?? 0) <= 0
                || ($input['remaining'][$row['lecturer_id']] ?? 0) <= 0) {
                throw new InvalidArgumentException('Cặp đề tài không hợp lệ, đã khóa hoặc hết chỉ tiêu.');
            }
            // Reserve existing tentative rows when checking a single placement.
            foreach ($s['assignments'] as $existing) {
                if ((int)$existing['student_id'] === $student || isset($input['fixed'][(int)$existing['student_id']])
                    || $existing['status'] !== 'draft') {
                    continue;
                }
                $input['topicRemaining'][(int)$existing['topic_id']] = ($input['topicRemaining'][(int)$existing['topic_id']] ?? 0) - 1;
                $input['remaining'][(int)$existing['lecturer_id']] = ($input['remaining'][(int)$existing['lecturer_id']] ?? 0) - 1;
            }
            if ($input['topicRemaining'][$topic] <= 0 || $input['remaining'][$row['lecturer_id']] <= 0) {
                throw new InvalidArgumentException('Phương án hiện có đã dùng hết chỉ tiêu.');
            }
            $service->saveDraft($period, $student, $row, $actor, 'manual');
            return;
        }
        if (in_array($action, ['lock','unlock','cancel'], true)) {
            foreach ($s['assignments'] as $row) {
                if ((int)$row['student_id'] !== $student || $row['status'] !== 'draft') {
                    continue;
                }
                if ($action === 'lock') {
                    if (!isset($input['details'][$student][(int)$row['topic_id']])) {
                        throw new InvalidArgumentException('Chỉ khóa bản nháp còn là lựa chọn hợp lệ.');
                    }
                    $service->write('INSERT INTO project_assignment_locks VALUES (?) ON DUPLICATE KEY UPDATE assignment_id=VALUES(assignment_id)', [(int)$row['id']]);
                } elseif ($action === 'unlock') {
                    $service->write('DELETE FROM project_assignment_locks WHERE assignment_id=?', [(int)$row['id']]);
                } elseif (!isset($input['protected'][$student])) {
                    $service->write("UPDATE topic_assignments SET status='cancelled' WHERE id=?", [(int)$row['id']]);
                } else {
                    throw new InvalidArgumentException('Phân công có khóa hoặc lịch sử cần giữ.');
                }
                return;
            }
        }
        throw new InvalidArgumentException('Không tìm thấy bản ghi phù hợp để cập nhật.');
    }

    /**
     * Gợi ý cho ô chọn nhiều: lấy từ đề tài đồ án đã duyệt của đợt (người dùng được xem) và lĩnh vực giảng viên đã khai báo.
     */
    private function suggestions(array $input): array
    {
        $bag = ['fields' => [], 'known' => [], 'technology' => []];
        $add = static function (string $kind, array $labels) use (&$bag): void {
            foreach ($labels as $label) {
                $key = ProjectMatchingService::labelKey((string)$label);
                if ($key !== '' && !isset($bag[$kind][$key])) {
                    $bag[$kind][$key] = (string)$label;
                }
            }
        };
        foreach ($input['topics'] ?? [] as $topic) {
            $meta = $topic['metadata'] ?? [];
            $add('fields', $meta['fields'] ?? []);
            $add('known', array_merge($meta['skills'] ?? [], $meta['technology'] ?? [], $meta['requirements'] ?? []));
            $add('technology', array_merge($meta['technology'] ?? [], $meta['skills'] ?? []));
        }
        foreach ($input['profiles']['lecturer'] ?? [] as $profile) {
            $add('fields', $profile['fields'] ?? []);
        }
        foreach ($bag as &$items) {
            $items = array_values($items);
            sort($items, SORT_STRING | SORT_FLAG_CASE);
        }
        return $bag;
    }

    private function mode(): string
    {
        $mode = $_POST['mode'] ?? $_GET['mode'] ?? '';
        if (is_string($mode) && in_array($mode, ['student','lecturer','department_head','admin'], true) && AuthController::hasRole($mode)) {
            return $mode;
        }
        foreach (['department_head','lecturer','student','admin'] as $role) {
            if (AuthController::hasRole($role)) {
                return $role;
            }
        }
        throw new InvalidArgumentException('Không có vai trò hợp lệ.');
    }

    private function integer(string $key, ?int $default = null): int
    {
        $value = $_POST[$key] ?? $default;
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < ($default === 0 ? 0 : 1)) {
            throw new InvalidArgumentException('Giá trị không hợp lệ: ' . $key);
        }
        return $id;
    }

    private function value(string $key, int $limit): string
    {
        $value = $_POST[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit) {
            throw new InvalidArgumentException('Dữ liệu văn bản không hợp lệ: ' . $key);
        }
        return trim($value);
    }

    private function fields(array $keys): array
    {
        $fields = [];
        foreach ($keys as $key) {
            $fields[$key] = ProjectMatchingService::labels($this->value($key, 1000));
        }
        return $fields;
    }

    private function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
