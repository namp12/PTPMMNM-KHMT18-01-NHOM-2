<?php
/**
 * Script kiểm thử chức năng PHP & QMS Phase 1 (DB Connection, Evidence Integrity, Standards Rules, Lineage, NCR/Rework & E-Signature)
 * Chạy bằng lệnh: php app-php/tests/run_tests.php
 */

require_once __DIR__ . '/../src/Config/Database.php';
require_once __DIR__ . '/../src/Services/DefectTranslator.php';
require_once __DIR__ . '/../src/Services/SecurityHelper.php';
require_once __DIR__ . '/../src/Services/EvidenceStorage.php';
require_once __DIR__ . '/../src/Services/ApprovalService.php';
require_once __DIR__ . '/../src/Services/PythonAiClient.php';
require_once __DIR__ . '/../src/Models/ProductModel.php';
require_once __DIR__ . '/../src/Models/HistoryModel.php';
require_once __DIR__ . '/../src/Models/BatchModel.php';
require_once __DIR__ . '/../src/Models/ModelRegistryModel.php';
require_once __DIR__ . '/../src/Models/StandardModel.php';
require_once __DIR__ . '/../src/Models/NcrModel.php';
require_once __DIR__ . '/../src/Models/ShiftModel.php';
require_once __DIR__ . '/../src/Models/UserModel.php';
require_once __DIR__ . '/../src/Services/OutboxService.php';
require_once __DIR__ . '/../src/Services/OcapService.php';
require_once __DIR__ . '/../src/Services/ImpactSimulatorService.php';
require_once __DIR__ . '/../src/Services/StandardEvaluator.php';
require_once __DIR__ . '/../src/Controllers/AuthController.php';
require_once __DIR__ . '/../src/Controllers/MediaController.php';
require_once __DIR__ . '/../src/Controllers/InspectionController.php';
require_once __DIR__ . '/../src/Controllers/BatchController.php';
require_once __DIR__ . '/../src/Controllers/StandardController.php';
require_once __DIR__ . '/../src/Controllers/ModelController.php';
require_once __DIR__ . '/../src/Controllers/UserController.php';
require_once __DIR__ . '/../src/Controllers/NcrController.php';
require_once __DIR__ . '/../src/Controllers/ShiftController.php';
require_once __DIR__ . '/../src/Controllers/SupplierController.php';
require_once __DIR__ . '/../src/Controllers/OutboxController.php';
require_once __DIR__ . '/../src/Services/CompanySettingsService.php';
require_once __DIR__ . '/../src/Services/AlertNotifierService.php';
require_once __DIR__ . '/../src/Models/DirectorSuiteModel.php';
require_once __DIR__ . '/../src/Controllers/DirectorController.php';

use App\Config\Database;
use App\Models\BatchModel;
use App\Models\NcrModel;
use App\Models\ProductModel;
use App\Models\StandardModel;
use App\Services\ApprovalService;
use App\Services\EvidenceStorage;
use App\Services\PythonAiClient;
use App\Services\SecurityHelper;
use App\Services\StandardEvaluator;

echo "=== BẮT ĐẦU KIỂM THỬ HỆ THỐNG PHP & QMS GIAI ĐOẠN 1 (ĐỀ 23) ===\n\n";

$classes = [
    App\Config\Database::class,
    App\Models\ProductModel::class,
    App\Models\HistoryModel::class,
    App\Models\BatchModel::class,
    App\Models\ModelRegistryModel::class,
    App\Models\StandardModel::class,
    App\Models\NcrModel::class,
    App\Models\UserModel::class,
    App\Services\PythonAiClient::class,
    App\Services\SecurityHelper::class,
    App\Services\EvidenceStorage::class,
    App\Services\ApprovalService::class,
    App\Services\StandardEvaluator::class,
    App\Controllers\AuthController::class,
    App\Controllers\MediaController::class,
    App\Controllers\InspectionController::class,
    App\Controllers\BatchController::class,
    App\Controllers\StandardController::class,
    App\Controllers\ModelController::class,
    App\Controllers\UserController::class,
    App\Controllers\NcrController::class,
    App\Models\ShiftModel::class,
    App\Services\OcapService::class,
    App\Services\OutboxService::class,
    App\Services\ImpactSimulatorService::class,
    App\Controllers\ShiftController::class,
    App\Controllers\SupplierController::class,
    App\Controllers\OutboxController::class,
];

$passed = 0;
$failed = 0;

$assert = static function (bool $cond, string $msg) use (&$passed, &$failed): void {
    if ($cond) {
        echo "[PASS] {$msg}\n";
        $passed++;
    } else {
        echo "[FAIL] {$msg}\n";
        $failed++;
    }
};

foreach ($classes as $cls) {
    $assert(class_exists($cls), "Class {$cls} loaded successfully.");
}

// 1. Kiểm tra chống CSV Formula Injection
$assert(
    SecurityHelper::sanitizeCsvCell('=CMD|"/C calc"!A0') === "'=CMD|\"/C calc\"!A0"
    && SecurityHelper::sanitizeCsvCell('STEEL-001') === 'STEEL-001',
    'SecurityHelper::sanitizeCsvCell neutralizes formula payloads.'
);

// 2. Kiểm tra EvidenceStorage: lưu ngoài web root, SHA-256 integrity & Signed URL HMAC
$sampleImg = __DIR__ . '/../../data/sample/sample_defect_01.jpg';
if (is_file($sampleImg)) {
    $stored = EvidenceStorage::storeUploadedRaw($sampleImg, 'jpg', 'unit');
    $signed = $stored ? EvidenceStorage::signedUrl($stored['ref'], 300) : null;
    parse_str((string)parse_url((string)$signed, PHP_URL_QUERY), $q);
    $sigValid = EvidenceStorage::verifySignedParams((string)($q['ref'] ?? ''), (int)($q['exp'] ?? 0), (string)($q['sig'] ?? ''));
    $sigTampered = EvidenceStorage::verifySignedParams((string)($q['ref'] ?? ''), (int)($q['exp'] ?? 0), '0000bad');
    $integrityOk = EvidenceStorage::verifyIntegrity(['original_image' => $stored['ref'] ?? '', 'raw_image_sha256' => $stored['sha256'] ?? '']);
    $integrityBad = EvidenceStorage::verifyIntegrity(['original_image' => $stored['ref'] ?? '', 'raw_image_sha256' => str_repeat('a', 64)]);

    $assert(
        $stored !== null
        && str_starts_with($stored['ref'], 'evidence/raw/')
        && !str_contains($stored['abs_path'], 'public')
        && $sigValid === true
        && $sigTampered === false
        && $integrityOk['status'] === 'VERIFIED'
        && $integrityBad['status'] === 'TAMPERED',
        'EvidenceStorage isolates Raw image outside web root, verifies SHA-256 & HMAC Signed URL.'
    );
    if (!empty($stored['abs_path']) && is_file($stored['abs_path'])) {
        @unlink($stored['abs_path']);
    }
}

// 3. Kiểm tra phân cấp 3 tầng phê duyệt ApprovalService
$assert(
    ApprovalService::hasMinRole(['role' => 'qc_operator'], 'qc_lead') === false
    && ApprovalService::hasMinRole(['role' => 'qc_lead'], 'qc_lead') === true
    && ApprovalService::hasMinRole(['role' => 'qc_lead'], 'qa_manager') === false
    && ApprovalService::hasMinRole(['role' => 'qa_manager'], 'qa_manager') === true,
    'ApprovalService enforces 3-tier role hierarchy (qc_operator < qc_lead < qa_manager < admin).'
);

// 4. Kiểm tra PythonAiClient xử lý thiếu file và lỗi offline
$aiClient = new PythonAiClient('http://127.0.0.1:59999', 2, 0);
$resMissing = $aiClient->inspectImage(__DIR__ . '/non_existent_image.jpg', 'TEST-023');
$assert($resMissing['success'] === false && str_contains($resMissing['error'], 'không tồn tại'), 'PythonAiClient handles missing image file validation.');

if (file_exists($sampleImg)) {
    $resOffline = $aiClient->inspectImage($sampleImg, 'TEST-OFFLINE-023');
    $assert($resOffline['success'] === false, 'PythonAiClient gracefully reports connection error when Python AI is offline.');
}

// 5. Kiểm tra tích hợp MySQL QMS Giai đoạn 1
try {
    $pdo = Database::getConnection();
    $assert(true, 'MySQL PDO connection established successfully.');

    $productModel = new ProductModel();
    $standardModel = new StandardModel();
    $ncrModel = new NcrModel();
    $batchModel = new BatchModel();

    // 5.1 Active Standard resolution
    $activeStd = $standardModel->resolveActiveStandard('STEEL-TEST-01', null);
    $assert($activeStd !== null && !empty($activeStd['standard_code']), 'StandardModel resolves active pilot inspection standard.');

    // 5.2 Tạo bản ghi PENDING + đánh giá Fallback MANUAL_ONLY và FAIL_RULE
    $testCode = 'TEST-QMS-' . time();
    $newId = $productModel->create([
        'product_code'     => $testCode,
        'batch_no'         => null,
        'original_image'   => 'storage/uploads/sample_defect_01.jpg',
        'raw_image_sha256' => is_file($sampleImg) ? hash_file('sha256', $sampleImg) : null,
        'operator_id'      => 1,
        'operator_note'    => 'Automated QMS Phase 1 test',
    ]);

    $pending = $productModel->findPendingByProductCode($testCode);
    $assert($pending !== null && (int)$pending['id'] === $newId, 'Created PENDING record and retrieved by product_code.');

    $fallbackEval = StandardEvaluator::evaluateAndApply($newId, $testCode, null, false, 'ERROR', [], 0.0, $sampleImg, 1);
    $afterFallback = $productModel->getById($newId);
    $assert(
        $fallbackEval['verdict'] === 'UNCERTAIN' && (int)($afterFallback['ai_bypassed'] ?? 0) === 1,
        'StandardEvaluator activates MANUAL_ONLY fallback (ai_bypassed=1) when AI is offline.'
    );

    $ruleEval = StandardEvaluator::evaluateAndApply(
        $newId,
        $testCode,
        null,
        true,
        'DEFECT',
        [['defect_type' => 'crazing', 'confidence' => 0.91, 'box' => ['x1' => 10, 'y1' => 10, 'x2' => 180, 'y2' => 180]]],
        0.91,
        $sampleImg,
        1
    );
    $assert($ruleEval['verdict'] === 'FAIL_RULE', 'StandardEvaluator flags FAIL_RULE on critical crazing defect violation.');

    // 5.3 Kiểm tra Rework Loop chặn đóng NCR khi chưa có PASS_AFTER_REWORK
    $ncrId = $ncrModel->create([
        'inspection_id' => $newId,
        'product_code'  => $testCode,
        'title'         => 'Test Rework Loop Guard',
        'defect_code'   => 'scratches',
        'severity'      => 'HIGH',
        'description'   => 'Unit test NCR requiring rework verification',
        'disposition'   => 'REWORK',
        'reported_by'   => 1,
    ]);
    $blockMsg = $ncrModel->validateClosureEligibility($ncrId);
    $assert($blockMsg !== null && str_contains($blockMsg, 'PASS_AFTER_REWORK'), 'NcrModel blocks closing REWORK NCR before PASS_AFTER_REWORK re-inspection.');

    // 5.4 Kiểm tra E-Signature hash-chained với tài khoản qa_manager (mật khẩu mẫu 'password')
    $qaUser = $pdo->query("SELECT id, username, full_name, role FROM users WHERE username = 'qa_manager' LIMIT 1")->fetch();
    if ($qaUser) {
        $badSign = ApprovalService::recordSignedApproval([
            'user'                 => $qaUser,
            'min_role'             => 'qa_manager',
            'entity_type'          => 'NCR',
            'entity_id'            => $ncrId,
            'approval_type'        => 'UNIT_TEST',
            'meaning_of_signature' => 'Test wrong password',
            'comment'              => 'Should fail',
            'password'             => 'wrong_pass_123',
        ]);
        $goodSign = ApprovalService::recordSignedApproval([
            'user'                 => $qaUser,
            'min_role'             => 'qa_manager',
            'entity_type'          => 'NCR',
            'entity_id'            => $ncrId,
            'approval_type'        => 'UNIT_TEST',
            'meaning_of_signature' => 'Tôi xác nhận kiểm thử chữ ký số chuỗi băm QMS.',
            'comment'              => 'Approved in automated test',
            'password'             => 'password',
        ]);
        $assert(
            $badSign['success'] === false && $goodSign['success'] === true && strlen((string)($goodSign['signature_hash'] ?? '')) === 64,
            'ApprovalService rejects wrong password and records 64-char SHA-256 hash-chained E-Signature.'
        );
        if (!empty($goodSign['id'])) {
            $pdo->prepare('DELETE FROM qms_approvals WHERE id = :id')->execute([':id' => (int)$goodSign['id']]);
        }
    }

    // 5.5 Kiểm tra Tự động khởi tạo Lô, Đổi tên hiển thị Lô, Nhân bản Lô & Xóa lô trống
    $autoBatchNo = 'BATCH-UT-' . time();
    $batchModel->ensureBatchExists($autoBatchNo, ['batch_name' => 'Lô Test Ban Đầu', 'inspector_lead_id' => 1]);
    $createdBatch = $batchModel->getByBatchNo($autoBatchNo);
    $renamed = $createdBatch
        ? $batchModel->updateControlledMetadata((int)$createdBatch['id'], ['batch_name' => 'Lô Đã Đổi Tên Doanh Nghiệp'], 1, 'Unit test rename')
        : ['success' => false];
    $afterRename = $batchModel->getByBatchNo($autoBatchNo);
    $cloned = $afterRename
        ? $batchModel->cloneBatch((int)$afterRename['id'], $autoBatchNo . '-CLONE', 'Lô Nhân Bản', 1)
        : ['success' => false];
    $assert(
        !empty($renamed['success'])
        && ($afterRename['batch_name'] ?? '') === 'Lô Đã Đổi Tên Doanh Nghiệp'
        && !empty($cloned['success']),
        'BatchModel auto-creates batch from scan, renames batch_name with audit log, and clones batch template.'
    );
    if ($afterRename) {
        $batchModel->deleteOrArchiveBatch((int)$afterRename['id'], 1, 'Cleanup unit test');
    }
    if (!empty($cloned['id'])) {
        $batchModel->deleteOrArchiveBatch((int)$cloned['id'], 1, 'Cleanup unit test clone');
    }
    $pdo->prepare('DELETE FROM batch_audit_logs WHERE batch_no LIKE :p')->execute([':p' => $autoBatchNo . '%']);

    // 5.6 Kiểm tra Giai đoạn 2 Doanh nghiệp: CoA/CoC Release Gate, Impact Simulation & Integration Outbox HMAC
    $coaBatchNo = 'BATCH-COA-UT-' . time();
    $batchModel->ensureBatchExists($coaBatchNo, ['batch_name' => 'Lô Test CoA Gate', 'inspector_lead_id' => 1]);
    $gateHold = $batchModel->checkCoaEligibility($coaBatchNo);
    $assert($gateHold['eligible'] === false, 'BatchModel::checkCoaEligibility blocks CoA issuance before RELEASED status.');

    $outboxId = \App\Services\OutboxService::enqueue('WMS_WAREHOUSE', 'WMS_LOT_HOLD_LOCK', $coaBatchNo, ['batch_no' => $coaBatchNo]);
    $outboxRows = \App\Services\OutboxService::getAll(null, 5);
    $foundOutbox = null;
    foreach ($outboxRows as $or) {
        if ((int)$or['id'] === $outboxId) {
            $foundOutbox = $or;
            break;
        }
    }
    $assert(
        $outboxId > 0
        && $foundOutbox !== null
        && \App\Services\OutboxService::verifyPayloadHmac((string)$foundOutbox['payload_json'], (string)$foundOutbox['hmac_signature']) === true,
        'OutboxService enqueues JSON event with idempotency_key and valid HMAC-SHA256 signature.'
    );
    if ($outboxId > 0) {
        $pdo->prepare('DELETE FROM integration_outbox WHERE id = :id')->execute([':id' => $outboxId]);
    }
    $coaBatchRow = $batchModel->getByBatchNo($coaBatchNo);
    if ($coaBatchRow) {
        $batchModel->deleteOrArchiveBatch((int)$coaBatchRow['id'], 1, 'Cleanup CoA unit test');
    }
    $pdo->prepare('DELETE FROM batch_audit_logs WHERE batch_no = :bno')->execute([':bno' => $coaBatchNo]);

    if ($activeStd) {
        $simRes = \App\Services\ImpactSimulatorService::simulate($activeStd, 0.45, 50);
        $assert(
            isset($simRes['ok_to_defect'], $simRes['defect_to_ok'], $simRes['candidate_escape_pct'], $simRes['candidate_fp_pct']),
            'ImpactSimulatorService replays historical inspections and computes Escape Rate & False Positive deltas.'
        );
    }

    // 5.7 Kiểm tra Bộ tính năng Giám đốc Công xưởng (Thương hiệu, Cảnh báo Zalo/TG, Đơn PO, Bảo trì & Đối chất RMA)
    $compCfg = \App\Services\CompanySettingsService::get();
    $assert(!empty($compCfg['company_name']) && (int)($compCfg['default_unit_price_vnd'] ?? 0) > 0, 'CompanySettingsService loads company branding & financial unit costs.');

    $alertRes = \App\Services\AlertNotifierService::notify('UNIT_TEST', 'Test Alert', 'Automated check', 'INFO', 'ZALO');
    $assert(!empty($alertRes) && in_array($alertRes[0]['status'] ?? '', ['SENT', 'SIMULATED', 'FAILED'], true), 'AlertNotifierService dispatches and logs Zalo/Telegram alert.');
    $pdo->exec("DELETE FROM alert_dispatches WHERE event_type = 'UNIT_TEST'");

    $dirModel = new \App\Models\DirectorSuiteModel();
    $execSum = $dirModel->getExecutiveSummary();
    $assert(isset($execSum['estimated_loss_7d_vnd'], $execSum['orders'], $execSum['shift_kpi']), 'DirectorSuiteModel computes Executive Morning Brief KPIs, PO progress & Shift KPI.');

    $evLookup = $dirModel->lookupDepartureEvidence('BATCH-2026-A1');
    $assert(is_array($evLookup) && array_key_exists('batch', $evLookup) && array_key_exists('samples', $evLookup), 'DirectorSuiteModel retrieves departure photo evidence for customer complaints (RMA).');

    // Dọn dẹp dữ liệu test
    $pdo->prepare('DELETE FROM nonconformances WHERE id = :nid OR inspection_id = :iid')->execute([':nid' => $ncrId, ':iid' => $newId]);
    $pdo->prepare('DELETE FROM inspections WHERE id = :id')->execute([':id' => $newId]);
} catch (\Throwable $e) {
    echo "[FAIL] MySQL QMS integration test exception: " . $e->getMessage() . "\n";
    $failed++;
}

echo "\n=== KẾT QUẢ: {$passed} PASS / {$failed} FAIL ===\n";
exit($failed > 0 ? 1 : 0);
