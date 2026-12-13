<?php

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private static ?PDO $instance = null;
    private static bool $testMode = false;
    private static string $activeDatabase = '';

    /** true khi đang chạy trên cơ sở dữ liệu kiểm thử cách ly (INTERNSHIP_TEST_DB). */
    public static function isTestMode(): bool
    {
        self::getConnection();

        return self::$testMode;
    }

    /** Tên cơ sở dữ liệu đang kết nối. */
    public static function databaseName(): string
    {
        self::getConnection();

        return self::$activeDatabase;
    }

    /**
     * Khởi tạo kết nối PDO Singleton an toàn
     * 
     * @return PDO
     * @throws RuntimeException khi kết nối thất bại (không để lộ mật khẩu hay credentials)
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $configPath = dirname(__DIR__, 2) . '/config/database.php';
            $exampleConfigPath = dirname(__DIR__, 2) . '/config/database.example.php';

            if (file_exists($configPath)) {
                $config = require $configPath;
            } elseif (file_exists($exampleConfigPath)) {
                $config = require $exampleConfigPath;
            } else {
                throw new RuntimeException("Tệp cấu hình cơ sở dữ liệu không tồn tại. Vui lòng tạo config/database.php từ config/database.example.php.");
            }

            $host     = $config['host'] ?? '127.0.0.1';
            $port     = $config['port'] ?? 3306;
            // Môi trường chính (production): dùng đúng cơ sở dữ liệu trong config/database.php, tên tùy máy cài.
            // Môi trường kiểm thử: chỉ bật khi đặt INTERNSHIP_TEST_DB; tên phải khác CSDL chính và là định danh an toàn.
            // Không có biến môi trường nào khác (ví dụ DB_NAME) được phép đổi CSDL đang dùng.
            $mainDbName = (string)($config['dbname'] ?? '');
            $dbname     = $mainDbName;
            $testDb     = getenv('INTERNSHIP_TEST_DB');
            if ($testDb !== false && $testDb !== '') {
                if (!preg_match('/^[A-Za-z0-9_]{1,64}$/D', $testDb) || strcasecmp($testDb, $mainDbName) === 0) {
                    throw new RuntimeException('Tên cơ sở dữ liệu kiểm thử không hợp lệ hoặc trùng cơ sở dữ liệu chính.');
                }
                $dbname = $testDb;
                self::$testMode = true;
            }
            self::$activeDatabase = $dbname;
            $charset  = $config['charset'] ?? 'utf8mb4';
            $username = $config['username'] ?? 'root';
            $password = $config['password'] ?? '';
            
            $defaultOptions = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
            ];
            $options = array_replace($defaultOptions, $config['options'] ?? []);

            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

            try {
                self::$instance = new PDO($dsn, $username, $password, $options);
            } catch (PDOException $e) {
                // Ghi nhận lỗi vào hệ thống log để debug nội bộ
                error_log("Database Connection Error: " . $e->getMessage());

                // Tuyệt đối không hiển thị mật khẩu hoặc thông số DSN ra màn hình
                throw new RuntimeException("Kết nối cơ sở dữ liệu thất bại. Kiểm tra MariaDB (XAMPP, cổng 3306 theo mặc định) đang chạy và cấu hình trong config/database.php.");
            }
        }

        return self::$instance;
    }

    /**
     * Ngăn chặn clone và deserialize instance
     */
    private function __construct() {}
    private function __clone() {}
    public function __wakeup()
    {
        throw new RuntimeException("Cannot unserialize singleton");
    }
}
