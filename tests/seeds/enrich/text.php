<?php
declare(strict_types=1);
/** Sinh nội dung nhật ký, báo cáo, nhận xét gắn với đề tài. Mọi chuỗi đều hư cấu. */

function lowerFirst(string $s): string
{
    return mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

/** Đối tượng của đề tài (bỏ động từ mở đầu) để chèn vào câu. */
function topicSubject(string $name): string
{
    $name = preg_replace('/^(Nghiên cứu và xây dựng|Nghiên cứu, thiết kế|Nghiên cứu, xây dựng|Thiết kế và cài đặt|Thiết kế và triển khai|Xây dựng|Phát triển|Triển khai|Nghiên cứu)\s+/u', '', $name);
    return lowerFirst($name);
}

/** Công nghệ bám theo lĩnh vực và công cụ được nêu rõ trong tên; không gán độc lập với chủ đề. */
function topicTechnologies(array $domain, string $name, array $preferred = []): array
{
    $tech = array_values(array_unique(array_intersect($preferred, $domain['tech'])));
    if (!$tech) $tech = array_slice($domain['tech'], 0, 2);
    $rules = [
        '/vpn|mạng riêng ảo/iu' => ['wireguard', 'pfsense'],
        '/không dây|wi-fi|ipv6/iu' => ['cisco packet tracer', 'linux'],
        '/Cypress/iu' => ['cypress', 'selenium'],
        '/Min-Cost Max-Flow/iu' => ['c++', 'networkx'],
        '/RFID/iu' => ['esp32', 'mqtt'],
    ];
    if (($domain['label'] ?? '') === 'kiểm thử phần mềm') $rules['/API/iu'] = ['postman', 'jmeter'];
    foreach ($rules as $pattern => $values) {
        if (preg_match($pattern, $name) && !array_diff($values, $domain['tech'])) $tech = $values;
    }
    return $tech;
}

const PHASES = [
    [
        'Làm quen với môi trường làm việc và nhận nhiệm vụ liên quan đến {S}; cài đặt công cụ {T} và đọc tài liệu hiện có.',
        'Họp với người hướng dẫn để thống nhất phạm vi công việc về {S}, thiết lập môi trường {T} và kho mã nguồn dùng chung.',
    ],
    [
        'Khảo sát yêu cầu và quy trình nghiệp vụ liên quan đến {S}, ghi nhận yêu cầu chức năng và phi chức năng.',
        'Trao đổi với người dùng dự kiến, tổng hợp danh sách yêu cầu và mức độ ưu tiên cho {S}.',
    ],
    [
        'Phân tích và đặc tả yêu cầu, vẽ sơ đồ use case và luồng xử lý chính cho {S}.',
        'Hoàn thiện tài liệu đặc tả yêu cầu của {S}, chốt phạm vi chức năng cùng người hướng dẫn.',
    ],
    [
        'Thiết kế kiến trúc tổng thể và thiết kế chi tiết {A} cho {S}; lựa chọn công nghệ {T}.',
        'Thiết kế cơ sở dữ liệu, giao diện và {A} của {S}; so sánh hai phương án công nghệ {T} và {T2}.',
    ],
    [
        'Cài đặt {A} bằng {T}, hoàn thành khoảng một phần ba khối lượng chính của {S}.',
        'Bắt đầu lập trình {A} của {S} bằng {T}, đã chạy được luồng cơ bản.',
    ],
    [
        'Tiếp tục cài đặt {A}, tích hợp với phần đã hoàn thành và sửa các lỗi phát sinh khi chạy thử.',
        'Hoàn thiện {A}, nối với {T2} và chạy thử toàn bộ luồng chính của {S}.',
    ],
    [
        'Xây dựng thêm {A} và kết nối với {T2}; viết tài liệu mô tả cách sử dụng cho phần đã làm.',
        'Bổ sung {A}, chuẩn hóa mã nguồn theo quy ước nhóm và viết hướng dẫn sử dụng cho phần đã hoàn thành.',
    ],
    [
        'Kiểm tra {A} theo kịch bản đã soạn, ghi nhận và khắc phục lỗi; bổ sung kiểm tra dữ liệu đầu vào.',
        'Soạn các ca kiểm tra cho {S}, chạy lại {A} và sửa các lỗi mức nghiêm trọng cao.',
    ],
    [
        'Tối ưu hiệu năng và hoàn thiện {A} của {S} dựa trên góp ý của người hướng dẫn.',
        'Đo thời gian xử lý, cải thiện {A} và cập nhật giao diện của {S} theo phản hồi.',
    ],
    [
        'Triển khai {S} trên môi trường gần với thực tế, thu thập phản hồi và điều chỉnh.',
        'Cho một nhóm người dùng thử {S}, ghi nhận phản hồi về {A} và lên danh sách việc cần chỉnh sửa.',
    ],
    [
        'Hoàn thiện tài liệu kỹ thuật, hướng dẫn sử dụng và chuẩn bị nội dung báo cáo cho {S}.',
        'Viết tài liệu thiết kế, tài liệu hướng dẫn cài đặt và tổng hợp số liệu kết quả của {S}.',
    ],
    [
        'Tổng hợp kết quả, rà soát toàn bộ sản phẩm và chuẩn bị nội dung trình bày cuối kỳ về {S}.',
        'Rà soát lần cuối {S}, hoàn thiện báo cáo và chuẩn bị bản trình bày kết quả.',
    ],
];
const PHASE_SHORT = [
    'làm quen môi trường và nhận nhiệm vụ', 'khảo sát yêu cầu', 'đặc tả yêu cầu', 'thiết kế hệ thống', 'bắt đầu cài đặt', 'tiếp tục cài đặt và tích hợp',
    'bổ sung chức năng và viết tài liệu', 'kiểm tra và sửa lỗi', 'tối ưu và hoàn thiện', 'thử nghiệm với người dùng', 'hoàn thiện tài liệu', 'tổng hợp và chuẩn bị báo cáo',
];
const DIFFICULTIES = [
    'Chưa quen với {T} nên mất thêm thời gian đọc tài liệu và thử nghiệm.',
    'Yêu cầu về {A} còn chưa rõ, cần hỏi lại người hướng dẫn để thống nhất.',
    'Phát sinh lỗi khi tích hợp giữa các thành phần, mất vài buổi để xác định nguyên nhân.',
    'Dữ liệu đầu vào chưa đầy đủ nên phải bổ sung dữ liệu thử nghiệm.',
    'Lịch học trên lớp trùng với lịch làm việc nên phải sắp xếp lại thời gian.',
    'Môi trường chạy thử khác môi trường phát triển nên một số chức năng chạy chưa ổn định.',
    'Chưa có đủ quyền truy cập hệ thống để thử nghiệm, đang chờ được cấp.',
    'Hiệu năng của {A} chưa đạt mong muốn khi tăng lượng dữ liệu.',
];
const LOG_SUFFIX = [
    'Hoàn thành {n} hạng mục trong kế hoạch tuần.',
    'Đã trao đổi với người hướng dẫn và nhận {n} góp ý cần xử lý.',
    'Còn {n} hạng mục dở dang, chuyển sang tuần sau.',
    'Đã ghi lại {n} vấn đề phát sinh để thảo luận ở buổi họp tiếp theo.',
];
const SUP_COMMENTS = [
    'Đã xem, tiến độ phù hợp kế hoạch.',
    'Nội dung cụ thể, cần bổ sung minh chứng ở tuần sau.',
    'Đồng ý. Lưu ý ghi rõ kết quả định lượng của từng hạng mục.',
    'Tiến độ ổn, chú ý thêm phần kiểm tra chất lượng.',
    'Cần bám sát kế hoạch hơn và báo lại sớm khi gặp vướng mắc.',
];
const REJECT_LOG = 'Nội dung còn chung chung, yêu cầu viết lại cụ thể công việc đã làm và kết quả đạt được.';

/** Nội dung nhật ký tuần $week (1..) của đề tài thuộc lĩnh vực $dom. $seed giữ kết quả ổn định. */
function logContent(array $dom, string $topicName, int $week, int $total, int $seedKey): array
{
    mt_srand($seedKey * 131 + $week);
    $p = (int)floor(($week - 1) * (count(PHASES) - 1) / max(1, $total - 1));
    $p = max(0, min(count(PHASES) - 1, $p));
    $S = topicSubject($topicName);
    $rep = [
        '{S}' => $S,
        '{T}' => $dom['tech'][mt_rand(0, count($dom['tech']) - 1)],
        '{T2}' => $dom['tech'][mt_rand(0, count($dom['tech']) - 1)],
        '{A}' => $dom['artifacts'][mt_rand(0, count($dom['artifacts']) - 1)],
        '{n}' => (string)mt_rand(2, 6),
    ];
    $work = strtr(PHASES[$p][mt_rand(0, 1)], $rep) . ' ' . strtr(LOG_SUFFIX[mt_rand(0, count(LOG_SUFFIX) - 1)], $rep);
    $diff = mt_rand(1, 10) <= 7 ? strtr(DIFFICULTIES[mt_rand(0, count(DIFFICULTIES) - 1)], $rep) : null;
    $np = min($p + 1, count(PHASES) - 1);
    $plan = 'Tuần tới: ' . PHASE_SHORT[$np] . ' cho ' . $S . '.';
    return [$work, $diff, $plan];
}

const REVIEW_APPROVED = [
    'Báo cáo đầy đủ nội dung theo yêu cầu của mốc, trình bày rõ ràng. Đồng ý duyệt.',
    'Nội dung bám sát đề tài, có minh chứng cụ thể. Đạt yêu cầu của mốc.',
    'Khối lượng công việc đúng kế hoạch, trình bày mạch lạc. Duyệt báo cáo.',
    'Báo cáo đạt yêu cầu; cần chú ý hoàn thiện phần tài liệu ở mốc tiếp theo.',
    'Kết quả thực hiện rõ ràng, có số liệu kèm theo. Đồng ý duyệt.',
];
const REVIEW_RESUBMIT = [
    ['Báo cáo chưa làm rõ phần đã hoàn thành so với kế hoạch.', 'Bổ sung bảng đối chiếu khối lượng đã làm với kế hoạch và nêu rõ nguyên nhân phần chậm.'],
    ['Thiếu minh chứng cho kết quả đã nêu.', 'Bổ sung ảnh chụp màn hình, số liệu đo hoặc nhật ký chạy thực tế.'],
    ['Phần phân tích phương án còn sơ sài.', 'Bổ sung so sánh ít nhất hai phương án và lý do lựa chọn.'],
    ['Cấu trúc báo cáo chưa đúng mẫu quy định.', 'Chỉnh lại mục lục, đánh số hình bảng và bổ sung tài liệu tham khảo.'],
];
const REVIEW_COMMENT = [
    'Đã nhận báo cáo, cần bổ sung thêm số liệu ở phần kết quả trong lần nộp tiếp theo.',
    'Nội dung ổn, đề nghị bổ sung thêm phần đánh giá khó khăn và hướng xử lý.',
    'Doanh nghiệp ghi nhận sinh viên hoàn thành công việc được giao trong giai đoạn này.',
];
const REVIEW_REJECTED = 'Báo cáo chưa đáp ứng yêu cầu tối thiểu của mốc: nội dung sơ sài, thiếu kết quả cụ thể. Cần làm lại.';
const STUDENT_NOTES = [
    'Em nộp báo cáo của mốc này, mong thầy cô góp ý.',
    'Báo cáo đã cập nhật theo kế hoạch tuần vừa qua.',
    'Em gửi bản báo cáo kèm các hình ảnh minh họa kết quả.',
    'Em nộp bản chỉnh sửa theo nhận xét của lần trước.',
    null,
];

const MILESTONES_INTERNSHIP = [
    ['Nộp kế hoạch thực tập', 'Kế hoạch công việc theo tuần đã thống nhất với người hướng dẫn tại doanh nghiệp và giảng viên.'],
    ['Báo cáo làm quen môi trường và quy trình làm việc', 'Mô tả môi trường làm việc, công cụ sử dụng và nhiệm vụ được giao.'],
    ['Báo cáo giữa kỳ', 'Tổng hợp khối lượng đã hoàn thành, khó khăn và điều chỉnh kế hoạch.'],
    ['Báo cáo tiến độ thực hiện công việc được giao', 'Kết quả cụ thể của từng nhiệm vụ, kèm minh chứng.'],
    ['Nộp báo cáo thực tập hoàn chỉnh', 'Quyển báo cáo thực tập đầy đủ theo mẫu của khoa.'],
    ['Nộp bản tổng hợp kết quả và đánh giá của đơn vị tiếp nhận', 'Bản đánh giá của người hướng dẫn tại đơn vị và tự đánh giá của sinh viên.'],
    ['Báo cáo bổ sung và hoàn thiện hồ sơ thực tập', 'Hoàn thiện hồ sơ, xác nhận của đơn vị thực tập.'],
    ['Tổng kết đợt thực tập', 'Buổi tổng kết và nhận xét chung của giảng viên hướng dẫn.'],
];
const MILESTONES_PROJECT = [
    ['Nộp đề cương chi tiết', 'Mục tiêu, phạm vi, phương pháp và kế hoạch thực hiện đồ án.'],
    ['Báo cáo phân tích và thiết kế hệ thống', 'Kết quả khảo sát, đặc tả yêu cầu và thiết kế tổng thể.'],
    ['Báo cáo tiến độ lần 1', 'Khoảng 40% khối lượng chính, kèm bản chạy thử đầu tiên.'],
    ['Báo cáo tiến độ lần 2', 'Khoảng 75% khối lượng chính và kết quả đánh giá sơ bộ.'],
    ['Nộp quyển báo cáo đồ án', 'Quyển báo cáo hoàn chỉnh theo mẫu quy định của khoa.'],
    ['Nộp bản chỉnh sửa sau góp ý', 'Quyển báo cáo đã chỉnh sửa theo nhận xét của giảng viên hướng dẫn.'],
    ['Chuẩn bị hồ sơ bảo vệ', 'Hồ sơ, bản trình chiếu và sản phẩm cho buổi bảo vệ.'],
    ['Nộp hồ sơ lưu trữ', 'Mã nguồn, tài liệu và quyển báo cáo bản cuối.'],
];

const RUBRICS = [
    'internship' => [
        'supervisor' => ['Phiếu đánh giá của giảng viên hướng dẫn thực tập', 'Đánh giá quá trình thực tập: thái độ, mức độ hoàn thành, kiến thức và báo cáo.', [
            ['TC1', 'Thái độ và tinh thần làm việc', 15, 'Chủ động, đúng giờ, tuân thủ quy định của đơn vị thực tập.'],
            ['TC2', 'Mức độ hoàn thành công việc được giao', 30, 'Khối lượng và chất lượng công việc so với kế hoạch đã thống nhất.'],
            ['TC3', 'Kiến thức và kỹ năng chuyên môn', 25, 'Vận dụng kiến thức đã học và học thêm công nghệ cần thiết.'],
            ['TC4', 'Chất lượng nhật ký và báo cáo thực tập', 20, 'Nhật ký đầy đủ, báo cáo rõ ràng, có minh chứng.'],
            ['TC5', 'Giao tiếp và làm việc nhóm', 10, 'Phối hợp với người hướng dẫn và các thành viên khác.'],
        ]],
        'reviewer' => ['Phiếu đánh giá của giảng viên phản biện thực tập', 'Đánh giá báo cáo và kết quả thực tập từ góc độ độc lập.', [
            ['TC1', 'Mức độ phù hợp của nội dung với đề tài', 20, 'Nội dung báo cáo bám sát nhiệm vụ của đề tài.'],
            ['TC2', 'Chất lượng sản phẩm hoặc giải pháp', 35, 'Tính đúng đắn, đầy đủ và khả năng sử dụng của kết quả.'],
            ['TC3', 'Chất lượng quyển báo cáo', 20, 'Bố cục, văn phong, hình bảng và tài liệu tham khảo.'],
            ['TC4', 'Khả năng trình bày và trả lời câu hỏi', 15, 'Giải thích rõ ràng, trả lời đúng trọng tâm.'],
            ['TC5', 'Tính ứng dụng và hướng phát triển', 10, 'Khả năng áp dụng thực tế và đề xuất mở rộng.'],
        ]],
    ],
    'graduation_project' => [
        'supervisor' => ['Phiếu đánh giá của giảng viên hướng dẫn đồ án', 'Đánh giá quá trình thực hiện đồ án tốt nghiệp của sinh viên.', [
            ['TC1', 'Tinh thần, thái độ và mức độ chủ động', 15, 'Chủ động liên hệ, báo cáo đúng hẹn, tiếp thu góp ý.'],
            ['TC2', 'Tiến độ thực hiện đồ án', 20, 'Hoàn thành các mốc đúng hạn theo kế hoạch.'],
            ['TC3', 'Kiến thức chuyên môn và kỹ năng thực hiện', 30, 'Nền tảng lý thuyết, khả năng giải quyết vấn đề kỹ thuật.'],
            ['TC4', 'Chất lượng sản phẩm', 25, 'Mức độ hoàn thiện và độ tin cậy của sản phẩm.'],
            ['TC5', 'Chất lượng quyển báo cáo', 10, 'Bố cục, văn phong, trích dẫn và tính nhất quán.'],
        ]],
        'reviewer' => ['Phiếu đánh giá của giảng viên phản biện đồ án', 'Phản biện độc lập quyển báo cáo và sản phẩm đồ án.', [
            ['TC1', 'Tính cấp thiết và mục tiêu của đề tài', 15, 'Lý do chọn đề tài, mục tiêu rõ ràng và khả thi.'],
            ['TC2', 'Cơ sở lý thuyết và phương pháp thực hiện', 25, 'Lựa chọn phương pháp hợp lý, có so sánh và lập luận.'],
            ['TC3', 'Kết quả và sản phẩm đạt được', 35, 'Kết quả đo được, so sánh với mục tiêu ban đầu.'],
            ['TC4', 'Trình bày báo cáo và trả lời câu hỏi', 15, 'Trình bày mạch lạc, trả lời đúng trọng tâm.'],
            ['TC5', 'Khả năng ứng dụng và hướng phát triển', 10, 'Giá trị thực tiễn và đề xuất mở rộng.'],
        ]],
    ],
];
