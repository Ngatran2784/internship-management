<?php
declare(strict_types=1);

/**
 * Bộ tiêu chí Rubric ĐỀ XUẤT, chờ Bộ môn chốt trước khi áp dụng.
 * Mỗi tiêu chí: [mã, tên, trọng số %, mô tả mức đạt]. Thang điểm từng tiêu chí 10.
 * Tổng trọng số mỗi phiếu bằng 100%.
 */
return [
    'HK1-2026-TT' => [
        'supervisor' => [
            'name' => 'Phiếu đánh giá của giảng viên hướng dẫn - Thực tập tốt nghiệp',
            'description' => 'Giảng viên hướng dẫn đánh giá quá trình và kết quả thực tập tại doanh nghiệp.',
            'criteria' => [
                ['TC1', 'Thái độ, tính chủ động và chấp hành kế hoạch thực tập', 20, 'Tham gia đầy đủ, chủ động trao đổi, tuân thủ nội quy doanh nghiệp.'],
                ['TC2', 'Nhật ký và báo cáo tiến độ đúng hạn', 15, 'Nộp nhật ký tuần và báo cáo theo mốc, nội dung phản ánh đúng công việc.'],
                ['TC3', 'Mức độ hoàn thành nhiệm vụ chuyên môn', 35, 'Hoàn thành công việc được giao, chất lượng sản phẩm đạt yêu cầu của doanh nghiệp.'],
                ['TC4', 'Chất lượng báo cáo thực tập', 20, 'Nội dung đầy đủ, mạch lạc, trình bày đúng quy định.'],
                ['TC5', 'Vận dụng kiến thức và kỹ năng làm việc nhóm', 10, 'Áp dụng kiến thức chuyên ngành, phối hợp hiệu quả với nhóm.'],
            ],
        ],
        'reviewer' => [
            'name' => 'Phiếu đánh giá của giảng viên phản biện - Thực tập tốt nghiệp',
            'description' => 'Giảng viên phản biện đánh giá báo cáo và kết quả thực tập.',
            'criteria' => [
                ['TC1', 'Tính đúng đắn và đầy đủ của nội dung báo cáo', 35, 'Mô tả đúng bối cảnh, công việc và kết quả thực tập.'],
                ['TC2', 'Kết quả đạt được so với mục tiêu', 30, 'Sản phẩm hoặc kết quả đáp ứng mục tiêu đề tài.'],
                ['TC3', 'Hình thức trình bày và trích dẫn', 15, 'Bố cục, chính tả, hình vẽ và tài liệu tham khảo đúng quy định.'],
                ['TC4', 'Trả lời câu hỏi phản biện', 20, 'Trả lời đúng trọng tâm, hiểu rõ phần việc đã thực hiện.'],
            ],
        ],
    ],
    'HK2-2026-DA' => [
        'supervisor' => [
            'name' => 'Phiếu đánh giá của giảng viên hướng dẫn - Đồ án tốt nghiệp',
            'description' => 'Giảng viên hướng dẫn đánh giá quá trình thực hiện và kết quả đồ án.',
            'criteria' => [
                ['TC1', 'Tinh thần, thái độ và tiến độ thực hiện', 15, 'Làm việc đều đặn, đúng kế hoạch, chủ động báo cáo.'],
                ['TC2', 'Phân tích và thiết kế giải pháp', 25, 'Xác định đúng yêu cầu, giải pháp có cơ sở và phù hợp.'],
                ['TC3', 'Mức độ hoàn thành và chất lượng sản phẩm', 35, 'Sản phẩm vận hành đúng chức năng, được kiểm chứng.'],
                ['TC4', 'Chất lượng quyển báo cáo', 15, 'Nội dung đầy đủ, trình bày đúng quy định.'],
                ['TC5', 'Tính mới và khả năng ứng dụng', 10, 'Có đóng góp mới hoặc khả năng áp dụng thực tế.'],
            ],
        ],
        'reviewer' => [
            'name' => 'Phiếu đánh giá của giảng viên phản biện - Đồ án tốt nghiệp',
            'description' => 'Giảng viên phản biện đánh giá quyển đồ án và sản phẩm.',
            'criteria' => [
                ['TC1', 'Tính cấp thiết và mục tiêu đề tài', 10, 'Nêu rõ vấn đề, mục tiêu và phạm vi.'],
                ['TC2', 'Cơ sở lý thuyết và phương pháp', 20, 'Lựa chọn phương pháp phù hợp, trình bày có căn cứ.'],
                ['TC3', 'Kết quả và sản phẩm', 35, 'Kết quả đạt mục tiêu, sản phẩm được đánh giá thực nghiệm.'],
                ['TC4', 'Hình thức quyển đồ án', 15, 'Bố cục, chính tả, trích dẫn đúng quy định.'],
                ['TC5', 'Trả lời câu hỏi phản biện', 20, 'Trả lời đúng trọng tâm, làm rõ các điểm được hỏi.'],
            ],
        ],
    ],
];
