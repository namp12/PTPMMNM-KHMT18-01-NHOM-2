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
use App\Controllers\BatchController;
use App\Controllers\DirectorController;
use App\Controllers\InspectionController;
use App\Controllers\MediaController;
use App\Controllers\ModelController;
use App\Controllers\NcrController;
use App\Controllers\OutboxController;
use App\Controllers\ReportController;
use App\Controllers\ShiftController;
use App\Controllers\StandardController;
use App\Controllers\SupplierController;
use App\Controllers\UserController;
use App\Services\SecurityHelper;

SecurityHelper::sendSecurityHeaders();
SecurityHelper::startSecureSession();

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

        case 'change_password':
            $controller = new AuthController();
            $controller->changePassword();
            break;

        case 'profile':
            $controller = new AuthController();
            $controller->profile();
            break;

        case 'dashboard':
            $controller = new InspectionController();
            $controller->dashboard();
            break;

        case 'ai_health':
            $controller = new InspectionController();
            $controller->aiHealth();
            break;

        case 'inspection_print':
            $controller = new InspectionController();
            $controller->printReport();
            break;

        case 'verify_certificate':
            $controller = new InspectionController();
            $controller->verifyCertificate();
            break;

        case 'api_compare_models':
            $controller = new ModelController();
            $controller->apiCompareModels();
            break;

        case 'inspection':
            $controller = new InspectionController();
            $controller->index();
            break;

        case 'inspection_create':
            $controller = new InspectionController();
            $controller->create();
            break;

        case 'inspection_batch':
            $controller = new InspectionController();
            $controller->batchCreate();
            break;

        case 'api_batch_scan_item':
            $controller = new InspectionController();
            $controller->apiBatchScanItem();
            break;

        case 'inspection_camera':
            $controller = new InspectionController();
            $controller->camera();
            break;

        case 'api_camera_scan':
            $controller = new InspectionController();
            $controller->apiCameraScan();
            break;

        case 'api_camera_live':
            $controller = new InspectionController();
            $controller->apiCameraLive();
            break;

        case 'api_retrain_start':
            $controller = new ModelController();
            $controller->triggerAutoRetrain();
            break;

        case 'api_retrain_status':
            $controller = new ModelController();
            $controller->retrainStatus();
            break;

        case 'media':
            $controller = new MediaController();
            $controller->serve();
            break;

        case 'batches':
            $controller = new BatchController();
            $controller->index();
            break;

        case 'batch_detail':
            $controller = new BatchController();
            $controller->detail();
            break;

        case 'standards':
            $controller = new StandardController();
            $controller->index();
            break;

        case 'ncr':
            $controller = new NcrController();
            $controller->index();
            break;

        case 'ncr_8d_print':
            $controller = new NcrController();
            $controller->print8d();
            break;

        case 'shifts':
            $controller = new ShiftController();
            $controller->index();
            break;

        case 'shift_handover_print':
            $controller = new ShiftController();
            $controller->printHandover();
            break;

        case 'suppliers':
            $controller = new SupplierController();
            $controller->index();
            break;

        case 'outbox':
            $controller = new OutboxController();
            $controller->index();
            break;

        case 'executive':
            $controller = new DirectorController();
            $controller->executive();
            break;

        case 'export_shift_kpi_csv':
            $controller = new DirectorController();
            $controller->exportKpiCsv();
            break;

        case 'complaints':
            $controller = new DirectorController();
            $controller->complaints();
            break;

        case 'company_settings':
            $controller = new DirectorController();
            $controller->companySettings();
            break;

        case 'public_lot_qr':
        case 'batch_qr_label':
            $controller = new DirectorController();
            $controller->publicLotQr();
            break;

        case 'batch_print':
            $controller = new BatchController();
            $controller->printBatchReport();
            break;

        case 'models':
            $controller = new ModelController();
            $controller->index();
            break;

        case 'export_active_learning':
            $controller = new ModelController();
            $controller->exportActiveLearningJson();
            break;

        case 'export_active_learning_yolo':
            $controller = new ModelController();
            $controller->exportActiveLearningYolo();
            break;

        case 'dataset_sample':
            $controller = new ModelController();
            $controller->serveDatasetSample();
            break;

        case 'dataset_inspect':
            $controller = new ModelController();
            $controller->inspectDatasetSample();
            break;

        case 'storage':
            $controller = new ModelController();
            $controller->storageManager();
            break;

        case 'users':
            $controller = new UserController();
            $controller->index();
            break;

        case 'security_logs':
            $controller = new UserController();
            $controller->securityLogs();
            break;

        case 'inspection_detail':
            $controller = new InspectionController();
            $controller->detail();
            break;

        case 'inspection_retry':
            $controller = new InspectionController();
            $controller->retry();
            break;

        case 'inspection_bulk_retry':
            $controller = new InspectionController();
            $controller->bulkRetry();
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
    error_log('[Router Error] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    $isDebug = strtolower((string)(getenv('APP_DEBUG') ?: 'false')) === 'true';
    $sqlState = ($e instanceof \PDOException) ? (string)$e->getCode() : '';
    $rawMsg = $e->getMessage();

    $isDbConnError = ($e instanceof \PDOException) && (
        str_contains($rawMsg, 'SQLSTATE[HY000] [2002]') ||
        str_contains($rawMsg, 'SQLSTATE[HY000] [1045]') ||
        str_contains($rawMsg, 'SQLSTATE[HY000] [1049]') ||
        str_contains($rawMsg, 'Lỗi kết nối cơ sở dữ liệu MySQL')
    );
    $isSchemaError = ($e instanceof \PDOException) && (
        $sqlState === '42S02' || $sqlState === '42S22' ||
        str_contains($rawMsg, 'Base table or view not found') ||
        str_contains($rawMsg, 'Unknown column')
    );

    http_response_code(500);
    ?>
    <!DOCTYPE html>
    <html lang="vi">
    <head>
        <meta charset="UTF-8">
        <title>Lỗi hệ thống - Surface Defect Detection</title>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    </head>
    <body class="bg-light p-5">
        <div class="container" style="max-width: 720px;">
            <div class="card border-danger shadow-sm">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">Hệ thống ghi nhận sự cố</h5>
                </div>
                <div class="card-body">
                    <?php if ($isDebug): ?>
                        <p class="text-danger fw-bold"><?= htmlspecialchars($rawMsg, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php elseif ($isDbConnError): ?>
                        <p class="text-danger fw-bold">Không thể kết nối tới cơ sở dữ liệu MySQL.</p>
                        <p class="text-muted small mb-2">Vui lòng kiểm tra dịch vụ MySQL đã bật (<code>sudo service mysql start</code>), thông tin tài khoản trong tệp <code>.env</code> hoặc khởi động lại qua <code>scripts/start_qc_station.sh</code>.</p>
                    <?php elseif ($isSchemaError): ?>
                        <p class="text-danger fw-bold">Cơ sở dữ liệu chưa được cập nhật đủ bảng/cột mới nhất.</p>
                        <p class="text-muted small mb-2">Vui lòng chạy lại <code>scripts/start_qc_station.sh</code> (hoặc nạp các tệp <code>database/migrations/001</code>–<code>006</code>) để đồng bộ cấu trúc CSDL.</p>
                    <?php else: ?>
                        <p class="text-danger fw-bold">Đã xảy ra lỗi xử lý nội bộ trong ứng dụng.</p>
                        <p class="text-muted small mb-2">Chi tiết kỹ thuật đã được ghi vào nhật ký máy chủ PHP (<code>error_log</code>). Hãy tải lại trang hoặc quay về trang chủ.</p>
                    <?php endif; ?>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm">Quay về trang chủ</a>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
}
