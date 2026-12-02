<?php
declare(strict_types=1);

$scanDirs = [
    __DIR__ . '/../app/Controllers',
    __DIR__ . '/../app/Core',
    __DIR__ . '/../app/Views',
    __DIR__ . '/../public',
];

$issues = [];

foreach ($scanDirs as $baseDir) {
    if (!is_dir($baseDir)) continue;
    $dir = new RecursiveDirectoryIterator($baseDir);
    $iter = new RecursiveIteratorIterator($dir);

    foreach ($iter as $file) {
        if (!$file->isFile() || !in_array($file->getExtension(), ['php', 'js', 'html'], true)) {
            continue;
        }
        $path = str_replace('\\', '/', $file->getRealPath());
        $content = file_get_contents($path);

        // 1. Check header("Location: /..." without AuthController::url
        if (preg_match_all('/header\s*\(\s*["\']Location:\s*\/[a-zA-Z0-9_\-\?&=]+["\']\s*\)/i', $content, $m)) {
            foreach ($m[0] as $match) {
                $issues[] = "[HEADER LOCATION WITHOUT BASE] {$path} -> {$match}";
            }
        }

        // 2. Check hardcoded localhost (except in comments/docs)
        $lines = explode("\n", $content);
        foreach ($lines as $lineNum => $line) {
            $trimmed = trim($line);
            if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*') || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (preg_match('/https?:\/\/(?:localhost|127\.0\.0\.1)[^\s"\'<>]*/i', $line, $m)) {
                $issues[] = "[HARDCODED LOCALHOST] {$path}:" . ($lineNum + 1) . " -> " . $m[0];
            }
        }

        // 3. In Controllers: Check ->redirect(
        if (str_contains($path, 'Controllers')) {
            if (preg_match_all('/->redirect\s*\(\s*["\']\/[a-zA-Z0-9_\-\?&=]+["\']\s*\)/i', $content, $m)) {
                foreach ($m[0] as $match) {
                    $issues[] = "[CONTROLLER REDIRECT WITHOUT BASE_URL] {$path} -> {$match}";
                }
            }
        }
    }
}

echo "=== KẾT QUẢ QUÉT TOÀN DIỆN CONTROLLERS, CORE, VIEWS, PUBLIC ===\n";
if (empty($issues)) {
    echo "Không phát hiện lỗi đường dẫn hoặc hardcode!\n";
} else {
    foreach ($issues as $issue) {
        echo $issue . "\n";
    }
}
echo "Tổng số vấn đề phát hiện: " . count($issues) . "\n";

