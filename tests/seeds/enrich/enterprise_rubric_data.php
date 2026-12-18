<?php
declare(strict_types=1);

/**
 * Sinh phần dữ liệu mẫu cho phiếu đánh giá thực tập của doanh nghiệp (form_type = 'enterprise'), tất định:
 *  - mỗi đợt thực tập đã có bộ tiêu chí GVHD thì có một bộ tiêu chí doanh nghiệp cùng trạng thái (tổng trọng số 100%);
 *  - sinh viên đã được doanh nghiệp tiếp nhận (position_placements active/completed) và đã có phiếu GVHD hoàn thành
 *    thì có phiếu doanh nghiệp do đại diện đang hoạt động (id nhỏ nhất) chấm, trạng thái theo phiếu GVHD
 *    (khóa/công bố cùng lúc, vì quy trình khóa/công bố áp dụng cho mọi phiếu đã lập của hồ sơ).
 * Dùng: php enterprise_rubric_data.php <db_nạp_từ_01_và_02_chưa_có_phần_này> > phần_sql
 */
if (PHP_SAPI !== 'cli' || empty($argv[1])) { fwrite(STDERR, "Thiếu tên CSDL\n"); exit(1); }
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname={$argv[1]};charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$q = static fn($v): string => $v === null ? 'NULL' : $pdo->quote((string)$v);
// Thời điểm tương đối so với ngày nạp dữ liệu, giống phần còn lại của 02_seed_data.sql.
$at = static function (?string $ts) use ($pdo): string {
    if ($ts === null) {
        return 'NULL';
    }
    $days = (int)$pdo->query('SELECT DATEDIFF(' . $pdo->quote($ts) . ', CURDATE())')->fetchColumn();
    return "TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL $days DAY), '" . substr($ts, 11, 8) . "')";
};

$criteria = [
    ['DN1', 'Ý thức kỷ luật, chấp hành nội quy doanh nghiệp', 'Đi làm đúng giờ, tuân thủ quy định bảo mật và an toàn.', '20.00'],
    ['DN2', 'Mức độ hoàn thành nhiệm vụ được giao', 'Khối lượng và chất lượng công việc so với kế hoạch thực tập.', '35.00'],
    ['DN3', 'Kỹ năng chuyên môn và khả năng tự học', 'Áp dụng kiến thức, tiếp thu công nghệ, công cụ của doanh nghiệp.', '25.00'],
    ['DN4', 'Giao tiếp, làm việc nhóm và tinh thần cầu tiến', 'Phối hợp với người hướng dẫn và đồng nghiệp tại doanh nghiệp.', '20.00'],
];

$rubricId = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM rubrics')->fetchColumn();
$criterionId = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM rubric_criteria')->fetchColumn();
$evaluationId = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM rubric_evaluations')->fetchColumn();
$scoreId = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM rubric_evaluation_scores')->fetchColumn();

$sources = $pdo->query("SELECT r.* FROM rubrics r JOIN internship_periods p ON p.id = r.period_id
    WHERE p.type = 'internship' AND r.form_type = 'supervisor' ORDER BY r.period_id, r.id")->fetchAll();
$out = ['-- Bộ tiêu chí doanh nghiệp: ' . count($sources) . ' bộ (mỗi đợt thực tập một bộ, tổng trọng số 100%)'];
$byPeriod = [];
foreach ($sources as $s) {
    $rid = ++$rubricId;
    $byPeriod[(int)$s['period_id']] = ['id' => $rid, 'criteria' => []];
    $out[] = sprintf("INSERT INTO `rubrics` (`id`, `period_id`, `form_type`, `name`, `description`, `max_score`, `status`, `created_by`, `created_at`, `updated_at`) VALUES (%d,%d,'enterprise',%s,%s,10.00,%s,%s,%s,%s);",
        $rid, $s['period_id'], $q('Phiếu đánh giá thực tập của doanh nghiệp tiếp nhận'),
        $q('Người hướng dẫn tại doanh nghiệp đánh giá quá trình làm việc của sinh viên.'), $q($s['status']), $q($s['created_by']), $at($s['created_at']), $at($s['updated_at']));
    foreach ($criteria as $i => [$code, $title, $description, $weight]) {
        $cid = ++$criterionId;
        $byPeriod[(int)$s['period_id']]['criteria'][] = [$cid, $weight];
        $out[] = sprintf("INSERT INTO `rubric_criteria` (`id`, `rubric_id`, `code`, `title`, `description`, `weight`, `max_score`, `sort_order`) VALUES (%d,%d,%s,%s,%s,%s,10.00,%d);",
            $cid, $rid, $q($code), $q($title), $q($description), $weight, $i + 1);
    }
}

$cases = $pdo->query("SELECT a.id, a.period_id, se.status, se.created_at, se.updated_at, se.locked_at, se.locked_by, se.published_at,
        (SELECT MIN(er.user_id) FROM position_placements pp JOIN internship_positions ip ON ip.id = pp.position_id
           JOIN enterprise_representatives er ON er.enterprise_id = ip.enterprise_id AND er.status = 'active'
          WHERE pp.assignment_id = a.id AND pp.status IN ('active', 'completed')) AS representative
    FROM topic_assignments a JOIN rubric_evaluations se ON se.assignment_id = a.id AND se.form_type = 'supervisor'
    WHERE a.status = 'published' AND se.status IN ('submitted', 'locked', 'published') ORDER BY a.id")->fetchAll();
$evaluations = $scores = [];
foreach ($cases as $c) {
    if (!$c['representative'] || !isset($byPeriod[(int)$c['period_id']])) {
        continue;
    }
    $rubric = $byPeriod[(int)$c['period_id']];
    $eid = ++$evaluationId;
    $sum = 0;
    foreach ($rubric['criteria'] as [$cid, $weight]) {
        $score = 650 + crc32("enterprise:{$c['id']}:$cid") % 326; // 6.50 – 9.75
        $score -= $score % 25;
        $sum += $score * (int)round((float)$weight * 100);
        $scores[] = sprintf("INSERT INTO `rubric_evaluation_scores` (`id`, `evaluation_id`, `criterion_id`, `score`, `weight_snapshot`, `max_score_snapshot`, `comment`, `created_at`, `updated_at`) VALUES (%d,%d,%d,%s,%s,10.00,NULL,%s,%s);",
            ++$scoreId, $eid, $cid, sprintf('%d.%02d', intdiv($score, 100), $score % 100), $weight, $at($c['created_at']), $at($c['updated_at']));
    }
    $total = intdiv($sum + 5000, 10000);
    $comment = $total >= 850 ? 'Sinh viên chủ động, hoàn thành tốt nhiệm vụ; doanh nghiệp sẵn sàng tiếp nhận làm việc chính thức.'
        : ($total >= 750 ? 'Sinh viên hoàn thành nhiệm vụ được giao, tác phong làm việc tốt.' : 'Sinh viên hoàn thành nhiệm vụ cơ bản, cần chủ động hơn trong công việc.');
    $evaluations[] = sprintf("INSERT INTO `rubric_evaluations` (`id`, `assignment_id`, `rubric_id`, `form_type`, `evaluator_id`, `total_score`, `general_comment`, `status`, `locked_at`, `locked_by`, `published_at`, `created_at`, `updated_at`) VALUES (%d,%d,%d,'enterprise',%d,%s,%s,%s,%s,%s,%s,%s,%s);",
        $eid, $c['id'], $rubric['id'], $c['representative'], sprintf('%d.%02d', intdiv($total, 100), $total % 100), $q($comment), $q($c['status']),
        $at($c['locked_at']), $q($c['locked_by']), $at($c['published_at']), $at($c['created_at']), $at($c['updated_at']));
}
$out[] = '-- Phiếu đánh giá của doanh nghiệp: ' . count($evaluations) . ' phiếu (sinh viên đã được doanh nghiệp tiếp nhận và đã có phiếu GVHD hoàn thành)';
echo "\n-- ==============================================================================\n";
echo "-- ĐÁNH GIÁ THỰC TẬP CỦA DOANH NGHIỆP (Rubric form_type = 'enterprise')\n";
echo "-- Sinh bởi tests/seeds/enrich/enterprise_rubric_data.php (tất định).\n";
echo "-- ==============================================================================\n";
echo implode("\n", array_merge($out, $evaluations, $scores)), "\n";
