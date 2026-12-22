<?php
/**
 * Script kiểm thử chức năng PHP (DB Connection, Validation & Workflow Status Logic)
 * Chạy bằng lệnh: php tests/run_tests.php
 */

require_once __DIR__ . '/../src/Config/Database.php';
require_once __DIR__ . '/../src/Models/ProductModel.php';
require_once __DIR__ . '/../src/Models/HistoryModel.php';
require_once __DIR__ . '/../src/Models/BatchModel.php';
require_once __DIR__ . '/../src/Models/ModelRegistryModel.php';
require_once __DIR__ . '/../src/Models/NcrModel.php';
require_once __DIR__ . '/../src/Models/UserModel.php';
require_once __DIR__ . '/../src/Services/PythonAiClient.php';
require_once __DIR__ . '/../src/Services/SecurityHelper.php';
require_once __DIR__ . '/../src/Controllers/AuthController.php';
require_once __DIR__ . '/../src/Controllers/InspectionController.php';
require_once __DIR__ . '/../src/Controllers/BatchController.php';
require_once __DIR__ . '/../src/Controllers/ModelController.php';
require_once __DIR__ . '/../src/Controllers/UserController.php';
require_once __DIR__ . '/../src/Controllers/NcrController.php';

use App\Config\Database;
use App\Models\ProductModel;
use App\Models\HistoryModel;
use App\Services\PythonAiClient;
use App\Services\SecurityHelper;

echo "=== BẮT ĐẦU KIỂM THỬ HỆ THỐNG PHP (ĐỀ 23) ===\n\n";

$classes = [
    App\Config\Database::class,
    App\Models\ProductModel::class,
    App\Models\HistoryModel::class,
    App\Models\BatchModel::class,
    App\Models\ModelRegistryModel::class,
    App\Models\NcrModel::class,
    App\Models\UserModel::class,
    App\Services\PythonAiClient::class,
    App\Services\SecurityHelper::class,
    App\Controllers\AuthController::class,
    App\Controllers\InspectionController::class,
    App\Controllers\BatchController::class,
    App\Controllers\ModelController::class,
    App\Controllers\UserController::class,
    App\Controllers\NcrController::class,
];

$passed = 0;
$failed = 0;

foreach ($classes as $cls) {
    if (class_exists($cls)) {
        echo "[PASS] Class {$cls} loaded successfully.\n";
        $passed++;
    } else {
        echo "[FAIL] Class {$cls} not found.\n";
        $failed++;
    }
}

// Kiểm tra hàm tránh trùng bản ghi PENDING, retry và analytics dashboard có tồn tại
if (method_exists(ProductModel::class, 'findPendingByProductCode')
    && method_exists(ProductModel::class, 'getBatchQualitySummary')
    && method_exists(ProductModel::class, 'getDefectTypeStatistics')
    && method_exists(ProductModel::class, 'getDailyTrend')
    && method_exists(ProductModel::class, 'getOperatorPerformance')
    && method_exists(App\Controllers\InspectionController::class, 'retry')
    && method_exists(App\Controllers\InspectionController::class, 'batchCreate')
    && method_exists(App\Controllers\InspectionController::class, 'printReport')
    && method_exists(App\Controllers\InspectionController::class, 'aiHealth')
    && method_exists(App\Controllers\InspectionController::class, 'camera')
    && method_exists(App\Controllers\InspectionController::class, 'apiCameraScan')
    && method_exists(App\Controllers\ModelController::class, 'exportActiveLearningJson')
    && method_exists(App\Models\ModelRegistryModel::class, 'getActiveDefaultThreshold')
    && method_exists(App\Controllers\InspectionController::class, 'dashboard')) {
    echo "[PASS] Pending deduplication, Retry AI & Dashboard analytics methods exist.\n";
    $passed++;
} else {
    echo "[FAIL] Missing expected model or controller methods.\n";
    $failed++;
}

if (method_exists(App\Models\NcrModel::class, 'create')
    && method_exists(App\Models\NcrModel::class, 'closeWithApproval')
    && method_exists(App\Models\NcrModel::class, 'addAction')
    && method_exists(App\Controllers\NcrController::class, 'index')
    && file_exists(__DIR__ . '/../../database/migrations/003_qms_ncr_capa.sql')) {
    echo "[PASS] NCR/CAPA model, controller & migration are available.\n";
    $passed++;
} else {
    echo "[FAIL] NCR/CAPA vertical slice is incomplete.\n";
    $failed++;
}

// Kiểm tra chống CSV Formula Injection
if (SecurityHelper::sanitizeCsvCell('=CMD|"/C calc"!A0') === "'=CMD|\"/C calc\"!A0"
    && SecurityHelper::sanitizeCsvCell('STEEL-001') === 'STEEL-001') {
    echo "[PASS] SecurityHelper::sanitizeCsvCell neutralizes formula payloads.\n";
    $passed++;
} else {
    echo "[FAIL] SecurityHelper::sanitizeCsvCell failed.\n";
    $failed++;
}

// Kiểm tra PythonAiClient xử lý thiếu file và lỗi offline
$aiClient = new PythonAiClient('http://127.0.0.1:59999', 2, 0);
$resMissing = $aiClient->inspectImage(__DIR__ . '/non_existent_image.jpg', 'TEST-023');
if ($resMissing['success'] === false && str_contains($resMissing['error'], 'không tồn tại')) {
    echo "[PASS] PythonAiClient handles missing image file validation.\n";
    $passed++;
} else {
    echo "[FAIL] PythonAiClient failed missing image test.\n";
    $failed++;
}

$sampleImg = __DIR__ . '/../../data/sample/sample_defect_01.jpg';
if (file_exists($sampleImg)) {
    $resOffline = $aiClient->inspectImage($sampleImg, 'TEST-OFFLINE-023');
    if ($resOffline['success'] === false) {
        echo "[PASS] PythonAiClient gracefully reports connection error when Python AI is offline.\n";
        $passed++;
    } else {
        echo "[FAIL] Expected offline error from closed port.\n";
        $failed++;
    }
}

// Kiểm tra kết nối MySQL qua PDO và luồng trạng thái nếu DB đang bật
try {
    $pdo = Database::getConnection();
    echo "[PASS] MySQL PDO connection established successfully.\n";
    $passed++;

    $productModel = new ProductModel();
    $historyModel = new HistoryModel();
    $testCode = 'TEST-UNIT-' . time();

    $newId = $productModel->create([
        'product_code'   => $testCode,
        'batch_no'       => 'UNIT-TEST',
        'original_image' => 'storage/uploads/sample_defect_01.jpg',
        'operator_id'    => 1,
        'operator_note'  => 'Automated test record'
    ]);

    $pending = $productModel->findPendingByProductCode($testCode);
    if ($pending && (int)$pending['id'] === $newId && $pending['final_status'] === 'PENDING') {
        echo "[PASS] Created PENDING record and retrieved by product_code.\n";
        $passed++;
    } else {
        echo "[FAIL] Could not retrieve newly created PENDING record.\n";
        $failed++;
    }

    // Dọn dẹp bản ghi test
    $stmt = $pdo->prepare("DELETE FROM inspections WHERE id = :id");
    $stmt->execute([':id' => $newId]);
} catch (\Throwable $e) {
    echo "[WARN] MySQL DB test skipped (hãy bật MySQL và chạy setup_db.bat để test DB): " . $e->getMessage() . "\n";
}

echo "\n=== KẾT QUẢ: {$passed} PASS / {$failed} FAIL ===\n";
exit($failed > 0 ? 1 : 0);
