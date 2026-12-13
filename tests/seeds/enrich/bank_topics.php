<?php
declare(strict_types=1);
/**
 * Ngân hàng đề tài và hồ sơ chuyên môn theo lĩnh vực. Dữ liệu hư cấu, dùng cho trình sinh bộ hồ sơ nghiệp vụ.
 * Mục bắt đầu bằng chữ hoa là tên đề tài đầy đủ; mục bắt đầu bằng chữ thường là đối tượng, tên đề tài = động từ + đối tượng.
 */
return [
    'departments' => [
        1 => ['code' => 'CNPM', 'name' => 'Công nghệ phần mềm', 'domains' => ['web', 'mobile', 'testing']],
        2 => ['code' => 'HTTT', 'name' => 'Hệ thống thông tin', 'domains' => ['database', 'web', 'data']],
        3 => ['code' => 'KHMT', 'name' => 'Khoa học máy tính', 'domains' => ['algo', 'ai', 'iot']],
        4 => ['code' => 'MMT', 'name' => 'Mạng máy tính và An toàn thông tin', 'domains' => ['network', 'security', 'cloud']],
        5 => ['code' => 'TTNT', 'name' => 'Trí tuệ nhân tạo và Khoa học dữ liệu', 'domains' => ['ai', 'nlp', 'data']],
    ],
    'domains' => [
        'web' => ['label' => 'phát triển ứng dụng web', 'tech' => ['php', 'laravel', 'mysql', 'react', 'node.js', 'vue.js', 'docker'],
            'skills' => ['thiết kế cơ sở dữ liệu', 'xây dựng rest api', 'thiết kế giao diện người dùng', 'phân tích yêu cầu', 'quản lý phiên bản git'],
            'artifacts' => ['chức năng đăng nhập và phân quyền', 'module quản lý dữ liệu danh mục', 'giao diện trang quản trị', 'api nghiệp vụ chính', 'chức năng tìm kiếm và lọc dữ liệu', 'trang báo cáo thống kê']],
        'mobile' => ['label' => 'phát triển ứng dụng di động', 'tech' => ['flutter', 'kotlin', 'react native', 'firebase', 'sqlite', 'swift'],
            'skills' => ['thiết kế trải nghiệm người dùng', 'lập trình bất đồng bộ', 'gọi api từ ứng dụng di động', 'quản lý trạng thái ứng dụng'],
            'artifacts' => ['màn hình đăng nhập và hồ sơ cá nhân', 'luồng nghiệp vụ chính trên ứng dụng', 'chức năng thông báo đẩy', 'lưu trữ dữ liệu cục bộ', 'đồng bộ dữ liệu với máy chủ', 'màn hình danh sách và chi tiết']],
        'ai' => ['label' => 'trí tuệ nhân tạo', 'tech' => ['python', 'tensorflow', 'pytorch', 'scikit-learn', 'opencv', 'keras'],
            'skills' => ['tiền xử lý dữ liệu', 'đánh giá mô hình học máy', 'thống kê và xác suất', 'huấn luyện mạng nơ-ron'],
            'artifacts' => ['quy trình tiền xử lý và làm sạch dữ liệu', 'mô hình cơ sở để so sánh', 'mô hình chính và bộ siêu tham số', 'bộ chỉ số đánh giá', 'giao diện thử nghiệm mô hình', 'bảng so sánh kết quả các mô hình']],
        'data' => ['label' => 'khoa học dữ liệu', 'tech' => ['python', 'pandas', 'sql', 'power bi', 'apache spark', 'jupyter'],
            'skills' => ['trực quan hóa dữ liệu', 'thống kê mô tả', 'xây dựng quy trình etl', 'phân tích dữ liệu khám phá'],
            'artifacts' => ['quy trình thu thập và làm sạch dữ liệu', 'kho dữ liệu trung gian', 'bộ chỉ số phân tích', 'bảng điều khiển trực quan', 'mô hình phân tích chính', 'báo cáo kết quả phân tích']],
        'nlp' => ['label' => 'xử lý ngôn ngữ tự nhiên', 'tech' => ['python', 'phobert', 'spacy', 'transformers', 'underthesea', 'pytorch'],
            'skills' => ['tiền xử lý văn bản tiếng việt', 'trích xuất đặc trưng văn bản', 'đánh giá mô hình ngôn ngữ', 'gán nhãn dữ liệu'],
            'artifacts' => ['bộ dữ liệu văn bản đã gán nhãn', 'bước tách từ và chuẩn hóa tiếng Việt', 'mô hình phân loại văn bản', 'mô hình sinh câu trả lời', 'bộ chỉ số đánh giá', 'giao diện nhập văn bản và hiển thị kết quả']],
        'security' => ['label' => 'an ninh mạng', 'tech' => ['kali linux', 'wireshark', 'snort', 'python', 'burp suite', 'openssl'],
            'skills' => ['phân tích lỗ hổng bảo mật', 'mật mã học ứng dụng', 'giám sát nhật ký hệ thống', 'kiểm thử xâm nhập'],
            'artifacts' => ['kịch bản thu thập nhật ký', 'bộ luật phát hiện bất thường', 'môi trường mô phỏng tấn công', 'bảng điều khiển cảnh báo', 'báo cáo đánh giá rủi ro', 'quy trình xử lý sự cố']],
        'network' => ['label' => 'mạng máy tính', 'tech' => ['cisco packet tracer', 'mikrotik', 'zabbix', 'linux', 'pfsense', 'wireguard'],
            'skills' => ['thiết kế sơ đồ mạng', 'quản trị hệ thống linux', 'định tuyến và chuyển mạch', 'giám sát hạ tầng mạng'],
            'artifacts' => ['sơ đồ logic và vật lý của hệ thống mạng', 'cấu hình định tuyến và vlan', 'chính sách tường lửa', 'hệ thống giám sát băng thông', 'quy trình sao lưu cấu hình', 'tài liệu vận hành']],
        'iot' => ['label' => 'internet vạn vật', 'tech' => ['esp32', 'mqtt', 'arduino', 'raspberry pi', 'node-red', 'influxdb'],
            'skills' => ['lập trình vi điều khiển', 'giao thức truyền thông không dây', 'thu thập dữ liệu cảm biến', 'thiết kế mạch điện cơ bản'],
            'artifacts' => ['mạch thu thập dữ liệu cảm biến', 'chương trình nhúng trên vi điều khiển', 'kênh truyền dữ liệu mqtt', 'bảng điều khiển thời gian thực', 'cơ chế cảnh báo ngưỡng', 'bản đánh giá độ ổn định đường truyền']],
        'cloud' => ['label' => 'điện toán đám mây', 'tech' => ['docker', 'kubernetes', 'aws', 'gitlab ci', 'terraform', 'nginx'],
            'skills' => ['xây dựng quy trình ci/cd', 'đóng gói ứng dụng bằng container', 'giám sát hệ thống', 'quản lý hạ tầng bằng mã'],
            'artifacts' => ['tệp dockerfile và cấu hình container', 'quy trình tích hợp và triển khai liên tục', 'cấu hình cân bằng tải', 'hệ thống giám sát và cảnh báo', 'kịch bản dựng hạ tầng tự động', 'bản đo hiệu năng sau triển khai']],
        'database' => ['label' => 'cơ sở dữ liệu', 'tech' => ['postgresql', 'mysql', 'mongodb', 'redis', 'sql server', 'oracle'],
            'skills' => ['thiết kế cơ sở dữ liệu', 'tối ưu truy vấn sql', 'chuẩn hóa dữ liệu', 'sao lưu và phục hồi dữ liệu'],
            'artifacts' => ['sơ đồ thực thể liên kết', 'lược đồ quan hệ đã chuẩn hóa', 'tập thủ tục lưu trữ và chỉ mục', 'kịch bản nạp dữ liệu', 'bản đo hiệu năng truy vấn', 'quy trình sao lưu định kỳ']],
        'algo' => ['label' => 'thuật toán và tối ưu hóa', 'tech' => ['c++', 'python', 'java', 'networkx', 'or-tools', 'matlab'],
            'skills' => ['lý thuyết đồ thị', 'quy hoạch động', 'phân tích độ phức tạp thuật toán', 'tối ưu hóa tổ hợp'],
            'artifacts' => ['mô hình hóa bài toán', 'cài đặt thuật toán cơ sở', 'cài đặt thuật toán cải tiến', 'bộ dữ liệu đánh giá', 'bảng so sánh thời gian chạy', 'giao diện minh họa kết quả']],
        'testing' => ['label' => 'kiểm thử phần mềm', 'tech' => ['selenium', 'postman', 'jmeter', 'cypress', 'jira', 'junit'],
            'skills' => ['thiết kế ca kiểm thử', 'kiểm thử tự động', 'kiểm thử hiệu năng', 'quản lý lỗi'],
            'artifacts' => ['kế hoạch và chiến lược kiểm thử', 'bộ ca kiểm thử chức năng', 'kịch bản kiểm thử tự động', 'kịch bản kiểm thử tải', 'báo cáo lỗi và mức độ nghiêm trọng', 'bảng tổng hợp độ bao phủ']],
    ],
    // 16 đề tài mỗi lĩnh vực
    'subjects' => [
        'web' => [
            'hệ thống quản lý lịch hẹn bảo dưỡng ô tô', 'website quản lý thực tập và đồ án sinh viên', 'website thương mại điện tử đặc sản vùng miền',
            'hệ thống đặt phòng khách sạn trực tuyến', 'cổng thông tin việc làm cho sinh viên', 'hệ thống quản lý thư viện thông minh',
            'nền tảng học trực tuyến có chấm bài tự động', 'hệ thống quản lý cửa hàng điện máy', 'website đặt vé sự kiện và quản lý check-in',
            'hệ thống quản lý nhà trọ và hóa đơn điện nước', 'cổng đăng ký khám bệnh trực tuyến cho phòng khám đa khoa', 'hệ thống quản lý câu lạc bộ sinh viên',
            'website giới thiệu và bán sản phẩm thủ công mỹ nghệ', 'hệ thống quản lý tài sản và thiết bị phòng thí nghiệm', 'nền tảng đặt lịch học thêm và quản lý lớp học', 'hệ thống quản lý giao hàng nội thành'],
        'mobile' => [
            'ứng dụng quản lý chi tiêu cá nhân', 'ứng dụng đặt đồ ăn cho căng tin trường học', 'ứng dụng điểm danh sinh viên bằng mã QR', 'ứng dụng theo dõi sức khỏe và lịch uống thuốc',
            'ứng dụng học từ vựng tiếng Anh có nhắc lịch', 'ứng dụng đặt lịch cắt tóc và spa', 'ứng dụng quản lý công việc nhóm trên điện thoại', 'ứng dụng tra cứu lịch xe buýt công cộng',
            'ứng dụng kết nối tình nguyện viên với chiến dịch xã hội', 'ứng dụng thuê và cho thuê phòng trọ', 'ứng dụng nhật ký chăm sóc cây trồng', 'ứng dụng đặt sân thể thao',
            'ứng dụng mua bán sách cũ trong trường đại học', 'ứng dụng hỗ trợ du lịch tự túc theo lộ trình', 'ứng dụng báo cáo sự cố hạ tầng đô thị', 'ứng dụng quản lý bãi giữ xe thông minh'],
        'ai' => [
            'Ứng dụng học máy trong dự đoán kết quả học tập', 'hệ thống nhận diện biển số xe', 'mô hình nhận diện bệnh trên lá cây từ ảnh chụp', 'hệ thống gợi ý việc làm cho sinh viên',
            'mô hình phát hiện giao dịch gian lận', 'hệ thống nhận diện khuôn mặt phục vụ điểm danh', 'mô hình dự đoán nhu cầu mượn sách thư viện', 'hệ thống phân loại rác thải bằng thị giác máy tính',
            'mô hình dự báo giá nông sản theo mùa vụ', 'hệ thống đếm người và phân tích mật độ khu vực đông đúc', 'mô hình nhận dạng chữ viết tay tiếng Việt', 'hệ thống gợi ý môn học theo năng lực sinh viên',
            'mô hình phát hiện sản phẩm lỗi trên dây chuyền sản xuất', 'hệ thống nhận diện cảm xúc qua ảnh khuôn mặt', 'mô hình dự đoán nguy cơ bỏ học', 'hệ thống phát hiện đối tượng cho camera giao thông'],
        'data' => [
            'kho dữ liệu và bảng điều khiển phân tích doanh thu bán lẻ', 'hệ thống phân tích hành vi mua sắm của khách hàng', 'bảng điều khiển theo dõi kết quả học tập toàn khoa', 'quy trình ETL cho dữ liệu tuyển sinh nhiều năm',
            'hệ thống phân tích dữ liệu mạng xã hội về thương hiệu', 'mô hình dự báo doanh số theo chuỗi thời gian', 'hệ thống phân tích dữ liệu chấm công và năng suất nhân sự', 'bảng điều khiển giám sát chất lượng không khí đô thị',
            'hệ thống phân tích dữ liệu dịch vụ khách hàng', 'quy trình tích hợp dữ liệu từ nhiều hệ thống quản lý bán hàng', 'mô hình phân cụm khách hàng theo giá trị', 'hệ thống phân tích dữ liệu y tế cộng đồng',
            'bảng điều khiển phân tích dữ liệu logistics', 'hệ thống phát hiện bất thường trong dữ liệu tài chính', 'phân tích dữ liệu tuyển dụng và xu hướng kỹ năng', 'hệ thống báo cáo thông minh cho doanh nghiệp vừa và nhỏ'],
        'nlp' => [
            'Phát hiện thư rác bằng xử lý ngôn ngữ tự nhiên', 'chatbot hỗ trợ tư vấn tuyển sinh', 'hệ thống tóm tắt văn bản pháp luật tiếng Việt', 'mô hình phân tích cảm xúc đánh giá sản phẩm',
            'hệ thống hỏi đáp về quy chế đào tạo', 'mô hình phân loại phản ánh của người dân', 'hệ thống trích xuất thông tin từ hồ sơ xin việc', 'mô hình nhận diện tin tức giả tiếng Việt',
            'hệ thống gợi ý từ khóa và gắn thẻ bài viết tự động', 'mô hình dịch máy chuyên ngành công nghệ thông tin', 'hệ thống phân loại email công việc theo mức ưu tiên', 'mô hình nhận dạng thực thể trong văn bản y khoa',
            'hệ thống chấm điểm bài luận ngắn tự động', 'chatbot chăm sóc khách hàng cho cửa hàng trực tuyến', 'mô hình phát hiện ngôn từ gây thù ghét trên mạng xã hội', 'hệ thống tìm kiếm ngữ nghĩa tài liệu học tập'],
        'security' => [
            'hệ thống phát hiện bất thường trong mạng máy tính', 'hệ thống giám sát và cảnh báo đăng nhập trái phép', 'quy trình kiểm thử xâm nhập ứng dụng web nội bộ', 'hệ thống quản lý mật khẩu và xác thực hai lớp cho doanh nghiệp nhỏ',
            'hệ thống phát hiện mã độc bằng phân tích hành vi', 'giải pháp mã hóa và chia sẻ tệp an toàn', 'hệ thống thu thập và phân tích nhật ký an ninh tập trung', 'công cụ quét lỗ hổng cho ứng dụng web',
            'hệ thống phòng chống tấn công từ chối dịch vụ ở mức ứng dụng', 'giải pháp xác thực điện tử bằng chữ ký số cho hồ sơ nội bộ', 'hệ thống phát hiện email lừa đảo', 'mô hình đánh giá rủi ro an toàn thông tin cho cơ quan nhỏ',
            'hệ thống honeypot thu thập hành vi tấn công', 'giải pháp bảo vệ dữ liệu cá nhân trong cơ sở dữ liệu khách hàng', 'hệ thống kiểm soát truy cập theo vai trò cho nền tảng nội bộ', 'công cụ phân tích gói tin phục vụ điều tra sự cố'],
        'network' => [
            'hệ thống mạng cho tòa nhà văn phòng ba tầng', 'giải pháp mạng riêng ảo kết nối chi nhánh', 'hệ thống giám sát băng thông và thiết bị mạng', 'mô hình mạng không dây phủ sóng ký túc xá',
            'hệ thống cân bằng tải cho dịch vụ web', 'giải pháp quản lý địa chỉ IP và cấp phát tự động', 'hệ thống mạng cho phòng thực hành máy tính', 'giải pháp dự phòng đường truyền Internet cho doanh nghiệp',
            'hệ thống chia vùng mạng và kiểm soát truy cập nội bộ', 'hệ thống quản lý cấu hình thiết bị mạng tập trung', 'mô hình mạng cho trường học nhiều cơ sở', 'giải pháp đo chất lượng dịch vụ mạng theo thời gian thực',
            'hệ thống máy chủ DNS và thư điện tử nội bộ', 'giải pháp triển khai IPv6 cho mạng khuôn viên', 'hệ thống camera giám sát qua mạng IP', 'giải pháp quản lý truy cập Wi-Fi bằng cổng xác thực'],
        'iot' => [
            'hệ thống giám sát thiết bị IoT', 'hệ thống giám sát chất lượng nước nuôi trồng thủy sản', 'hệ thống tưới tiêu tự động theo độ ẩm đất', 'hệ thống cảnh báo cháy sớm cho nhà kho',
            'hệ thống nhà thông minh điều khiển qua điện thoại', 'hệ thống theo dõi nhiệt độ chuỗi lạnh trong vận chuyển', 'hệ thống quản lý chỗ đỗ xe bằng cảm biến', 'hệ thống đo và cảnh báo chất lượng không khí trong lớp học',
            'hệ thống giám sát tiêu thụ điện của tòa nhà', 'hệ thống theo dõi sức khỏe người cao tuổi bằng thiết bị đeo', 'hệ thống điều khiển chiếu sáng thông minh', 'hệ thống giám sát môi trường nhà kính',
            'hệ thống cảnh báo ngập úng khu dân cư', 'hệ thống kiểm soát ra vào bằng thẻ RFID', 'hệ thống theo dõi vị trí phương tiện vận tải', 'hệ thống giám sát tình trạng máy móc trong xưởng'],
        'cloud' => [
            'quy trình triển khai liên tục cho ứng dụng web trên nền tảng container', 'hệ thống giám sát và cảnh báo ứng dụng trên đám mây', 'nền tảng triển khai vi dịch vụ bằng Kubernetes', 'giải pháp sao lưu và phục hồi dữ liệu trên đám mây',
            'hạ tầng đám mây riêng cho phòng thí nghiệm', 'giải pháp tự động mở rộng tài nguyên theo tải', 'hệ thống lưu trữ tệp phân tán cho doanh nghiệp nhỏ', 'quy trình dựng hạ tầng bằng mã cho môi trường phát triển',
            'giải pháp di chuyển ứng dụng từ máy chủ vật lý lên đám mây', 'hệ thống quản lý nhật ký tập trung cho vi dịch vụ', 'nền tảng chạy bài thực hành lập trình trên container', 'giải pháp tối ưu chi phí tài nguyên đám mây',
            'hệ thống cổng API và kiểm soát lưu lượng', 'giải pháp triển khai ứng dụng nhiều môi trường bằng GitLab CI', 'hệ thống kiểm thử hiệu năng chạy trên đám mây', 'nền tảng dữ liệu phục vụ báo cáo trên đám mây'],
        'database' => [
            'cơ sở dữ liệu quản lý khách sạn và dịch vụ đi kèm', 'hệ thống quản lý kho hàng và tồn kho', 'cơ sở dữ liệu quản lý hồ sơ sinh viên và kết quả học tập', 'giải pháp tối ưu truy vấn cho hệ thống bán hàng nhiều chi nhánh',
            'cơ sở dữ liệu phân tán cho chuỗi cửa hàng', 'hệ thống sao lưu và phục hồi dữ liệu tự động', 'cơ sở dữ liệu quản lý bệnh viện tuyến huyện', 'hệ thống đồng bộ dữ liệu giữa các cơ sở dữ liệu khác nhau',
            'giải pháp lưu đệm dữ liệu bằng Redis cho website lưu lượng cao', 'cơ sở dữ liệu quản lý nhân sự và tiền lương', 'hệ thống kiểm toán thay đổi dữ liệu', 'cơ sở dữ liệu NoSQL cho ứng dụng mạng xã hội thu nhỏ',
            'hệ thống quản lý tài liệu và phiên bản tài liệu', 'giải pháp phân vùng dữ liệu cho bảng có hàng chục triệu bản ghi', 'cơ sở dữ liệu quản lý chuỗi cung ứng nông sản', 'công cụ kiểm tra chất lượng dữ liệu và phát hiện trùng lặp'],
        'algo' => [
            'Tối ưu hóa bài toán phân công bằng thuật toán Min-Cost Max-Flow', 'thuật toán xếp lịch thi giảm thiểu trùng lịch', 'hệ thống xếp thời khóa biểu bằng thuật toán di truyền', 'thuật toán tìm đường đi ngắn nhất cho giao hàng nhiều điểm',
            'thuật toán xếp phòng học theo sức chứa và thiết bị', 'thuật toán gợi ý lộ trình học tập tối ưu', 'bài toán chia ca làm việc cân bằng cho nhân viên', 'thuật toán phân bổ đề tài cho sinh viên theo nguyện vọng',
            'thuật toán tối ưu hóa vị trí đặt trạm sạc xe điện', 'thuật toán nén dữ liệu văn bản tiếng Việt', 'bài toán ghép cặp ổn định trong tuyển dụng thực tập', 'thuật toán tìm kiếm tương tự cho tập dữ liệu lớn',
            'thuật toán tối ưu bố trí kho hàng', 'thuật toán định tuyến phương tiện có ràng buộc thời gian', 'thuật toán phát hiện cộng đồng trong mạng xã hội', 'công cụ trực quan hóa thuật toán đồ thị phục vụ giảng dạy'],
        'testing' => [
            'quy trình kiểm thử tự động cho website thương mại điện tử', 'bộ kiểm thử hiệu năng cho hệ thống đặt vé trực tuyến', 'quy trình kiểm thử ứng dụng ngân hàng di động', 'bộ kiểm thử API cho hệ thống quản lý bán hàng',
            'khung kiểm thử tự động giao diện bằng Cypress', 'quy trình quản lý lỗi và theo dõi chất lượng sản phẩm', 'bộ kiểm thử tải cho cổng thanh toán', 'quy trình kiểm thử hồi quy cho ứng dụng quản lý nhân sự',
            'công cụ sinh dữ liệu kiểm thử tự động', 'quy trình kiểm thử bảo mật cơ bản cho ứng dụng web', 'bộ kiểm thử khả dụng cho ứng dụng học trực tuyến', 'khung kiểm thử đơn vị cho hệ thống quản lý kho',
            'quy trình kiểm thử tích hợp liên tục cho dự án phần mềm nhóm', 'bộ kiểm thử tương thích trình duyệt và thiết bị', 'công cụ đo độ bao phủ mã nguồn và báo cáo trực quan', 'quy trình kiểm thử chấp nhận người dùng cho hệ thống kế toán'],
    ],
];
