<?php

namespace App\Config;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $instance = null;

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        self::loadEnv();

        $host = trim((string)(getenv('DB_HOST') ?: '127.0.0.1'));
        $port = trim((string)(getenv('DB_PORT') ?: '3306'));
        $dbname = trim((string)(getenv('DB_NAME') ?: 'surface_defect_db'));
        $username = trim((string)(getenv('DB_USER') ?: 'root'));
        $password = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ];

        // Tự động thử chuyển đổi giữa 127.0.0.1 (TCP) và localhost (Unix Socket) nếu cấu hình đầu gặp lỗi kết nối
        $candidateHosts = [$host];
        if ($host === '127.0.0.1') {
            $candidateHosts[] = 'localhost';
        } elseif ($host === 'localhost') {
            $candidateHosts[] = '127.0.0.1';
        }

        $lastException = null;
        foreach ($candidateHosts as $tryHost) {
            $dsn = "mysql:host={$tryHost};port={$port};dbname={$dbname};charset=utf8mb4";
            try {
                $pdo = new PDO($dsn, $username, $password, $options);
                $pdo->exec("SET NAMES utf8mb4, SESSION sql_mode = REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', '')");
                self::$instance = $pdo;
                return self::$instance;
            } catch (PDOException $e) {
                $lastException = $e;
            }
        }

        $errMsg = $lastException ? $lastException->getMessage() : 'Không rõ nguyên nhân';
        $errCode = $lastException ? (int)$lastException->getCode() : 0;
        throw new PDOException("Lỗi kết nối cơ sở dữ liệu MySQL ({$username}@{$host}:{$port}/{$dbname}): " . $errMsg, $errCode, $lastException);
    }

    public static function resetConnection(): void
    {
        self::$instance = null;
    }

    private static function loadEnv(): void
    {
        $envPaths = [
            __DIR__ . '/../../.env',
            __DIR__ . '/../../../.env'
        ];

        foreach ($envPaths as $envPath) {
            if (!is_file($envPath)) {
                continue;
            }
            $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!is_array($lines)) {
                continue;
            }
            foreach ($lines as $idx => $line) {
                if ($idx === 0) {
                    // Loại bỏ UTF-8 BOM nếu tệp .env được lưu từ Windows Notepad
                    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
                }
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$name, $value] = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value, " \t\n\r\0\x0B\"'");
                if ($name !== '' && getenv($name) === false) {
                    putenv("{$name}={$value}");
                    $_ENV[$name] = $value;
                }
            }
            break;
        }
    }
}
