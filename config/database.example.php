<?php
/**
 * CẤU HÌNH KẾT NỐI DATABASE MẪU
 * 
 * Hướng dẫn:
 * 1. Sao chép file này và đổi tên thành 'database.php' trong cùng thư mục config/
 * 2. Cập nhật thông tin kết nối phù hợp với môi trường cục bộ của bạn
 * 3. File 'database.php' đã được thêm vào .gitignore để đảm bảo bảo mật thông tin
 * 4. XAMPP dùng MariaDB cổng 3306. Dịch vụ MySQL khác (ví dụ MySQL80 cổng 3307) là máy chủ riêng, không dùng chung dữ liệu.
 * 5. Chỉ CSDL chính ở trên được dùng khi chạy ứng dụng. Kiểm thử đặt INTERNSHIP_TEST_DB (tên khác CSDL chính)
 */

return [
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'dbname'   => 'internship_management',
    'username' => 'root',
    'password' => '',
    'charset'  => 'utf8mb4',
    'options'  => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
    ]
];
