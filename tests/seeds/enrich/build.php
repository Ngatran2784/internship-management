<?php
declare(strict_types=1);
/**
 * Trình sinh bộ hồ sơ nghiệp vụ mở rộng (công cụ nội bộ, không phải tệp cài đặt).
 * Chạy trên cơ sở dữ liệu cách ly: INTERNSHIP_TEST_DB=internship_roles_xxx php tests/seeds/enrich/build.php
 * Mọi ngày giờ tính tương đối theo ngày chạy. Kết quả phân công do chính bộ giải của ứng dụng tạo ra.
 */
use App\Core\Database;
use App\Services\ProjectMatchingService;
use App\Services\TopicMatchingService;

if (PHP_SAPI !== 'cli' || !preg_match('/^internship_roles_[a-z0-9_]+$/D', getenv('INTERNSHIP_TEST_DB') ?: '')) {
    fwrite(STDERR, "Chỉ chạy trên cơ sở dữ liệu cách ly (INTERNSHIP_TEST_DB=internship_roles_...).\n");
    exit(1);
}
require dirname(__DIR__, 3) . '/public/index.php';
require __DIR__ . '/text.php';
$B = require __DIR__ . '/bank_topics.php';
$P = require __DIR__ . '/bank_people.php';
$pdo = Database::getConnection();
mt_srand(20261213);

// ------------------------------------------------------------------ tiện ích
$TODAY = strtotime(date('Y-m-d'));
function D(int $off, string $time = '00:00:00'): string { global $TODAY; return date('Y-m-d', strtotime(($off >= 0 ? '+' : '') . $off . ' days', $TODAY)) . ' ' . $time; }
function DT(int $off): string { return substr(D($off), 0, 10); }
function tm(): string { return sprintf('%02d:%02d:%02d', mt_rand(7, 20), mt_rand(0, 59), mt_rand(0, 59)); }
function pick(array $a) { return $a[mt_rand(0, count($a) - 1)]; }
function chance(int $pct): bool { return mt_rand(1, 100) <= $pct; }
function ins(string $table, array $row): int
{
    global $pdo;
    $cols = array_keys($row);
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($row));
    return (int)$pdo->lastInsertId();
}
function q(string $sql, array $p = []): array { global $pdo; $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_ASSOC); }
function ex(string $sql, array $p = []): void { global $pdo; $pdo->prepare($sql)->execute($p); }
function ascii(string $s): string
{
    $from = 'àáảãạăằắẳẵặâầấẩẫậèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ';
    $to   = 'aaaaaaaaaaaaaaaaaeeeeeeeeeeeiiiiiooooooooooooooooouuuuuuuuuuuyyyyyd';
    $s = mb_strtolower($s);
    $out = '';
    foreach (mb_str_split($s) as $ch) { $i = mb_strpos($from, $ch); $out .= $i === false ? $ch : mb_substr($to, $i, 1); }
    return preg_replace('/[^a-z0-9]+/', '', $out);
}
function hundredths(float|string $v): int { return (int)round(((float)$v) * 100); }
function dec(int $h): string { return sprintf('%d.%02d', intdiv($h, 100), $h % 100); }

$existingNames = array_column(q('SELECT full_name FROM users'), 'full_name');
$usedNames = array_fill_keys($existingNames, true);
function person(bool $female): string
{
    global $P, $usedNames;
    for ($i = 0; $i < 500; $i++) {
        $n = pick($P['surnames']) . ' ' . pick($female ? $P['female_mid'] : $P['male_mid']) . ' ' . pick($female ? $P['female_given'] : $P['male_given']);
        if (!isset($usedNames[$n])) { $usedNames[$n] = true; return $n; }
    }
    throw new RuntimeException('Hết tổ hợp tên');
}

if (q("SELECT 1 FROM internship_periods WHERE code='TT2526-HK2'")) { fwrite(STDERR, "Bộ hồ sơ đã được nạp trên cơ sở dữ liệu này.\n"); exit(1); }
$role = array_column(q('SELECT name,id FROM roles'), 'id', 'name');
if (count($role) !== 5) { throw new RuntimeException('Cần đúng 5 vai trò'); }
$PW = password_hash('Cnpm@2026', PASSWORD_BCRYPT);
$phoneN = 0;
function phone(): string { global $phoneN; $phoneN++; return '09' . sprintf('%08d', 31000000 + $phoneN * 7919 % 68000000); }
function mkUser(string $username, string $email, string $name, string $roleName, int $createdOff): int
{
    global $role, $PW;
    $id = ins('users', ['username' => $username, 'email' => $email, 'password' => $PW, 'full_name' => $name, 'phone' => phone(), 'status' => 1,
        'created_at' => D($createdOff, tm()), 'updated_at' => D($createdOff, tm())]);
    ins('user_roles', ['user_id' => $id, 'role_id' => $role[$roleName], 'assigned_at' => D($createdOff, tm())]);
    return $id;
}
function setProfile(int $uid, string $kind, array $fields): void
{
    ins('project_profiles', ['user_id' => $uid, 'kind' => $kind, 'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE)]);
}

$DOM = $B['domains'];
$domKeys = array_keys($DOM);
$stat = [];

// ------------------------------------------------------------------ A. tài khoản
$admins = [];
foreach ([['QT01', 'Quản trị hệ thống chính'], ['QT02', 'Quản trị dữ liệu và tài khoản']] as $i => [$u, $d]) {
    $admins[] = mkUser($u, strtolower($u) . '@khoacntt.edu.vn', person($i === 1), 'admin', -400 + $i);
}
$heads = [];   // dept => id
$deptOfUser = [];
foreach ($B['departments'] as $di => $dep) {
    $name = person($di % 2 === 0);
    $id = mkUser(sprintf('TBM%02d', $di), sprintf('tbm%02d@khoacntt.edu.vn', $di), $name, 'department_head', -380);
    $heads[$di] = $id;
    $deptOfUser[$id] = $di;
}
$lect = [];     // id => ['id','dept','dom','dom2','name','degree']
$lecByDom = array_fill_keys($domKeys, []);
for ($i = 1; $i <= 40; $i++) {
    $dept = (($i - 1) % 5) + 1;
    $doms = $B['departments'][$dept]['domains'];
    $dom = $doms[intdiv($i - 1, 5) % count($doms)];
    $dom2 = $doms[(intdiv($i - 1, 5) + 1) % count($doms)];
    $name = person($i % 3 === 0);
    $degree = pick($P['degrees']);
    $id = mkUser(sprintf('GV%04d', $i), sprintf('gv%04d@gv.khoacntt.edu.vn', $i), $name, 'lecturer', -360 + $i);
    $lect[$id] = ['id' => $id, 'dept' => $dept, 'dom' => $dom, 'dom2' => $dom2, 'name' => $name, 'degree' => $degree];
    $lecByDom[$dom][] = $id;
    if ($dom2 !== $dom) { $lecByDom[$dom2][] = $id; }
    $d = $DOM[$dom];
    setProfile($id, 'lecturer', [
        'fields' => [$d['label'], $DOM[$dom2]['label']],
        'technology' => array_slice($d['tech'], 0, 3),
        'skills' => array_slice($d['skills'], 0, 3),
        'keywords' => array_slice($d['artifacts'], 0, 2),
        'research' => [$d['label']],
        'research_text' => 'Hướng nghiên cứu: ' . $d['label'] . ' và ' . $DOM[$dom2]['label'] . '.',
        'department' => $B['departments'][$dept]['name'], 'degree' => $degree,
    ]);
}
$lectIds = array_keys($lect);
// Lĩnh vực nào chưa có giảng viên thì gán thêm từ bộ môn liên quan
foreach ($domKeys as $dk) { if (!$lecByDom[$dk]) { $lecByDom[$dk][] = $lectIds[0]; } }

// Doanh nghiệp và đại diện
$ents = [];   // idx => ['id','doms','reps'=>[ids],'name']
foreach ($P['enterprises'] as $ei => [$code, $ename, $industry, $addr, $edoms]) {
    $slug = strtolower($code);
    $eid = ins('enterprises', ['code' => 'DN-' . $code, 'name' => $ename, 'tax_code' => sprintf('03%08d', 10200000 + ($ei + 1) * 40937),
        'industry' => $industry, 'address' => $addr, 'website' => 'https://www.' . $slug . '.example', 'contact_email' => 'nhansu@' . $slug . '.example',
        'contact_phone' => sprintf('0283822%04d', 1000 + $ei * 37), 'description' => $ename . ' hoạt động trong lĩnh vực ' . mb_strtolower($industry) . ', tiếp nhận sinh viên thực tập chuyên ngành công nghệ thông tin.',
        'status' => 'active', 'created_by' => $admins[0], 'created_at' => D(-370 + $ei, tm()), 'updated_at' => D(-370 + $ei, tm())]);
    $ents[$ei] = ['id' => $eid, 'doms' => $edoms, 'reps' => [], 'name' => $ename, 'code' => $code];
    $repCount = $ei < 6 ? 2 : 1;
    for ($r = 0; $r < $repCount; $r++) {
        $rname = person(($ei + $r) % 2 === 0);
        $uid = mkUser(sprintf('DN%02d%s', $ei + 1, chr(65 + $r)), sprintf('%s.%s@%s.example', ascii($rname), $r + 1, $slug), $rname, 'enterprise', -365 + $ei);
        ins('enterprise_representatives', ['enterprise_id' => $eid, 'user_id' => $uid, 'job_title' => $r === 0 ? 'Trưởng nhóm phụ trách thực tập sinh' : 'Kỹ sư hướng dẫn thực tập',
            'is_primary' => $r === 0 ? 1 : 0, 'status' => 'active', 'started_at' => D(-365 + $ei, tm()), 'created_at' => D(-365 + $ei, tm()), 'updated_at' => D(-365 + $ei, tm())]);
        $ents[$ei]['reps'][] = $uid;
    }
}

// Sinh viên: 12 lớp, 300 sinh viên
$classes = [
    ['D21CNPM01', 21, 'Kỹ thuật phần mềm', 'web'], ['D21CNPM02', 21, 'Kỹ thuật phần mềm', 'mobile'], ['D21HTTT01', 21, 'Hệ thống thông tin', 'database'],
    ['D21KHMT01', 21, 'Khoa học máy tính', 'ai'], ['D21ATTT01', 21, 'An toàn thông tin', 'security'],
    ['D22CNPM01', 22, 'Kỹ thuật phần mềm', 'web'], ['D22HTTT01', 22, 'Hệ thống thông tin', 'data'], ['D22KHMT01', 22, 'Khoa học máy tính', 'algo'], ['D22MMT01', 22, 'Mạng máy tính', 'network'],
    ['D23CNPM01', 23, 'Kỹ thuật phần mềm', 'testing'], ['D23TTNT01', 23, 'Trí tuệ nhân tạo', 'nlp'], ['D23ATTT01', 23, 'An toàn thông tin', 'cloud'],
];
$students = [];   // id => info
$byCohort = [21 => [], 22 => [], 23 => []];
$seq = [21 => 0, 22 => 0, 23 => 0];
foreach ($classes as [$cls, $coh, $major, $dom]) {
    for ($k = 0; $k < 25; $k++) {
        $seq[$coh]++;
        $female = chance(45);
        $name = person($female);
        $un = sprintf('SV%02d%03d', $coh, $seq[$coh]);
        $id = mkUser($un, strtolower($un) . '@sv.khoacntt.edu.vn', $name, 'student', -330 + $seq[$coh] % 40);
        $sdom = chance(30) ? pick($domKeys) : $dom;
        $dom2 = pick(array_values(array_diff($domKeys, [$sdom])));
        $r = mt_rand(1, 100);
        $ability = $r <= 12 ? mt_rand(480, 600) / 100 : ($r <= 45 ? mt_rand(600, 760) / 100 : ($r <= 85 ? mt_rand(760, 880) / 100 : mt_rand(880, 970) / 100));
        $students[$id] = ['id' => $id, 'un' => $un, 'name' => $name, 'class' => $cls, 'cohort' => $coh, 'major' => $major, 'dom' => $sdom, 'dom2' => $dom2, 'ability' => $ability,
            'skills' => array_merge(array_slice($DOM[$sdom]['skills'], 0, 3), [$DOM[$dom2]['skills'][0]]), 'tech' => array_merge(array_slice($DOM[$sdom]['tech'], 0, 2), [$DOM[$dom2]['tech'][0]])];
        $byCohort[$coh][] = $id;
    }
}
$stat['users'] = count($admins) + count($heads) + count($lect) + count($students) + array_sum(array_map(fn($e) => count($e['reps']), $ents));
echo "Tài khoản: " . $stat['users'] . "\n";

// ------------------------------------------------------------------ B. đợt
$PER = [];
$defs = [
    'T1' => ['TT2526-HK2', 'Thực tập tốt nghiệp – Học kỳ 2, năm học 2025–2026', 'internship', 'closed', -342, -198, 'Đợt đã kết thúc, đủ dữ liệu để thống kê và đối chiếu kết quả.'],
    'D1' => ['DA2526-HK2', 'Đồ án tốt nghiệp – Học kỳ 2, năm học 2025–2026', 'graduation_project', 'closed', -314, -163, 'Đợt đã bảo vệ xong, kết quả đã công bố.'],
    'T2' => ['TT2627-HK1A', 'Thực tập tốt nghiệp – Học kỳ 1, đợt A, năm học 2026–2027', 'internship', 'active', -97, 11, 'Các mốc đã hoàn thành, điểm đã công bố, chờ đóng đợt.'],
    'T3' => ['TT2627-HK1B', 'Thực tập tốt nghiệp – Học kỳ 1, đợt B, năm học 2026–2027', 'internship', 'active', -69, 61, 'Đang theo dõi tiến độ, có báo cáo chờ nhận xét.'],
    'T4' => ['TT2627-HK1C', 'Thực tập tốt nghiệp – Học kỳ 1, đợt C, năm học 2026–2027', 'internship', 'active', -13, 103, 'Đã đăng ký nguyện vọng, chờ phân công tự động.'],
    'T5' => ['TT2627-HK2A', 'Thực tập tốt nghiệp – Học kỳ 2, đợt A, năm học 2026–2027', 'internship', 'active', -6, 110, 'Đang mở đăng ký nguyện vọng.'],
    'T6' => ['TT2627-HK2B', 'Thực tập tốt nghiệp – Học kỳ 2, đợt B, năm học 2026–2027', 'internship', 'draft', 36, 166, 'Đợt mới khởi tạo, chưa mở.'],
    'T7' => ['TT2627-HK1D', 'Thực tập chuyên đề doanh nghiệp – nhóm nhỏ, năm học 2026–2027', 'internship', 'active', -12, 82, 'Nhóm nhỏ có chỉ tiêu hẹp, dùng để so sánh các thuật toán phân công.'],
    'D2' => ['DA2627-HK1A', 'Đồ án tốt nghiệp – Học kỳ 1, đợt A, năm học 2026–2027', 'graduation_project', 'active', -90, 40, 'Đang chấm điểm hướng dẫn.'],
    'D3' => ['DA2627-HK1B', 'Đồ án tốt nghiệp – Học kỳ 1, đợt B, năm học 2026–2027', 'graduation_project', 'active', -104, 26, 'Đang chấm điểm phản biện.'],
    'D4' => ['DA2627-HK1C', 'Đồ án tốt nghiệp – Học kỳ 1, đợt C, năm học 2026–2027', 'graduation_project', 'active', -27, 131, 'Đã phân công, bắt đầu theo dõi tiến độ.'],
    'D5' => ['DA2627-HK2A', 'Đồ án tốt nghiệp – Học kỳ 2, đợt A, năm học 2026–2027', 'graduation_project', 'active', -12, 108, 'Đã đăng ký nguyện vọng, chờ phân công tự động; tổng chỉ tiêu thiếu so với số sinh viên.'],
    'D6' => ['DA2627-HK2B', 'Đồ án tốt nghiệp – Học kỳ 2, đợt B, năm học 2026–2027', 'graduation_project', 'active', -5, 124, 'Đang tiếp nhận đề xuất và xét duyệt đề tài.'],
];
$pi = 0;
foreach ($defs as $k => [$code, $name, $type, $status, $s, $e, $desc]) {
    $pid = ins('internship_periods', ['code' => $code, 'name' => $name, 'type' => $type, 'start_date' => DT($s), 'end_date' => DT($e),
        'status' => $k === 'T6' ? 'draft' : 'active', 'description' => $desc, 'created_at' => D($s - 20, tm()), 'updated_at' => D($s - 20, tm())]);
    $PER[$k] = ['id' => $pid, 'code' => $code, 'type' => $type, 'final' => $status, 'start' => $s, 'end' => $e, 'head' => $heads[($pi % 5) + 1], 'idx' => $pi];
    $pi++;
}

// ------------------------------------------------------------------ C. đề tài
$subjectQueue = [];
foreach ($B['subjects'] as $dk => $list) { $subjectQueue[$dk] = $list; mt_srand(crc32($dk)); shuffle($subjectQueue[$dk]); }
mt_srand(20261214);
$TOP = [];        // key => list of topic arrays
$allTopics = [];
function nextSubject(string $dk): string
{
    global $subjectQueue, $B;
    if (empty($subjectQueue[$dk])) {
        // Không mượn tên ở lĩnh vực khác nhưng giữ metadata/GV của lĩnh vực cũ.
        // Một chủ đề có thể được triển khai ở các đợt khác nhau; mã đề tài vẫn riêng theo đợt.
        $subjectQueue[$dk] = $B['subjects'][$dk];
    }
    return array_shift($subjectQueue[$dk]);
}
function topicName(string $subject, bool $grad): string
{
    if (mb_strtoupper(mb_substr($subject, 0, 1)) === mb_substr($subject, 0, 1)) { return $subject; }
    $verbs = $grad ? ['Xây dựng', 'Nghiên cứu và xây dựng', 'Thiết kế và cài đặt', 'Xây dựng'] : ['Xây dựng', 'Phát triển', 'Triển khai', 'Thiết kế và triển khai', 'Phát triển'];
    return pick($verbs) . ' ' . $subject;
}
/** Tạo đề tài. $o: key,status,dom,proposer,supervisor,max,entIdx|null,created,comment */
function makeTopic(array $o): array
{
    global $PER, $DOM, $TOP, $allTopics, $pdo;
    $per = $PER[$o['key']];
    $grad = $per['type'] === 'graduation_project';
    $dom = $DOM[$o['dom']];
    $subject = $o['subject'] ?? nextSubject($o['dom']);
    $name = $o['name'] ?? topicName($subject, $grad);
    $S = topicSubject($name);
    $n = count($TOP[$o['key']] ?? []) + 1;
    $t1 = $dom['tech'][mt_rand(0, count($dom['tech']) - 1)];
    $t2 = $dom['tech'][mt_rand(0, count($dom['tech']) - 1)];
    $technology = topicTechnologies($dom, $name, [$t1, $t2]);
    $arts = $dom['artifacts'];
    shuffle($arts);
    $where = isset($o['ent']) ? ' Đề tài thực hiện tại ' . $o['ent']['name'] . ', sinh viên làm việc cùng kỹ sư hướng dẫn của công ty theo kế hoạch tuần.' : '';
    $desc = 'Đề tài tập trung vào ' . $S . '. Sinh viên khảo sát yêu cầu, thiết kế và cài đặt giải pháp bằng ' . implode(' và ', $technology)
        . ', sau đó kiểm tra và đánh giá kết quả. Sản phẩm gồm: ' . $arts[0] . '; ' . $arts[1] . '; ' . $arts[2] . ', kèm tài liệu kỹ thuật.' . $where;
    $createdOff = $o['created'];
    $tid = ins('topics', ['code' => $per['code'] . '-' . sprintf('%02d', $n), 'name' => $name, 'description' => $desc,
        'type' => $per['type'], 'period_id' => $per['id'], 'proposer_id' => $o['proposer'], 'max_students' => $o['max'], 'status' => $o['status'],
        'created_at' => D($createdOff, tm()), 'updated_at' => D($createdOff + ($o['status'] === 'draft' ? 0 : 3), tm())]);
    $req = [];
    if ($grad && chance(40)) { $req[] = $dom['skills'][mt_rand(0, count($dom['skills']) - 1)]; }
    $kw = array_values(array_slice(array_filter(preg_split('/\s+/u', $S), fn($w) => mb_strlen($w) >= 4), 0, 4));
    $fields = ['fields' => [$dom['label']], 'keywords' => $kw, 'technology' => $technology,
        'skills' => array_slice($dom['skills'], 0, 2), 'requirements' => $req, 'difficulty' => [pick(['cơ bản', 'trung bình', 'trung bình', 'nâng cao'])]];
    if ($o['supervisor'] !== null) {
        ins('project_topic_details', ['topic_id' => $tid, 'supervisor_id' => $o['supervisor'], 'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE)]);
    }
    $row = ['id' => $tid, 'key' => $o['key'], 'dom' => $o['dom'], 'technology' => $technology, 'name' => $name, 'status' => $o['status'], 'max' => $o['max'], 'proposer' => $o['proposer'],
        'supervisor' => $o['supervisor'], 'ent' => $o['ent'] ?? null, 'created' => $createdOff, 'req' => $req, 'code' => $per['code'] . '-' . sprintf('%02d', $n)];
    $TOP[$o['key']][] = $row;
    $allTopics[$tid] = $row;
    return $row;
}
function pickLecturer(string $dom, array $avoid = []): int
{
    global $lecByDom, $lectIds;
    $c = array_values(array_diff($lecByDom[$dom], $avoid));
    return $c ? pick($c) : pick(array_values(array_diff($lectIds, $avoid)));
}
// Kế hoạch đề tài: [approved, pending, rejected, draft]
$plan = ['T1' => [14, 0, 1, 0], 'D1' => [10, 0, 1, 0], 'T2' => [14, 0, 1, 0], 'T3' => [17, 2, 2, 0], 'D2' => [12, 0, 1, 0], 'D3' => [12, 0, 1, 0], 'D4' => [13, 1, 1, 0],
    'T4' => [21, 3, 1, 0], 'T5' => [13, 5, 1, 0], 'T7' => [6, 0, 0, 0], 'D5' => [22, 2, 2, 0], 'D6' => [3, 6, 1, 3], 'T6' => [0, 0, 0, 0]];
$capPool = [2, 3, 3, 3, 4, 4];
$entRR = 0;
foreach ($plan as $key => [$na, $np, $nr, $nd]) {
    $per = $PER[$key];
    $grad = $per['type'] === 'graduation_project';
    $statuses = array_merge(array_fill(0, $na, 'approved'), array_fill(0, $np, 'pending'), array_fill(0, $nr, 'rejected'), array_fill(0, $nd, 'draft'));
    foreach ($statuses as $i => $st) {
        $dk = pick($domKeys);
        $ent = null;
        $proposer = null;
        $supervisor = null;
        if (!$grad && chance(60)) {
            // đề tài do doanh nghiệp đề xuất, GVHD do Trưởng bộ môn chỉ định
            $ent = $ents[$entRR % count($ents)];
            $entRR++;
            $dk = pick($ent['doms']);
            $proposer = pick($ent['reps']);
            $supervisor = pickLecturer($dk);
        } else {
            $supervisor = pickLecturer($dk);
            $proposer = $supervisor;
        }
        $max = $key === 'T7' ? 1 : pick($capPool);
        $created = $per['start'] - mt_rand(8, 16);
        if ($key === 'D6' || $key === 'T5') { $created = $per['start'] - mt_rand(0, 5); }
        makeTopic(['key' => $key, 'status' => $st, 'dom' => $dk, 'proposer' => $proposer, 'supervisor' => $st === 'draft' ? null : $supervisor, 'max' => $max, 'ent' => $ent, 'created' => $created]);
    }
}
// Đợt đối chứng: ghi đè cấu trúc bằng 6 đề tài cố định chỉ tiêu hẹp (xem phần G)
echo "Đề tài: " . count($allTopics) . "\n";

// Xét duyệt đề tài
foreach ($allTopics as $t) {
    if (!in_array($t['status'], ['approved', 'rejected'], true)) { continue; }
    $head = $PER[$t['key']]['head'];
    $ok = $t['status'] === 'approved';
    $c = $ok ? pick(['Đề tài phù hợp chuyên ngành, phạm vi khả thi trong thời gian của đợt.', 'Mục tiêu rõ ràng, yêu cầu công nghệ hợp lý. Đồng ý duyệt.', 'Phù hợp năng lực sinh viên và có giảng viên hướng dẫn phù hợp.'])
        : pick(['Phạm vi đề tài quá rộng so với thời gian thực hiện, đề nghị thu hẹp và gửi lại.', 'Nội dung chưa rõ sản phẩm đầu ra, đề nghị bổ sung mục tiêu cụ thể.', 'Đề tài trùng nội dung với đề tài đã được duyệt trong đợt.']);
    ins('topic_approvals', ['topic_id' => $t['id'], 'reviewer_id' => $head, 'decision' => $t['status'], 'comments' => $c, 'created_at' => D($t['created'] + mt_rand(1, 4), tm())]);
}

// ------------------------------------------------------------------ D. tập sinh viên theo đợt
$used = ['internship_periods' => [], 'g' => []];
$usedI = [];
$usedG = [];
function takeStudents(string $type, array $cohorts, int $n): array
{
    global $byCohort, $usedI, $usedG;
    if ($type === 'i') { $u = &$usedI; } else { $u = &$usedG; }
    $pool = [];
    foreach ($cohorts as $c) { foreach ($byCohort[$c] as $id) { if (!isset($u[$id])) { $pool[] = $id; } } }
    if (count($pool) < $n) {
        foreach ([21, 22, 23] as $c) { foreach ($byCohort[$c] as $id) { if (!isset($u[$id]) && !in_array($id, $pool, true)) { $pool[] = $id; } } }
    }
    shuffle($pool);
    $take = array_slice($pool, 0, $n);
    foreach ($take as $id) { $u[$id] = true; }
    return $take;
}
$SET = [
    'T1' => takeStudents('i', [21], 32), 'T2' => takeStudents('i', [22], 32), 'T3' => takeStudents('i', [22, 23], 40), 'T4' => takeStudents('i', [22, 23], 50),
    'T5' => takeStudents('i', [23, 21], 42), 'T7' => takeStudents('i', [23], 10),
    'D1' => takeStudents('g', [21], 22), 'D2' => takeStudents('g', [21], 28), 'D3' => takeStudents('g', [21], 28), 'D4' => takeStudents('g', [21, 22], 30), 'D5' => takeStudents('g', [22], 46),
];
mt_srand(20261215);

// ------------------------------------------------------------------ E. chỉ tiêu giảng viên, danh sách đủ điều kiện
function approvedTopics(string $key): array { global $TOP; return array_values(array_filter($TOP[$key] ?? [], fn($t) => $t['status'] === 'approved')); }
$quotaOf = [];
foreach (['T1', 'D1', 'T2', 'T3', 'D2', 'D3', 'D4', 'T4', 'T5', 'D5', 'D6'] as $key) {
    $sup = array_unique(array_filter(array_map(fn($t) => $t['supervisor'], approvedTopics($key))));
    foreach ($sup as $lid) {
        $slots = ($key === 'D5') ? pick([1, 2, 2, 2, 3]) : pick([4, 5, 5, 6, 7]);
        $quotaOf[$key][$lid] = $slots;
        ins('project_supervisor_quotas', ['period_id' => $PER[$key]['id'], 'lecturer_id' => $lid, 'slots' => $slots]);
    }
}
foreach (['D1', 'D2', 'D3', 'D4', 'D5'] as $key) {
    foreach ($SET[$key] as $sid) { ins('project_eligible_students', ['period_id' => $PER[$key]['id'], 'student_id' => $sid]); }
}

// ------------------------------------------------------------------ F. hồ sơ sinh viên (sau khi biết đề tài/yêu cầu)
// (ghi cuối phần G vì yêu cầu kỹ năng của đề tài có thể bổ sung vào hồ sơ)
$studentExtra = [];   // sid => [skills thêm]

// ------------------------------------------------------------------ G. nguyện vọng
$WISH = [];   // key => sid => [[topic, priority, created_at]]
function genWishes(string $key, array $sids, array $opt = []): void
{
    global $TOP, $PER, $students, $WISH, $DOM, $studentExtra;
    $per = $PER[$key];
    $topics = approvedTopics($key);
    if ($opt['topics'] ?? null) { $topics = $opt['topics']; }
    shuffle($topics);
    $hot = array_slice($topics, 0, max(2, intdiv(count($topics), 5)));
    $hotIds = array_column($hot, 'id');
    $regStart = $per['start'];
    $regEnd = min($per['start'] + 9, -1);
    $skipNone = $opt['no_wish'] ?? 0;
    $dist = $opt['dist'] ?? [1 => 25, 2 => 30, 3 => 45];
    $i = 0;
    foreach ($sids as $sid) {
        $i++;
        if ($i <= $skipNone) { continue; }
        $st = $students[$sid];
        $r = mt_rand(1, 100);
        $cnt = $r <= $dist[1] ? 1 : ($r <= $dist[1] + $dist[2] ? 2 : 3);
        $weights = [];
        foreach ($topics as $t) {
            $w = $t['dom'] === $st['dom'] ? 6 : ($t['dom'] === $st['dom2'] ? 3 : 1);
            if (in_array($t['id'], $hotIds, true)) { $w *= 4; }
            $weights[$t['id']] = $w;
        }
        $chosen = [];
        for ($p = 1; $p <= $cnt && $weights; $p++) {
            $sum = array_sum($weights);
            $x = mt_rand(1, $sum);
            foreach ($weights as $tid => $w) { $x -= $w; if ($x <= 0) { $chosen[$p] = $tid; unset($weights[$tid]); break; } }
        }
        $early = chance(30) ? $regStart + mt_rand(0, 1) : (chance(70) ? $regStart + mt_rand(2, 5) : $regEnd);
        $early = max($regStart, min($early, $regEnd));
        $time = D($early, tm());
        foreach ($chosen as $p => $tid) {
            $WISH[$key][$sid][$p] = ['topic' => $tid, 'at' => $time];
            foreach ($GLOBALS['allTopics'][$tid]['req'] as $skill) { $studentExtra[$sid][] = $skill; }
        }
    }
}
$notes = ['Nguyện vọng chính, phù hợp hướng em đang theo học.', 'Em đã có nền tảng ở lĩnh vực này.', 'Nguyện vọng dự phòng nếu nguyện vọng 1 không còn chỗ.', 'Em muốn rèn luyện thêm kỹ năng thực tế.', null, null];
function writeWishes(string $key, string $statusFor = 'pending'): void
{
    global $WISH, $PER, $notes;
    foreach ($WISH[$key] ?? [] as $sid => $list) {
        foreach ($list as $p => $w) {
            ins('topic_wishes', ['student_id' => $sid, 'topic_id' => $w['topic'], 'period_id' => $PER[$key]['id'], 'priority' => $p, 'status' => 'pending',
                'note' => pick($GLOBALS['notes']), 'created_at' => $w['at'], 'updated_at' => $w['at']]);
        }
    }
}

// Các đợt thông thường
genWishes('T1', $SET['T1']);
genWishes('D1', $SET['D1']);
genWishes('T2', $SET['T2']);
genWishes('T3', $SET['T3']);
genWishes('D2', $SET['D2']);
genWishes('D3', $SET['D3']);
genWishes('D4', $SET['D4']);
genWishes('T4', $SET['T4']);
genWishes('T5', $SET['T5']);
genWishes('D5', $SET['D5'], ['no_wish' => 5]);

// T7: đợt đối chứng, chỉ tiêu hẹp. Thay bốn đề tài đầu bằng cấu trúc cố định (cap 1) đã tạo ở phần C; dựng nguyện vọng thủ công.
$t7 = approvedTopics('T7');
$seven = $SET['T7'];
// Hai cặp đề tài cap 1: t7[0],t7[1] (cặp 1), t7[2],t7[3] (cặp 2); hai đề tài còn lại cap 4
foreach ($t7 as $i => $t) {
    $cap = $i < 4 ? 1 : 4;
    ex('UPDATE topics SET max_students=? WHERE id=?', [$cap, $t['id']]);
    $TOP['T7'][$i]['max'] = $cap; $allTopics[$t['id']]['max'] = $cap;
}
$sup7 = [];
foreach ($t7 as $i => $t) {
    $lid = $t['supervisor'];
    $sup7[$lid] = true;
}
// mỗi đề tài một giảng viên riêng (đã chọn ngẫu nhiên, ép khác nhau)
$usedLect = [];
foreach ($t7 as $i => $t) {
    $lid = $t['supervisor'];
    if (isset($usedLect[$lid])) {
        $lid = pickLecturer($t['dom'], array_keys($usedLect));
        ex('UPDATE project_topic_details SET supervisor_id=? WHERE topic_id=?', [$lid, $t['id']]);
        if (!$t['ent']) { ex('UPDATE topics SET proposer_id=? WHERE id=?', [$lid, $t['id']]); }
        $TOP['T7'][$i]['supervisor'] = $lid; $allTopics[$t['id']]['supervisor'] = $lid;
        if ($t['ent']) { /* giữ doanh nghiệp đề xuất */ }
    }
    $usedLect[$lid] = true;
    $quotaOf['T7'][$lid] = $i < 4 ? 1 : 4;
}
foreach ($quotaOf['T7'] as $lid => $slots) { ins('project_supervisor_quotas', ['period_id' => $PER['T7']['id'], 'lecturer_id' => $lid, 'slots' => $slots]); }
$t7 = approvedTopics('T7');
$early = D($PER['T7']['start'] + 1, '08:15:00');
$mid = D($PER['T7']['start'] + 3, '14:40:00');
$late = D($PER['T7']['start'] + 8, '19:05:00');
$WISH['T7'] = [
    $seven[0] => [1 => ['topic' => $t7[0]['id'], 'at' => $early], 2 => ['topic' => $t7[1]['id'], 'at' => $early]],
    $seven[1] => [1 => ['topic' => $t7[0]['id'], 'at' => $late]],
    $seven[2] => [1 => ['topic' => $t7[2]['id'], 'at' => $early], 2 => ['topic' => $t7[3]['id'], 'at' => $early]],
    $seven[3] => [1 => ['topic' => $t7[2]['id'], 'at' => $late]],
];
foreach ([4, 5, 6] as $i) { $WISH['T7'][$seven[$i]] = [1 => ['topic' => $t7[4]['id'], 'at' => $mid], 2 => ['topic' => $t7[5]['id'], 'at' => $mid]]; }
foreach ([7, 8, 9] as $i) { $WISH['T7'][$seven[$i]] = [1 => ['topic' => $t7[5]['id'], 'at' => $mid], 2 => ['topic' => $t7[4]['id'], 'at' => $late]]; }

// T4: ba sinh viên bị từ chối toàn bộ nguyện vọng; một đề tài "nóng" nhiều NV1
$t4 = approvedTopics('T4');
$hotT4 = $t4[0];
ex('UPDATE topics SET max_students=6 WHERE id=?', [$hotT4['id']]);
foreach ($TOP['T4'] as $i => $tt) { if ($tt['id'] === $hotT4['id']) { $TOP['T4'][$i]['max'] = 6; } }
$allTopics[$hotT4['id']]['max'] = 6;
$hotT4['max'] = 6;
if (($quotaOf['T4'][$hotT4['supervisor']] ?? 0) < 6) { $quotaOf['T4'][$hotT4['supervisor']] = 6; ex('UPDATE project_supervisor_quotas SET slots=6 WHERE period_id=? AND lecturer_id=?', [$PER['T4']['id'], $hotT4['supervisor']]); }
foreach (array_slice($SET['T4'], 5, 9) as $sid) { $WISH['T4'][$sid][1] = ['topic' => $hotT4['id'], 'at' => D(-13 + mt_rand(1, 6), tm())]; }
foreach (array_slice($SET['T4'], 5, 9) as $sid) { unset($WISH['T4'][$sid][2], $WISH['T4'][$sid][3]); if (chance(60)) { $o = pick($t4); if ($o['id'] !== $hotT4['id']) { $WISH['T4'][$sid][2] = ['topic' => $o['id'], 'at' => $WISH['T4'][$sid][1]['at']]; } } }
$rejectedAllT4 = array_slice($SET['T4'], 0, 3);

foreach (['T1', 'D1', 'T2', 'T3', 'D2', 'D3', 'D4', 'T4', 'T5', 'T7', 'D5'] as $key) { writeWishes($key); }
foreach ($rejectedAllT4 as $sid) { ex("UPDATE topic_wishes SET status='rejected' WHERE student_id=? AND period_id=?", [$sid, $PER['T4']['id']]); }

// Hồ sơ sinh viên
foreach ($students as $sid => $s) {
    $d1 = $DOM[$s['dom']];
    $skills = array_values(array_unique(array_merge($s['skills'], $studentExtra[$sid] ?? [])));
    $prefLect = chance(35) ? pick($lecByDom[$s['dom']]) : 0;
    setProfile($sid, 'student', ['fields' => [$d1['label'], $DOM[$s['dom2']]['label']], 'technology' => array_values(array_unique($s['tech'])), 'skills' => $skills,
        'keywords' => array_slice($d1['artifacts'], 0, 2), 'research' => [], 'preferred_lecturer' => $prefLect,
        'class' => $s['class'], 'cohort' => 'K' . $s['cohort'], 'major' => $s['major']]);
}

// ------------------------------------------------------------------ H. đánh giá nguyện vọng của giảng viên (đồ án) và phương án dự phòng
foreach (['D1', 'D2', 'D3', 'D4', 'D5'] as $key) {
    $perId = $PER[$key]['id'];
    $byLect = [];
    foreach ($WISH[$key] ?? [] as $sid => $list) {
        foreach ($list as $p => $w) { $byLect[$allTopics[$w['topic']]['supervisor']][] = [$sid, $w['topic'], $p]; }
    }
    $rejectAll = $key === 'D5' ? array_slice(array_keys($WISH[$key] ?? []), 0, 3) : [];
    foreach ($byLect as $lid => $items) {
        shuffle($items);
        $rank = 0;
        foreach ($items as [$sid, $tid, $p]) {
            if (in_array($sid, $rejectAll, true)) { $dec = 'rejected'; $reason = 'Chưa phù hợp năng lực và hướng đề tài hiện tại.'; }
            else {
                if ($key === 'D5' && chance(8)) { continue; }     // chưa đánh giá
                $dec = chance(80) ? 'accepted' : (chance(70) ? 'low' : 'rejected');
                $reason = $dec === 'accepted' ? 'Phù hợp hướng đề tài, nền tảng tốt.' : ($dec === 'low' ? 'Chấp nhận nhưng ưu tiên thấp do còn ứng viên phù hợp hơn.' : 'Chưa đáp ứng yêu cầu kiến thức nền của đề tài.');
            }
            ins('project_preferences', ['topic_id' => $tid, 'student_id' => $sid, 'lecturer_id' => $lid, 'decision' => $dec, 'preference_rank' => $dec === 'rejected' ? 0 : ++$rank, 'reason' => $reason]);
        }
    }
}
// Phương án dự phòng của sinh viên chỉ có một nguyện vọng ở D5
$d5Topics = approvedTopics('D5');
$fb = 0;
foreach ($WISH['D5'] as $sid => $list) {
    if (count($list) !== 1 || $fb >= 9) { continue; }
    $own = reset($list)['topic'];
    foreach (array_slice($d5Topics, 3, 3) as $t) {
        if ($t['id'] === $own) { continue; }
        $need = $t['req'];
        if (array_diff($need, $students[$sid]['skills'], $studentExtra[$sid] ?? [])) { continue; }
        ins('project_fallbacks', ['period_id' => $PER['D5']['id'], 'student_id' => $sid, 'topic_id' => $t['id'], 'created_at' => D(-8, tm())]);
        ins('project_preferences', ['topic_id' => $t['id'], 'student_id' => $sid, 'lecturer_id' => $t['supervisor'], 'decision' => 'confirmed', 'preference_rank' => 0, 'reason' => 'Sinh viên đồng ý nhận đề tài dự phòng này.']);
        $fb++;
        break;
    }
}
// Đề nghị tăng chỉ tiêu của giảng viên
foreach (['D5' => 8, 'D6' => 3, 'D4' => 3] as $key => $n) {
    $lids = array_slice(array_keys($quotaOf[$key] ?? []), 0, $n);
    foreach ($lids as $lid) { ins('project_quota_requests', ['period_id' => $PER[$key]['id'], 'lecturer_id' => $lid, 'requested_slots' => $quotaOf[$key][$lid] + mt_rand(1, 2)]); }
}
echo "Nguyện vọng: " . (int)q('SELECT COUNT(*) c FROM topic_wishes')[0]['c'] . "\n";

// ------------------------------------------------------------------ I. phân công bằng bộ giải của ứng dụng
$svc = new ProjectMatchingService($pdo);
$tm = new TopicMatchingService($pdo);
$ASSIGN = [];
function leftoverSlots(string $key): array
{
    global $TOP, $quotaOf;
    $topicLeft = [];
    foreach (approvedTopics($key) as $t) {
        $used = (int)q("SELECT COUNT(*) c FROM topic_assignments WHERE topic_id=? AND status<>'cancelled'", [$t['id']])[0]['c'];
        $topicLeft[$t['id']] = $t['max'] - $used;
    }
    return $topicLeft;
}
foreach (['T1', 'T2', 'T3'] as $key) {
    $r = $tm->matchPeriod($PER[$key]['id'], ['assigned_by' => $PER[$key]['head'], 'max_per_lecturer' => 5, 'dry_run' => false]);
    echo "$key: tự động {$r['total_assigned']}/{$r['total_students_registered']}\n";
}
foreach (['D1', 'D2', 'D3', 'D4'] as $key) {
    $run = $svc->run($PER[$key]['id'], $PER[$key]['head']);
    $svc->transition($PER[$key]['id'], $run, 'approve', $PER[$key]['head']);
    $svc->transition($PER[$key]['id'], $run, 'publish', $PER[$key]['head']);
    echo "$key: " . (int)q('SELECT COUNT(*) c FROM topic_assignments WHERE period_id=?', [$PER[$key]['id']])[0]['c'] . " phân công\n";
}
// Sinh viên chưa có phân công trong các đợt đã chốt: phân công thủ công (ngoài nguyện vọng), có lý do và khóa với đồ án
foreach (['T1', 'T2', 'T3', 'D1', 'D2', 'D3', 'D4'] as $key) {
    $per = $PER[$key];
    $have = array_column(q('SELECT student_id FROM topic_assignments WHERE period_id=?', [$per['id']]), 'student_id');
    $left = leftoverSlots($key);
    $lectUsed = [];
    foreach (q("SELECT lecturer_id, COUNT(*) c FROM topic_assignments WHERE period_id=? AND status<>'cancelled' GROUP BY lecturer_id", [$per['id']]) as $r) { $lectUsed[(int)$r['lecturer_id']] = (int)$r['c']; }
    $grad = $per['type'] === 'graduation_project';
    foreach ($SET[$key] as $sid) {
        if (in_array($sid, $have, false) || in_array((string)$sid, array_map('strval', $have), true)) { continue; }
        $cands = array_filter(approvedTopics($key), fn($t) => ($left[$t['id']] ?? 0) > 0 && ($lectUsed[$t['supervisor']] ?? 0) < ($quotaOf[$key][$t['supervisor']] ?? 5)
            && !array_diff($t['req'], $students[$sid]['skills'], $studentExtra[$sid] ?? []));
        if (!$cands) { continue; }
        usort($cands, fn($a, $b) => [$a['dom'] === $students[$sid]['dom'] ? 0 : 1, $a['id']] <=> [$b['dom'] === $students[$sid]['dom'] ? 0 : 1, $b['id']]);
        $t = $cands[0];
        $aid = ins('topic_assignments', ['period_id' => $per['id'], 'student_id' => $sid, 'topic_id' => $t['id'], 'lecturer_id' => $t['supervisor'], 'matched_wish_priority' => null,
            'assignment_method' => 'manual', 'status' => 'published', 'assigned_by' => $per['head'],
            'notes' => $grad ? 'Phân công ngoại lệ: nguyện vọng đã hết chỉ tiêu, bố trí theo năng lực và chỉ tiêu còn lại.' : 'Phân công thủ công do các nguyện vọng đã hết chỉ tiêu.',
            'assigned_at' => D($per['start'] + 12, tm())]);
        $left[$t['id']]--; $lectUsed[$t['supervisor']] = ($lectUsed[$t['supervisor']] ?? 0) + 1;
        if ($grad) {
            ins('assignment_exceptions', ['assignment_id' => $aid, 'reason' => 'Các nguyện vọng của sinh viên đã hết chỉ tiêu nên Trưởng bộ môn bố trí theo năng lực và chỉ tiêu còn lại.', 'created_by' => $per['head'], 'created_at' => D($per['start'] + 12, tm())]);
            ins('project_assignment_locks', ['assignment_id' => $aid]);
        }
    }
}
// Công bố các bản nháp còn lại của đợt thực tập, đặt thời điểm phân công theo đợt
foreach (['T1', 'T2', 'T3', 'D1', 'D2', 'D3', 'D4'] as $key) {
    $per = $PER[$key];
    ex("UPDATE topic_assignments SET status='published', assigned_by=? WHERE period_id=? AND status='draft'", [$per['head'], $per['id']]);
    $pub = $per['start'] + (($per['type'] === 'internship') ? 11 : 10);
    foreach (q('SELECT id FROM topic_assignments WHERE period_id=?', [$per['id']]) as $a) {
        ex('UPDATE topic_assignments SET assigned_at=?, updated_at=? WHERE id=?', [D($pub + mt_rand(0, 2), tm()), D($pub + mt_rand(0, 2), tm()), $a['id']]);
    }
    ex('UPDATE project_matching_runs SET created_at=? WHERE period_id=?', [D($pub - 1, tm()), $per['id']]);
}
// Hủy một vài phân công (sinh viên rút) ở đợt đang theo dõi
foreach (['T3' => 2, 'D4' => 1] as $key => $n) {
    $rows = q("SELECT id FROM topic_assignments WHERE period_id=? AND status='published' AND assignment_method='auto' ORDER BY id DESC LIMIT $n", [$PER[$key]['id']]);
    foreach ($rows as $r) {
        ex("UPDATE topic_assignments SET status='cancelled', notes='Sinh viên xin rút khỏi đợt vì lý do cá nhân, đã được Trưởng bộ môn đồng ý.' WHERE id=?", [$r['id']]);
    }
}
// Nguyện vọng: trúng tuyển / không trúng tuyển ở các đợt đã công bố
foreach (['T1', 'T2', 'T3', 'D1', 'D2', 'D3', 'D4'] as $key) {
    $pid = $PER[$key]['id'];
    ex("UPDATE topic_wishes w JOIN topic_assignments a ON a.student_id=w.student_id AND a.period_id=w.period_id SET w.status=IF(a.matched_wish_priority=w.priority AND a.status='published','approved','rejected') WHERE w.period_id=?", [$pid]);
}
// Khóa bớt phân công đồ án đã có phản biện (xem phần K)
echo "Phân công: " . (int)q('SELECT COUNT(*) c FROM topic_assignments')[0]['c'] . "\n";

// ------------------------------------------------------------------ J. phản biện
$revLoad = [];
foreach (['T1', 'D1', 'T2', 'D2', 'D3'] as $key) {
    $per = $PER[$key];
    $rows = q("SELECT a.id, a.lecturer_id, t.proposer_id, t.id tid FROM topic_assignments a JOIN topics t ON t.id=a.topic_id WHERE a.period_id=? AND a.status='published' ORDER BY a.id", [$per['id']]);
    $limit = $key === 'D2' ? 12 : count($rows);
    foreach (array_slice($rows, 0, $limit) as $a) {
        $dept = $lect[(int)$a['lecturer_id']]['dept'];
        $cands = array_filter($lectIds, fn($l) => $l !== (int)$a['lecturer_id'] && $l !== (int)$a['proposer_id'] && ($revLoad[$key][$l] ?? 0) < 6);
        usort($cands, fn($x, $y) => [($lect[$x]['dept'] === $dept ? 0 : 1), $revLoad[$key][$x] ?? 0, $x] <=> [($lect[$y]['dept'] === $dept ? 0 : 1), $revLoad[$key][$y] ?? 0, $y]);
        $lid = $cands ? array_values($cands)[mt_rand(0, min(4, count($cands) - 1))] : null;
        if ($lid === null) { continue; }
        $revLoad[$key][$lid] = ($revLoad[$key][$lid] ?? 0) + 1;
        ins('assignment_reviewers', ['assignment_id' => $a['id'], 'lecturer_id' => $lid]);
    }
}
echo "Phản biện: " . (int)q('SELECT COUNT(*) c FROM assignment_reviewers')[0]['c'] . "\n";

// ------------------------------------------------------------------ K. mốc tiến độ
$MS = [];
$msPlan = [
    'T1' => [-300, -270, -240, -215, -205], 'D1' => [-270, -240, -210, -185, -170], 'T2' => [-75, -58, -41, -24, -10, -2], 'T3' => [-40, -26, -12, -2, 12, 40, 54],
    'T4' => [10, 28, 46, 66, 86, 100], 'T5' => [20, 45, 70, 90, 108], 'T6' => [60, 110, 160], 'T7' => [12, 30, 48, 66, 80],
    'D2' => [-66, -54, -42, -30, -19, -8, 10, 30], 'D3' => [-85, -70, -55, -40, -25, -10, 12], 'D4' => [-7, 14, 35, 60, 90, 120],
    'D5' => [14, 35, 55, 75, 95, 105], 'D6' => [25, 50, 80, 105, 120],
];
foreach ($msPlan as $key => $dues) {
    $per = $PER[$key];
    $bank = $per['type'] === 'internship' ? MILESTONES_INTERNSHIP : MILESTONES_PROJECT;
    $prev = $per['start'];
    foreach ($dues as $i => $due) {
        [$title, $desc] = $bank[$i];
        $startOff = min($prev, $due - 5);
        $st = $due < 0 ? ($key === 'T3' && $due === -2 ? 'overdue' : 'completed') : ($startOff <= 0 ? 'active' : 'pending');
        if ($key === 'T3' && $due === -2) { $st = 'overdue'; }
        $id = ins('milestones', ['period_id' => $per['id'], 'title' => $title, 'description' => $desc, 'start_date' => DT($startOff), 'due_date' => D($due, '23:59:00'),
            'order_index' => $i + 1, 'status' => $st, 'is_mandatory' => $i < count($dues) - 1 ? 1 : (chance(50) ? 1 : 0), 'created_by' => $per['head'],
            'created_at' => D($per['start'] - 5, tm()), 'updated_at' => D(min($due, 0) - 1, tm())]);
        $MS[$key][] = ['id' => $id, 'due' => $due, 'title' => $title, 'idx' => $i + 1, 'desc' => $desc, 'start' => $startOff];
        $prev = $due + 1;
    }
}
echo "Mốc: " . (int)q('SELECT COUNT(*) c FROM milestones')[0]['c'] . "\n";

// ------------------------------------------------------------------ L. vị trí thực tập của doanh nghiệp, tiếp nhận sinh viên
$POS = [];
$posCount = 0;
foreach (['T1', 'T2', 'T3', 'T4', 'T5', 'T7'] as $key) {
    $per = $PER[$key];
    foreach (approvedTopics($key) as $t) {
        if (!$t['ent']) { continue; }
        $closed = in_array($key, ['T1', 'T2'], true);
        $pid = ins('internship_positions', ['enterprise_id' => $t['ent']['id'], 'period_id' => $per['id'], 'topic_id' => $t['id'], 'code' => 'VT-' . $t['code'],
            'title' => 'Thực tập sinh – ' . mb_substr($t['name'], 0, 200), 'description' => 'Tham gia thực hiện: ' . mb_substr($t['name'], 0, 200) . '.',
            'requirements' => 'Nắm kiến thức nền tảng chuyên ngành, đọc hiểu tài liệu kỹ thuật tiếng Anh, làm việc nhóm.',
            'work_location' => 'Trụ sở ' . $t['ent']['name'], 'work_mode' => pick(['onsite', 'hybrid', 'hybrid', 'remote']), 'capacity' => max(1, $t['max']),
            'mentor_user_id' => $t['proposer'], 'status' => $closed ? 'closed' : 'open', 'opened_at' => D($per['start'] - 2, tm()),
            'closed_at' => $closed ? D($per['end'] > 0 ? -3 : $per['end'], tm()) : null, 'created_by' => $t['proposer'], 'created_at' => D($per['start'] - 3, tm()), 'updated_at' => D($per['start'] - 2, tm())]);
        $POS[$t['id']] = $pid;
        $posCount++;
        foreach (q("SELECT id, assigned_at FROM topic_assignments WHERE topic_id=? AND status='published'", [$t['id']]) as $a) {
            $started = substr($a['assigned_at'], 0, 10);
            $done = $closed;
            ins('position_placements', ['position_id' => $pid, 'assignment_id' => $a['id'], 'status' => $done ? 'completed' : 'active', 'note' => 'Tiếp nhận theo đề tài được phân công.',
                'end_reason' => $done ? 'Hoàn thành đợt thực tập.' : null, 'started_at' => $started . ' 09:00:00',
                'ended_at' => $done ? D($key === 'T1' ? -205 : -2, '17:00:00') : null, 'created_by' => $t['proposer'], 'ended_by' => $done ? $t['proposer'] : null,
                'created_at' => $started . ' 09:00:00', 'updated_at' => $started . ' 09:00:00']);
        }
    }
}
echo "Vị trí: $posCount\n";

// ------------------------------------------------------------------ M. nhật ký, báo cáo, nhận xét
$REPORT_SUBS = [];
function profileFor(string $key, int $sid): string
{
    $r = mt_rand(1, 100);
    if (in_array($key, ['T1', 'D1'], true)) { return $r <= 55 ? 'ontime' : ($r <= 70 ? 'early' : ($r <= 94 ? 'late' : 'missing')); }
    if ($key === 'T2') { return $r <= 50 ? 'ontime' : ($r <= 70 ? 'early' : ($r <= 95 ? 'late' : 'missing')); }
    if (in_array($key, ['D2', 'D3'], true)) { return $r <= 55 ? 'ontime' : ($r <= 70 ? 'early' : ($r <= 90 ? 'late' : 'laggard')); }
    if ($key === 'D4') { return $r <= 60 ? 'ontime' : ($r <= 75 ? 'early' : ($r <= 90 ? 'late' : 'laggard')); }
    return $r <= 30 ? 'ontime' : ($r <= 40 ? 'early' : ($r <= 58 ? 'late' : ($r <= 78 ? 'laggard' : 'nolog')));
}
$logPlan = ['T1' => [-310, 8], 'D1' => [-280, 8], 'T2' => [-88, 10], 'T3' => [-62, 9], 'D2' => [-80, 9], 'D3' => [-96, 8], 'D4' => [-20, 3]];
$logSeq = 0;
$repSeq = 0;
$statLogs = $statReports = $statSubs = $statReviews = 0;
foreach (['T1', 'D1', 'T2', 'T3', 'D2', 'D3', 'D4'] as $key) {
    $per = $PER[$key];
    $dom = null;
    $assignments = q("SELECT a.id, a.student_id, a.topic_id, a.lecturer_id, t.name tname, t.proposer_id, t.code tcode FROM topic_assignments a JOIN topics t ON t.id=a.topic_id WHERE a.period_id=? AND a.status='published' ORDER BY a.id", [$per['id']]);
    [$firstLog, $weeks] = $logPlan[$key];
    // chỉ ghi tối đa các mốc đã tới hạn hoặc đang diễn ra
    foreach ($assignments as $a) {
        $sid = (int)$a['student_id'];
        $st = $students[$sid];
        $topic = $allTopics[(int)$a['topic_id']];
        $dm = $DOM[$topic['dom']];
        $dm['tech'] = $topic['technology'];
        $prof = profileFor($key, $sid);
        $lead = (int)$a['lecturer_id'];
        $mentor = $topic['ent'] ? (int)$a['proposer_id'] : null;
        // --- nhật ký
        $n = 0;
        for ($w = 1; $w <= $weeks; $w++) {
            $off = $firstLog + 7 * ($w - 1) + 4;
            if ($off > -1) { break; }
            $active = $per['final'] !== 'closed' && $key !== 'T2';
            if ($prof === 'nolog' && $off > -21) { continue; }
            if ($prof === 'laggard' && chance(35)) { continue; }
            if ($prof === 'late' && chance(12)) { continue; }
            [$work, $diff, $plan] = logContent($dm, $topic['name'], $w, $weeks, $sid);
            $age = -$off;
            $r = mt_rand(1, 100);
            $status = $age > 9 ? ($r <= 88 ? 'confirmed' : ($r <= 94 ? 'rejected' : 'submitted')) : ($age > 3 ? ($r <= 55 ? 'confirmed' : ($r <= 90 ? 'submitted' : 'draft')) : ($r <= 70 ? 'submitted' : 'draft'));
            if (in_array($key, ['T1', 'D1', 'T2'], true) && $status !== 'rejected') { $status = 'confirmed'; }
            $row = ['assignment_id' => $a['id'], 'student_id' => $sid, 'period_id' => $per['id'], 'week_number' => $w, 'log_date' => DT($off), 'work_done' => $work,
                'difficulties' => $diff, 'plan_next_week' => $plan, 'status' => $status, 'supervisor_comment' => null, 'confirmed_by' => null, 'confirmed_at' => null,
                'created_at' => D($off, tm()), 'updated_at' => D($off + 1, tm())];
            if ($status === 'confirmed') {
                $row['supervisor_comment'] = pick(SUP_COMMENTS);
                $row['confirmed_by'] = ($mentor && chance(35)) ? $mentor : $lead;
                $row['confirmed_at'] = D($off + mt_rand(1, 4), tm());
            } elseif ($status === 'rejected') {
                $row['supervisor_comment'] = REJECT_LOG;
                $row['confirmed_by'] = $lead;
                $row['confirmed_at'] = D($off + 2, tm());
            }
            ins('internship_logs', $row);
            $n++; $statLogs++;
        }
        // --- báo cáo theo mốc
        foreach ($MS[$key] as $m) {
            if ($m['due'] > 12 && $key !== 'T3' && $key !== 'D2' && $key !== 'D3') { continue; }
            if ($m['due'] >= 0 && !($m['start'] <= 0)) { continue; }
            $future = $m['due'] >= 0;
            // xác suất nộp theo hồ sơ
            $p = match ($prof) { 'early' => 99, 'ontime' => 97, 'late' => 92, 'laggard' => 62, 'nolog' => 55, 'missing' => 90, default => 95 };
            if ($future) { $p = $prof === 'early' ? 35 : ($prof === 'ontime' ? 12 : 0); }
            if ($key === 'D4' && $m['idx'] > 1) { continue; }
            if ($prof === 'missing' && $m['idx'] === 2) { $p = 0; }
            if (!chance($p)) { continue; }
            $delta = match ($prof) { 'early' => -mt_rand(3, 9), 'late' => mt_rand(1, 6), 'laggard' => mt_rand(0, 8) * (chance(50) ? 1 : -1) + 1, default => -mt_rand(0, 2) };
            if ($future) { $delta = -mt_rand(4, 9); }
            $subOff = $m['due'] + $delta;
            if ($subOff > -1) { $subOff = -1 - mt_rand(0, 1); }
            if ($subOff < $m['start'] - 0) { $subOff = $m['start'] + 1 > -1 ? -1 : $m['start'] + 1; }
            $late = $subOff > $m['due'] ? 1 : 0;
            $isFinal = $m['idx'] === count($MS[$key]);
            $title = 'Báo cáo ' . mb_strtolower(mb_substr($m['title'], 0, 1)) . mb_substr($m['title'], 1) . ' – ' . mb_substr(topicSubject($topic['name']), 0, 120);
            $age = -$subOff;
            // vòng nhận xét
            $versions = [];   // [submitted_off, decision|null, score|null]
            $closedPeriod = $per['final'] === 'closed' || $key === 'T2';
            $decide = function (int $off) use ($closedPeriod, $st, $age): array {
                $reviewDelay = mt_rand(2, 6);
                if (-$off < $reviewDelay + 1 && !$closedPeriod) { return [null, null, 0]; }
                $x = mt_rand(1, 100);
                $ability = $st['ability'];
                $pa = $closedPeriod ? 92 : 80;
                if ($x <= $pa) {
                    $sc = max(5.0, min(10.0, round($ability + (mt_rand(-10, 10) / 10), 1)));
                    return ['approved', $sc, $reviewDelay];
                }
                if ($x <= $pa + 10) { return ['resubmit_required', null, $reviewDelay]; }
                if ($x <= $pa + 15) { return ['comment_only', null, $reviewDelay]; }
                return ['rejected', null, $reviewDelay];
            };
            [$dec1, $sc1, $dly1] = $decide($subOff);
            $versions[] = [$subOff, $dec1, $sc1, $dly1];
            if ($dec1 === 'resubmit_required' || $dec1 === 'rejected') {
                $off2 = $subOff + $dly1 + mt_rand(2, 6);
                if ($off2 <= -1) {
                    [$d2, $s2, $dl2] = $decide($off2);
                    if ($closedPeriod && $d2 !== 'approved') { $d2 = 'approved'; $s2 = max(5.0, min(10.0, round($st['ability'], 1))); }
                    $versions[] = [$off2, $d2, $s2, $dl2];
                }
            }
            $last = end($versions);
            $reportStatus = $last[1] === null ? (chance(30) ? 'reviewing' : 'submitted') : match ($last[1]) { 'approved' => 'approved', 'rejected' => 'rejected', 'resubmit_required' => 'resubmit_required', default => 'reviewing' };
            if ($last[1] === null && $reportStatus === 'reviewing') { /* đang nhận xét: có nhận xét sơ bộ */ }
            $rid = ins('internship_reports', ['milestone_id' => $m['id'], 'assignment_id' => $a['id'], 'student_id' => $sid, 'period_id' => $per['id'], 'title' => mb_substr($title, 0, 255),
                'current_version' => count($versions), 'status' => $reportStatus, 'grade' => $reportStatus === 'approved' ? $last[2] : null,
                'submitted_at' => D($last[0], tm()), 'created_at' => D($versions[0][0], tm()), 'updated_at' => D(min(-1, $last[0] + ($last[3] ?? 0)), tm())]);
            $statReports++;
            foreach ($versions as $vi => [$off, $dec, $score, $dly]) {
                $ver = $vi + 1;
                $lateV = $off > $m['due'] ? 1 : 0;
                $rel = 'uploads/reports/seed/' . $per['code'] . '/' . $st['un'] . '/m' . $m['idx'] . '-v' . $ver . '.pdf';
                $sub = ins('report_submissions', ['report_id' => $rid, 'version' => $ver, 'file_name' => 'Bao-cao-' . $st['un'] . '-moc' . $m['idx'] . '-lan' . $ver . '.pdf', 'file_path' => $rel,
                    'file_size' => 1, 'file_mime' => 'application/pdf', 'file_ext' => 'pdf', 'student_note' => $ver > 1 ? 'Em nộp bản chỉnh sửa theo nhận xét của lần trước.' : pick(STUDENT_NOTES),
                    'is_late' => $lateV, 'submitted_at' => D($off, tm())]);
                $statSubs++;
                $reviewer = ($mentor && chance(25)) ? $mentor : $lead;
                $reviewed = $dec !== null || ($vi < count($versions) - 1);
                if ($reportStatus === 'reviewing' && $vi === count($versions) - 1 && $dec === null) {
                    ins('report_reviews', ['report_id' => $rid, 'submission_id' => $sub, 'reviewer_id' => $reviewer, 'decision' => 'comment_only', 'comments' => pick(REVIEW_COMMENT), 'edit_requirements' => null,
                        'score' => null, 'reviewed_at' => D(min(-1, $off + 1), tm()), 'created_at' => D(min(-1, $off + 1), tm())]);
                    $statReviews++;
                    continue;
                }
                if ($dec === null) { continue; }
                $ro = min(-1, $off + $dly);
                $comments = $dec === 'approved' ? pick(REVIEW_APPROVED) : ($dec === 'resubmit_required' ? REVIEW_RESUBMIT[mt_rand(0, 3)][0] : ($dec === 'rejected' ? REVIEW_REJECTED : pick(REVIEW_COMMENT)));
                $edit = $dec === 'resubmit_required' ? REVIEW_RESUBMIT[mt_rand(0, 3)][1] : null;
                ins('report_reviews', ['report_id' => $rid, 'submission_id' => $sub, 'reviewer_id' => $reviewer, 'decision' => $dec, 'comments' => $comments, 'edit_requirements' => $edit,
                    'score' => $dec === 'approved' ? $score : null, 'reviewed_at' => D($ro, tm()), 'created_at' => D($ro, tm())]);
                $statReviews++;
            }
        }
    }
}
// Đồng bộ thời điểm: báo cáo mang thời điểm của lượt nộp hiện hành; nhận xét không sớm hơn lượt nộp được nhận xét.
$pdo->exec('UPDATE internship_reports r JOIN report_submissions s ON s.report_id = r.id AND s.version = r.current_version
    SET r.submitted_at = s.submitted_at WHERE r.id > 2');
$pdo->exec('UPDATE report_reviews rr JOIN report_submissions s ON s.id = rr.submission_id
    SET rr.reviewed_at = GREATEST(rr.reviewed_at, s.submitted_at + INTERVAL 30 MINUTE), rr.created_at = GREATEST(rr.created_at, s.submitted_at + INTERVAL 30 MINUTE)
    WHERE rr.id > 3');
echo "Nhật ký: $statLogs; báo cáo: $statReports; lượt nộp: $statSubs; nhận xét: $statReviews\n";

// ------------------------------------------------------------------ N. Rubric và phiếu chấm
$RUB = [];
foreach (['T1', 'D1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'D2', 'D3', 'D4', 'D5', 'D6'] as $key) {
    $per = $PER[$key];
    foreach (['supervisor', 'reviewer'] as $form) {
        [$name, $desc, $crit] = RUBRICS[$per['type']][$form];
        $status = $per['final'] === 'closed' ? 'archived' : ($key === 'T6' ? 'draft' : 'active');
        $rid = ins('rubrics', ['period_id' => $per['id'], 'form_type' => $form, 'name' => $name, 'description' => $desc, 'max_score' => '10.00', 'status' => $status,
            'created_by' => $per['head'], 'created_at' => D($per['start'] - 6, tm()), 'updated_at' => D($per['start'] - 6, tm())]);
        $cids = [];
        foreach ($crit as $i => [$code, $title, $weight, $cdesc]) {
            $cids[] = ['id' => ins('rubric_criteria', ['rubric_id' => $rid, 'code' => $code, 'title' => $title, 'description' => $cdesc, 'weight' => number_format($weight, 2, '.', ''),
                'max_score' => '10.00', 'sort_order' => $i + 1]), 'weight' => $weight];
        }
        $RUB[$key][$form] = ['id' => $rid, 'crit' => $cids];
    }
}
function evaluate(string $key, int $assignId, string $form, int $evaluator, float $ability, string $status, int $baseOff): void
{
    global $RUB, $PER;
    $r = $RUB[$key][$form];
    $sum = 0;
    $rows = [];
    foreach ($r['crit'] as $c) {
        $s = max(3.0, min(10.0, round(($ability + mt_rand(-9, 9) / 10) * 4) / 4));
        $rows[] = [$c, $s];
        $sum += hundredths($s) * hundredths($c['weight']);
    }
    $total = dec(intdiv($sum + 5000, 10000));
    $eid = ins('rubric_evaluations', ['assignment_id' => $assignId, 'rubric_id' => $r['id'], 'form_type' => $form, 'evaluator_id' => $evaluator, 'total_score' => $total,
        'general_comment' => pick(['Hoàn thành tốt các yêu cầu của đợt, cần chú ý thêm phần tài liệu.', 'Sinh viên làm việc chủ động, kết quả đạt yêu cầu.', 'Kết quả ở mức khá, còn một số hạng mục cần hoàn thiện.', 'Sản phẩm đầy đủ chức năng chính, trình bày rõ ràng.', 'Cần cải thiện tiến độ và chất lượng báo cáo.']),
        'status' => $status, 'locked_at' => in_array($status, ['locked', 'published'], true) ? D($baseOff + 1, tm()) : null,
        'locked_by' => in_array($status, ['locked', 'published'], true) ? $PER[$key]['head'] : null, 'published_at' => $status === 'published' ? D($baseOff + 3, tm()) : null,
        'created_at' => D($baseOff, tm()), 'updated_at' => D($baseOff + 3, tm())]);
    foreach ($rows as [$c, $s]) {
        ins('rubric_evaluation_scores', ['evaluation_id' => $eid, 'criterion_id' => $c['id'], 'score' => dec(hundredths($s)), 'weight_snapshot' => number_format($c['weight'], 2, '.', ''),
            'max_score_snapshot' => '10.00', 'comment' => chance(40) ? pick(['Đạt yêu cầu.', 'Cần bổ sung thêm minh chứng.', 'Làm tốt hơn mức yêu cầu.', 'Còn thiếu một số chi tiết.']) : null]);
    }
}
$evalCount = 0;
foreach (['T1', 'D1', 'T2', 'D2', 'D3'] as $key) {
    $per = $PER[$key];
    $rows = q("SELECT a.id, a.student_id, a.lecturer_id, r.lecturer_id reviewer FROM topic_assignments a LEFT JOIN assignment_reviewers r ON r.assignment_id=a.id WHERE a.period_id=? AND a.status='published' ORDER BY a.id", [$per['id']]);
    $baseOff = match ($key) { 'T1' => -200, 'D1' => -168, 'T2' => -8, 'D2' => -6, 'D3' => -9 };
    foreach ($rows as $i => $a) {
        $ab = $students[(int)$a['student_id']]['ability'];
        $sup = $rev = null;
        if (in_array($key, ['T1', 'D1', 'T2'], true)) { $sup = $rev = 'published'; }
        elseif ($key === 'D3') {
            $sup = $i < 24 ? 'locked' : 'submitted';
            $rev = $i < 6 ? 'locked' : ($i < 14 ? 'submitted' : ($i < 20 ? 'draft' : null));
            if ($i < 6) { $sup = 'locked'; }
        } elseif ($key === 'D2') {
            $sup = $i < 8 ? 'submitted' : ($i < 15 ? 'draft' : null);
            $rev = null;
        }
        if ($sup) { evaluate($key, (int)$a['id'], 'supervisor', (int)$a['lecturer_id'], $ab, $sup, $baseOff); $evalCount++; }
        if ($rev && $a['reviewer']) { evaluate($key, (int)$a['id'], 'reviewer', (int)$a['reviewer'], $ab, $rev, $baseOff); $evalCount++; }
    }
}
echo "Phiếu chấm: $evalCount\n";

// ------------------------------------------------------------------ O. nhật ký hệ thống
$actions = [['login', 'user', 'Đăng nhập hệ thống.', 28], ['logout', 'user', 'Đăng xuất.', 14], ['approve', 'topic', 'Duyệt đề tài.', 8], ['reject', 'topic', 'Từ chối đề tài kèm lý do.', 3],
    ['assign', 'assignment', 'Phân công sinh viên vào đề tài.', 8], ['publish', 'assignment', 'Công bố kết quả phân công.', 3], ['assign_reviewer', 'assignment', 'Gán giảng viên phản biện.', 6],
    ['update', 'period', 'Cập nhật thông tin đợt.', 3], ['create', 'milestone', 'Tạo mốc tiến độ.', 4], ['update', 'user', 'Cập nhật hồ sơ tài khoản.', 5], ['topic_supervisor', 'topic', 'Chỉ định giảng viên hướng dẫn.', 5],
    ['create', 'user', 'Tạo tài khoản mới.', 2], ['roles', 'user', 'Thay đổi vai trò tài khoản.', 1], ['cancel', 'assignment', 'Hủy phân công theo đề nghị của sinh viên.', 1], ['login_locked', 'user', 'Tạm khóa đăng nhập do nhập sai vượt số lần cho phép.', 1]];
$weights = array_column($actions, 3);
$actorPool = [];
foreach ($admins as $id) { $actorPool[] = [$id, 'admin']; }
foreach ($heads as $id) { $actorPool[] = [$id, 'department_head']; }
foreach (array_slice($lectIds, 0, 25) as $id) { $actorPool[] = [$id, 'lecturer']; }
foreach (array_slice(array_keys($students), 0, 120) as $id) { $actorPool[] = [$id, 'student']; }
foreach ($ents as $e) { $actorPool[] = [$e['reps'][0], 'enterprise']; }
$nameOf = array_column(q('SELECT id, username FROM users'), 'username', 'id');
$logRows = [];
for ($i = 0; $i < 1000; $i++) {
    $x = mt_rand(1, array_sum($weights));
    foreach ($actions as $a) { $x -= $a[3]; if ($x <= 0) { break; } }
    [$act, $tt, $desc] = $a;
    $mgmt = in_array($act, ['approve', 'reject', 'assign', 'publish', 'assign_reviewer', 'topic_supervisor', 'cancel', 'create', 'update', 'roles'], true);
    $cand = array_values(array_filter($actorPool, fn($p) => $mgmt ? in_array($p[1], ['admin', 'department_head'], true) : true));
    if (in_array($act, ['approve', 'reject', 'assign', 'publish', 'assign_reviewer', 'topic_supervisor', 'cancel'], true)) { $cand = array_values(array_filter($actorPool, fn($p) => $p[1] === 'department_head')); }
    if (in_array($act, ['update', 'create', 'roles'], true) && $tt !== 'milestone') { $cand = array_values(array_filter($actorPool, fn($p) => $p[1] === 'admin')); }
    [$aid, $arole] = pick($cand);
    $fail = $act === 'login_locked' || ($act === 'login' && chance(6));
    $off = -mt_rand(0, 120);
    $target = match ($tt) { 'topic' => pick(array_keys($allTopics)), 'user' => pick(array_keys($nameOf)), 'period' => $PER[pick(array_keys($PER))]['id'], default => null };
    $logRows[] = [D($off, tm()), $aid, $nameOf[$aid] ?? 'unknown', $arole, $act, $tt, $target, $fail ? 'failure' : 'success', $fail && $act === 'login' ? 'Đăng nhập thất bại: sai thông tin xác thực.' : $desc,
        '10.' . mt_rand(10, 60) . '.' . mt_rand(0, 250) . '.' . mt_rand(2, 250)];
}
usort($logRows, fn($a, $b) => strcmp($a[0], $b[0]));
foreach ($logRows as [$at, $aid, $an, $ar, $act, $tt, $target, $res, $desc, $ip]) {
    ins('audit_logs', ['actor_id' => $aid, 'actor_name' => $an, 'actor_role' => $ar, 'action' => $act, 'target_type' => $tt, 'target_id' => $target, 'result' => $res, 'description' => $desc, 'ip_address' => $ip, 'created_at' => $at]);
}

// ------------------------------------------------------------------ P. trạng thái cuối của đợt
foreach ($PER as $key => $per) { ex('UPDATE internship_periods SET status=? WHERE id=?', [$per['final'], $per['id']]); }
file_put_contents(sys_get_temp_dir() . '/enrich_periods.json', json_encode(array_map(fn($p) => ['id' => $p['id'], 'code' => $p['code'], 'type' => $p['type']], $PER)));
echo "Hoàn tất.\n";
require_once __DIR__ . '/eligibility_data.php';
$eligibilityPlan = periodEligibilityPlan($pdo);
foreach ($eligibilityPlan['additions'] as $entry) {
    ex('INSERT IGNORE INTO project_eligible_students(period_id,student_id) VALUES(?,?)', [$entry['period_id'],$entry['student_id']]);
}
echo 'Bổ sung danh sách đủ điều kiện: ' . count($eligibilityPlan['additions']) . " liên kết.\n";
