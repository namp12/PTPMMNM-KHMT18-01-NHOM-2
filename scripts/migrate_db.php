<?php
/**
 * Trình chạy SQL Migration có kiểm soát phiên bản (không dùng DDL runtime trong Model).
 * Cách chạy: php scripts/migrate_db.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../app-php/src/Config/Database.php';

use App\Config\Database;

$pdo = Database::getConnection();
$migrationsDir = realpath(__DIR__ . '/../database/migrations');
if ($migrationsDir === false) {
    fwrite(STDERR, "Không tìm thấy thư mục database/migrations\n");
    exit(1);
}

$pdo->exec("
    CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `version` VARCHAR(120) PRIMARY KEY,
        `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

/**
 * Tách tệp SQL thành từng câu lệnh thực thi được qua PDO (hỗ trợ DELIMITER $$ ... DELIMITER ;)
 * @return string[]
 */
function splitSqlStatements(string $sql): array
{
    $sql = str_replace(["\r\n", "\r"], "\n", $sql);
    $lines = explode("\n", $sql);
    $delimiter = ';';
    $buffer = '';
    $statements = [];

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        if (preg_match('/^DELIMITER\s+(\S+)$/i', $trimmed, $m)) {
            $delimiter = $m[1];
            continue;
        }
        $buffer .= $line . "\n";
        $bufTrim = rtrim($buffer);
        if (str_ends_with($bufTrim, $delimiter)) {
            $stmt = trim(substr($bufTrim, 0, -strlen($delimiter)));
            if ($stmt !== '' && stripos($stmt, 'USE ') !== 0 && stripos($stmt, 'CREATE DATABASE ') !== 0) {
                $statements[] = $stmt;
            }
            $buffer = '';
        }
    }

    $rem = trim($buffer);
    if ($rem !== '' && stripos($rem, 'USE ') !== 0 && stripos($rem, 'CREATE DATABASE ') !== 0) {
        $statements[] = $rem;
    }

    return $statements;
}

$files = glob($migrationsDir . '/*.sql') ?: [];
sort($files);

foreach ($files as $file) {
    $name = basename($file);
    $stmts = splitSqlStatements((string)file_get_contents($file));
    foreach ($stmts as $stmt) {
        try {
            $pdo->exec($stmt);
        } catch (PDOException $e) {
            // Khi View/Procedure ở 001_schema.sql đã được root tạo từ trước, user ứng dụng (qc_app) không cần ghi đè lại
            if (in_array((int)($e->errorInfo[1] ?? 0), [1227, 1304], true)) {
                continue;
            }
            throw $e;
        }
    }
    $rec = $pdo->prepare("INSERT INTO schema_migrations (version) VALUES (:v) ON DUPLICATE KEY UPDATE applied_at = CURRENT_TIMESTAMP");
    $rec->execute([':v' => $name]);
    echo "[MIGRATED] {$name} (" . count($stmts) . " statements)\n";
}

echo "All migrations applied cleanly.\n";
