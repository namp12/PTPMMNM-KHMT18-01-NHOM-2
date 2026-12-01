<?php

/**
 * Surface Defect Detection Web Application
 * Điểm vào chính (Entry Point & Router)
 */

declare(strict_types=1);

// PSR-4 Autoloader tương thích khi chưa chạy 'composer install'
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/../src/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

// Nạp vendor autoloader nếu đã cài composer
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require __DIR__ . '/../vendor/autoload.php';
}

use App\Controllers\AuthController;
use App\Controllers\InspectionController;
use App\Controllers\ReportController;

$page = $_GET['page'] ?? 'inspection';

try {
    switch ($page) {
        case 'login':
            $controller = new AuthController();
            $controller->login();
            break;

        case 'logout':
            $controller = new AuthController();
            $controller->logout();
            break;

        case 'dashboard':
            $controller = new InspectionController();
            $controller->dashboard();
            break;

        case 'inspection':
            $controller = new InspectionController();
            $controller->index();
            break;

        case 'inspection_create':
            $controller = new InspectionController();
            $controller->create();
            break;

        case 'inspection_detail':
            $controller = new InspectionController();
            $controller->detail();
            break;

        case 'inspection_retry':
            $controller = new InspectionController();
            $controller->retry();
            break;

        case 'export_csv':
            $controller = new ReportController();
            $controller->exportCsv();
            break;

        default:
            header('Location: index.php?page=inspection');
            exit;
    }
} catch (\Throwable $e) {
    http_response_code(500);
    ?>
    <!DOCTYPE html>
    <html lang="vi">
    <head>
        <meta charset="UTF-8">
        <title>Lỗi hệ thống - Surface Defect Detection</title>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    </head>
    <body class="bg-light p-5">
        <div class="container max-w-750">
            <div class="card border-danger shadow-sm">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">Hệ thống ghi nhận sự cố</h5>
                </div>
                <div class="card-body">
                    <p class="text-danger fw-bold"><?= htmlspecialchars($e->getMessage()) ?></p>
                    <p class="text-muted small">Vui lòng kiểm tra kết nối cơ sở dữ liệu MySQL hoặc tệp cấu hình .env.</p>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm">Quay về trang chủ</a>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
}
