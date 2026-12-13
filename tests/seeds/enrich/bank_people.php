<?php
declare(strict_types=1);
/** Ngân hàng tên người và doanh nghiệp hư cấu. Không dùng dữ liệu cá nhân thật. */
return [
    'surnames' => ['Nguyễn', 'Nguyễn', 'Nguyễn', 'Trần', 'Trần', 'Lê', 'Lê', 'Phạm', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Lý', 'Đinh', 'Trịnh', 'Mai', 'Lâm', 'Tạ', 'Cao', 'Châu', 'Thái', 'Quách', 'Triệu', 'Lương'],
    'male_mid' => ['Văn', 'Minh', 'Quốc', 'Hữu', 'Đức', 'Thanh', 'Gia', 'Hoàng', 'Xuân', 'Công', 'Ngọc', 'Trung', 'Bảo', 'Quang', 'Tuấn', 'Thế', 'Đình', 'Anh', 'Trọng', 'Nhật'],
    'female_mid' => ['Thị', 'Ngọc', 'Thanh', 'Thu', 'Hồng', 'Mỹ', 'Kim', 'Phương', 'Bích', 'Diễm', 'Khánh', 'Như', 'Thùy', 'Hà', 'Tuyết', 'Quỳnh', 'Lan', 'Bảo', 'Minh', 'Gia'],
    'male_given' => ['Anh', 'Bảo', 'Cường', 'Dũng', 'Đạt', 'Duy', 'Hải', 'Hiếu', 'Hoàng', 'Huy', 'Hưng', 'Khang', 'Khoa', 'Kiên', 'Lâm', 'Long', 'Minh', 'Nam', 'Nghĩa', 'Phát', 'Phong', 'Phúc', 'Quân', 'Sơn', 'Tài', 'Thắng', 'Thành', 'Thiện', 'Tín', 'Toàn', 'Trung', 'Tuấn', 'Việt', 'Vinh', 'Vũ', 'Hào', 'Đức', 'Nhân', 'Thịnh', 'Quang', 'Bách', 'Khải', 'Lộc', 'Hậu', 'Tú', 'Trí', 'Luân', 'Kiệt'],
    'female_given' => ['An', 'Anh', 'Chi', 'Dung', 'Giang', 'Hà', 'Hạnh', 'Hiền', 'Hoa', 'Hương', 'Lan', 'Linh', 'Loan', 'Mai', 'My', 'Ngân', 'Ngọc', 'Nhi', 'Nhung', 'Oanh', 'Phương', 'Quyên', 'Quỳnh', 'Thảo', 'Thủy', 'Trang', 'Trinh', 'Trúc', 'Uyên', 'Vân', 'Vy', 'Yến', 'Tâm', 'Thư', 'Hân', 'Diệp', 'Khuê', 'Ngà', 'Châu', 'Dương', 'Nguyệt', 'Phụng', 'Sương', 'Thương'],
    'degrees' => ['Tiến sĩ', 'Thạc sĩ', 'Thạc sĩ', 'Tiến sĩ', 'Phó giáo sư, Tiến sĩ'],
    // [mã, tên, lĩnh vực hoạt động, địa chỉ, nhóm lĩnh vực đề tài, ngành hiển thị]
    'enterprises' => [
        ['SAOVIET', 'Công ty TNHH Giải pháp Phần mềm Sao Việt', 'Phát triển phần mềm', 'Tầng 6, Tòa nhà Hưng Thịnh, Quận 1, Thành phố Hồ Chí Minh', ['web', 'testing']],
        ['HAIDANG', 'Công ty Cổ phần Công nghệ Hải Đăng', 'Phát triển phần mềm và hệ thống thông tin', 'Đường Nguyễn Văn Linh, Quận Hải Châu, Thành phố Đà Nẵng', ['database', 'web']],
        ['BENTHANH', 'Công ty TNHH Dữ liệu và Trí tuệ nhân tạo Bến Thành', 'Trí tuệ nhân tạo', 'Đường Lê Lợi, Quận 3, Thành phố Hồ Chí Minh', ['ai', 'nlp']],
        ['LACHONG', 'Công ty Cổ phần Giải pháp Số Lạc Hồng', 'Chuyển đổi số', 'Khu công nghệ cao, Thành phố Thủ Đức', ['web', 'cloud']],
        ['DONGPHUONG', 'Công ty TNHH Thiết kế Web Đông Phương', 'Thiết kế website', 'Phố Trần Duy Hưng, Quận Cầu Giấy, Thành phố Hà Nội', ['web']],
        ['TANCANG', 'Công ty Cổ phần Kiểm thử Phần mềm Tân Cảng', 'Kiểm thử phần mềm', 'Đường Điện Biên Phủ, Quận Bình Thạnh, Thành phố Hồ Chí Minh', ['testing']],
        ['SONGHAU', 'Công ty TNHH Phân tích Dữ liệu Sông Hậu', 'Phân tích dữ liệu', 'Đường 30 Tháng 4, Quận Ninh Kiều, Thành phố Cần Thơ', ['data']],
        ['THANHBINH', 'Công ty Cổ phần An toàn Thông tin Thanh Bình', 'An toàn thông tin', 'Phố Láng Hạ, Quận Đống Đa, Thành phố Hà Nội', ['security']],
        ['VANPHUC', 'Công ty TNHH Thương mại Điện tử Vạn Phúc', 'Thương mại điện tử', 'Đường Cộng Hòa, Quận Tân Bình, Thành phố Hồ Chí Minh', ['web', 'data']],
        ['GIAPHONG', 'Công ty Cổ phần Ứng dụng Di động Gia Phong', 'Phát triển ứng dụng di động', 'Đường Võ Văn Tần, Quận 3, Thành phố Hồ Chí Minh', ['mobile']],
        ['VIETTHANH', 'Công ty TNHH Hạ tầng Mạng Việt Thành', 'Hạ tầng mạng', 'Đường Lạch Tray, Quận Ngô Quyền, Thành phố Hải Phòng', ['network', 'security']],
        ['TINHVAN', 'Công ty Cổ phần Công nghệ Tinh Vân', 'Trí tuệ nhân tạo và IoT', 'Đường Nguyễn Hữu Thọ, Quận Cẩm Lệ, Thành phố Đà Nẵng', ['iot', 'ai']],
        ['HOANGLONG', 'Công ty TNHH Giải pháp Đám mây Hoàng Long', 'Điện toán đám mây', 'Đường Phạm Văn Đồng, Quận Bắc Từ Liêm, Thành phố Hà Nội', ['cloud']],
        ['MEKONG', 'Công ty Cổ phần Phần mềm Quản trị Mê Kông', 'Phần mềm quản trị doanh nghiệp', 'Đường Hòa Bình, Quận Ninh Kiều, Thành phố Cần Thơ', ['database', 'web']],
        ['PHUOCAN', 'Công ty TNHH Tự động hóa Thông minh Phước An', 'Tự động hóa và IoT', 'Khu công nghiệp Sóng Thần, Thành phố Dĩ An, tỉnh Bình Dương', ['iot']],
        ['KHAIMINH', 'Công ty Cổ phần Công nghệ Giáo dục Khai Minh', 'Công nghệ giáo dục', 'Đường Hoàng Quốc Việt, Quận Cầu Giấy, Thành phố Hà Nội', ['web', 'nlp']],
        ['TRUONGSON', 'Công ty TNHH Phát triển Phần mềm Trường Sơn', 'Phát triển phần mềm và ứng dụng di động', 'Đường Nguyễn Thị Minh Khai, Quận 1, Thành phố Hồ Chí Minh', ['mobile', 'web']],
        ['NHATTIN', 'Công ty Cổ phần Dịch vụ Thanh toán Nhất Tín', 'Công nghệ tài chính', 'Phố Duy Tân, Quận Cầu Giấy, Thành phố Hà Nội', ['testing', 'security']],
        ['HOABINH', 'Công ty TNHH Logistics Số Hòa Bình', 'Chuyển đổi số trong logistics', 'Đường Quang Trung, Quận Gò Vấp, Thành phố Hồ Chí Minh', ['data', 'algo']],
        ['CUULONG', 'Công ty Cổ phần Trung tâm Dữ liệu Cửu Long', 'Trung tâm dữ liệu và điện toán đám mây', 'Đường Trần Hưng Đạo, Quận Ninh Kiều, Thành phố Cần Thơ', ['cloud', 'database']],
    ],
];
