<?php

namespace App\Controllers;

use App\Models\ProductModel;
use App\Models\HistoryModel;
use App\Models\BatchModel;
use App\Models\ModelRegistryModel;
use App\Models\ShiftModel;
use App\Services\DefectTranslator;
use App\Services\OcapService;
use App\Services\PythonAiClient;
use App\Services\SecurityHelper;

class InspectionController
{
    private ProductModel $productModel;
    private HistoryModel $historyModel;
    private PythonAiClient $aiClient;

    public function __construct()
    {
        $this->productModel = new ProductModel();
        $this->historyModel = new HistoryModel();
        $this->aiClient = new PythonAiClient();
    }

    /**
     * Dashboard thống kê chất lượng bằng Chart.js + Alpine.js
     */
    public function dashboard(): void
    {
        $user = AuthController::requireAuth();
        $stats = $this->productModel->getDashboardStats();
        $batchSummary = $this->productModel->getBatchQualitySummary();
        $defectStats = $this->productModel->getDefectTypeStatistics();
        $dailyTrend = $this->productModel->getDailyTrend(14);
        $operatorStats = $this->productModel->getOperatorPerformance();
        $recentInspections = $this->productModel->getAll(null, null, 1, 5);
        $heatmapData = $this->productModel->getSpatialDefectHeatmap(8, 6);
        $batchHeatmaps = ['ALL' => $heatmapData];
        foreach ($batchSummary as $bs) {
            $bCode = trim((string)($bs['batch_no'] ?? ''));
            if ($bCode !== '' && $bCode !== 'UNASSIGNED' && !isset($batchHeatmaps[$bCode])) {
                $batchHeatmaps[$bCode] = $this->productModel->getSpatialDefectHeatmap(8, 6, $bCode);
            }
        }

        require __DIR__ . '/../../templates/inspection/dashboard.php';
    }

    /**
     * Endpoint JSON kiểm tra trạng thái dịch vụ Python AI cho thanh trạng thái Navbar
     */
    public function aiHealth(): void
    {
        AuthController::requireAuth();
        header('Content-Type: application/json; charset=UTF-8');
        $health = $this->aiClient->checkHealth();
        echo json_encode($health, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Phiếu in / xuất PDF báo cáo kiểm định chất lượng sản phẩm
     */
    public function printReport(): void
    {
        AuthController::requireAuth();
        $id = (int)($_GET['id'] ?? 0);
        $inspection = $this->productModel->getById($id);
        if (!$inspection) {
            die('Không tìm thấy bản ghi kiểm định sản phẩm.');
        }
        $normalizedDefects = $this->productModel->getNormalizedDefects($id);
        $defects = !empty($inspection['defect_details']) ? json_decode($inspection['defect_details'], true) : [];
        $history = $this->historyModel->getByInspectionId($id);
        $certSignature = SecurityHelper::signInspectionCertificate($inspection);
        $diagnostics = $this->computeInspectionDiagnostics($inspection, $normalizedDefects, is_array($defects) ? $defects : []);

        require __DIR__ . '/../../templates/inspection/qc_certificate_print.php';
    }

    /**
     * Xác thực chữ ký số HMAC-SHA256 trên Phiếu Kiểm Định QC (qua mã QR hoặc tra cứu mã chữ ký)
     */
    public function verifyCertificate(): void
    {
        AuthController::requireAuth();
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $sig = trim((string)($_GET['sig'] ?? $_POST['sig'] ?? ''));
        $inspection = $id > 0 ? $this->productModel->getById($id) : null;
        $isValid = ($inspection && $sig !== '')
            ? SecurityHelper::verifyInspectionCertificate($inspection, $sig)
            : null;

        if ($isValid === false) {
            SecurityHelper::logSecurityEvent('CERT_VERIFY_FAILED', "inspection_id={$id}");
        }

        require __DIR__ . '/../../templates/inspection/verify_certificate.php';
    }

    /**
     * Giao diện quét ảnh trực tiếp từ Camera / Webcam
     */
    public function camera(): void
    {
        AuthController::requireAuth();
        $batchModel = new BatchModel();
        $activeBatches = $batchModel->getActiveBatchCodes();
        $registryModel = new ModelRegistryModel();
        $defaultThreshold = $registryModel->getActiveDefaultThreshold();

        // Lấy 12 ảnh mẫu đa dạng nhiều lớp lỗi (xước, rạn, rỗ, mảng bám, tạp chất, vảy cán...) cho Camera Giả Lập
        $demoCameraSamples = [];
        $datasetsRoot = realpath(__DIR__ . '/../../../data/datasets');
        if ($datasetsRoot && is_dir($datasetsRoot)) {
            $scanDirs = [
                $datasetsRoot . '/neu-det-yolo/images/val',
                $datasetsRoot . '/neu-det-yolo/images/train',
                $datasetsRoot . '/merged-surface-15/images/val',
            ];
            $byPrefix = [];
            foreach ($scanDirs as $sd) {
                if (!is_dir($sd)) continue;
                foreach (scandir($sd) ?: [] as $fn) {
                    $ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) continue;
                    $prefix = strtolower(explode('_', $fn)[0] ?? 'other');
                    if (count($byPrefix[$prefix] ?? []) >= 2) continue;
                    $rel = ltrim(str_replace('\\', '/', substr($sd . DIRECTORY_SEPARATOR . $fn, strlen($datasetsRoot))), '/');
                    $byPrefix[$prefix][] = 'index.php?page=dataset_sample&path=' . rawurlencode($rel);
                    if (count($byPrefix) >= 8) {
                        $totalNow = array_sum(array_map('count', $byPrefix));
                        if ($totalNow >= 12) break 2;
                    }
                }
            }
            foreach ($byPrefix as $list) {
                foreach ($list as $url) {
                    $demoCameraSamples[] = $url;
                    if (count($demoCameraSamples) >= 12) break 2;
                }
            }
        }

        require __DIR__ . '/../../templates/inspection/live_camera_station.php';
    }

    /**
     * Endpoint JSON nhận ảnh chụp từ Camera và trả kết quả AI tức thì
     */
    public function apiCameraScan(): void
    {
        $user = AuthController::requireAuth(true);
        header('Content-Type: application/json; charset=UTF-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Phương thức không được hỗ trợ.']);
            exit;
        }

        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Phiên làm việc không hợp lệ (CSRF). Vui lòng tải lại trang.']);
            exit;
        }

        if (!SecurityHelper::checkRateLimit('api_camera_scan', 30, 60)) {
            http_response_code(429);
            echo json_encode(['success' => false, 'error' => 'Tần suất quét camera vượt giới hạn cho phép (tối đa 30 lượt/phút).']);
            exit;
        }

        $productCode = trim($_POST['product_code'] ?? ('CAM-' . date('Ymd-His')));
        $batchNo = trim($_POST['batch_no'] ?? '');
        $confThreshold = isset($_POST['confidence_threshold']) && is_numeric($_POST['confidence_threshold'])
            ? (float)$_POST['confidence_threshold']
            : 0.45;
        $enhanceContrast = isset($_POST['enhance_contrast']);

        if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $productCode)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Mã sản phẩm chỉ gồm chữ, số, dấu (- _ .) và dài tối đa 64 ký tự.']);
            exit;
        }

        if ($confThreshold < 0.05 || $confThreshold > 0.99) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Ngưỡng tin cậy phải từ 0.05 đến 0.99.']);
            exit;
        }

        $maxUploadBytes = ((int)(getenv('MAX_UPLOAD_MB') ?: 10)) * 1024 * 1024;
        $uploadValidation = SecurityHelper::validateUploadedImage($_FILES['surface_image'] ?? [], $maxUploadBytes);
        if (!$uploadValidation['valid']) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $uploadValidation['error']]);
            exit;
        }

        $stationGate = (new ShiftModel())->checkStationGate($batchNo ?: null);
        if (!$stationGate['allowed']) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => $stationGate['reason']], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $andonStop = OcapService::findActiveAndonStop($batchNo ?: null);
        if ($andonStop !== null) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => "ANDON DỪNG CHUYỀN ({$andonStop['alert_code']}): {$andonStop['details']}"], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $incomingSha = @hash_file('sha256', (string)$_FILES['surface_image']['tmp_name']) ?: '';
        $dupBlock = OcapService::checkDuplicateSha256BeforeScan($incomingSha, $batchNo ?: null, (int)$user['id'], false);
        if ($dupBlock !== null) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => $dupBlock['reason']], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $storedRaw = \App\Services\EvidenceStorage::storeUploadedRaw(
            $_FILES['surface_image']['tmp_name'],
            (string)$uploadValidation['ext'],
            'cam'
        );
        if ($storedRaw === null) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Không thể lưu ảnh chụp camera vào kho bằng chứng.']);
            exit;
        }
        $targetUploadPath = $storedRaw['abs_path'];

        if ($batchNo !== '') {
            (new BatchModel())->ensureBatchExists($batchNo, [
                'inspector_lead_id' => (int)$user['id'],
                'notes'             => 'Tự động tạo từ trạm Camera QC.',
            ]);
        }

        $inspectionId = $this->productModel->create([
            'product_code'     => $productCode,
            'batch_no'         => $batchNo ?: null,
            'shift_session_id' => $stationGate['shift']['id'] ?? null,
            'original_image'   => $storedRaw['ref'],
            'raw_image_sha256' => $storedRaw['sha256'],
            'operator_id'      => $user['id'],
            'operator_note'    => 'Chụp trực tiếp từ Camera QC',
        ]);

        $this->historyModel->log($inspectionId, 'UPLOAD_IMAGE', null, 'PENDING', (int)$user['id'], 'Chụp ảnh trực tiếp từ Camera QC (SHA-256: ' . substr($storedRaw['sha256'], 0, 12) . ')');

        $outcome = $this->runAiAndPersist(
            $inspectionId,
            $targetUploadPath,
            $productCode,
            $confThreshold,
            $enhanceContrast,
            ''
        );

        $saved = $this->productModel->getById($inspectionId);
        $defects = !empty($saved['defect_details']) ? json_decode($saved['defect_details'], true) : [];
        if (is_array($defects)) {
            foreach ($defects as &$df) {
                $df['defect_type_vi'] = DefectTranslator::toVietnamese((string)($df['defect_type'] ?? ''));
            }
            unset($df);
        } else {
            $defects = [];
        }

        echo json_encode([
            'success'            => true,
            'ai_online'          => $outcome['success'],
            'warning'            => $outcome['error'],
            'inspection_id'      => $inspectionId,
            'product_code'       => $productCode,
            'status'             => $saved['final_status'] ?? 'PENDING',
            'defect_count'       => (int)($saved['defect_count'] ?? 0),
            'max_confidence'     => $saved['confidence_score'] !== null ? (float)$saved['confidence_score'] : null,
            'model_version'      => $saved['model_version'] ?? null,
            'processing_time_ms' => $saved['processing_time_ms'] ?? null,
            'original_image'     => $saved['original_image'] ?? null,
            'result_image'       => $saved['result_image'] ?? null,
            'defects'            => $defects,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API nhận diện realtime nhẹ (không ghi CSDL) để vẽ khung lỗi trực tiếp lên video
     */
    public function apiCameraLive(): void
    {
        AuthController::requireAuth(true);
        header('Content-Type: application/json; charset=UTF-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Phiên không hợp lệ (CSRF).']);
            exit;
        }

        if (!SecurityHelper::checkRateLimit('api_camera_live', 120, 60)) {
            http_response_code(429);
            echo json_encode(['success' => false, 'error' => 'Tần suất khung hình vượt giới hạn an toàn.']);
            exit;
        }

        $maxUploadBytes = ((int)(getenv('MAX_UPLOAD_MB') ?: 10)) * 1024 * 1024;
        $uploadValidation = SecurityHelper::validateUploadedImage($_FILES['surface_image'] ?? [], $maxUploadBytes);
        if (!$uploadValidation['valid']) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $uploadValidation['error']]);
            exit;
        }

        $conf = max(0.05, min(0.99, (float)($_POST['confidence_threshold'] ?? 0.45)));
        $clahe = isset($_POST['enhance_contrast']) && $_POST['enhance_contrast'] === '1';

        $tmpImg = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'live_cam_' . bin2hex(random_bytes(8)) . '.' . $uploadValidation['ext'];
        if (!move_uploaded_file($_FILES['surface_image']['tmp_name'], $tmpImg)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Không thể đọc khung hình tạm.']);
            exit;
        }

        $aiResult = $this->aiClient->inspectImage($tmpImg, 'LIVE-PREVIEW', $conf, $clahe);
        @unlink($tmpImg);

        if (!$aiResult['success']) {
            echo json_encode(['success' => false, 'error' => $aiResult['error'] ?? 'AI offline']);
            exit;
        }

        $data = $aiResult['data'] ?? [];
        $liveDefectsList = is_array($data['defects'] ?? null) ? $data['defects'] : [];
        foreach ($liveDefectsList as &$ldf) {
            $ldf['defect_type_vi'] = DefectTranslator::toVietnamese((string)($ldf['defect_type'] ?? ''));
        }
        unset($ldf);
        echo json_encode([
            'success'            => true,
            'status'             => $data['status'] ?? 'OK',
            'defect_count'       => (int)($data['defect_count'] ?? 0),
            'processing_time_ms' => $data['processing_time_ms'] ?? null,
            'defects'            => $liveDefectsList,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Danh sách kiểm định kèm bộ lọc
     */
    public function index(): void
    {
        $user = AuthController::requireAuth();
        $status = $_GET['status'] ?? null;
        $keyword = trim($_GET['keyword'] ?? '');
        $page = max(1, (int)($_GET['p'] ?? 1));
        $limit = 10;

        $stats = $this->productModel->getDashboardStats();
        $inspections = $this->productModel->getAll($status, $keyword, $page, $limit);
        $totalItems = $this->productModel->countAll($status, $keyword);
        $totalPages = ceil($totalItems / $limit);

        require __DIR__ . '/../../templates/inspection/inspection_queue.php';
    }

    /**
     * Form tải ảnh bề mặt & thực hiện gọi suy luận AI
     */
    public function create(): void
    {
        $user = AuthController::requireAuth();
        $registryModel = new ModelRegistryModel();
        $defaultThreshold = (string)$registryModel->getActiveDefaultThreshold();
        $error = null;
        $fieldErrors = [];
        $reworkOfId = (int)($_POST['rework_of_inspection_id'] ?? $_GET['rework_of'] ?? 0);
        $linkedNcrId = (int)($_POST['ncr_id'] ?? $_GET['ncr_id'] ?? 0);
        $reworkSource = $reworkOfId > 0 ? $this->productModel->getById($reworkOfId) : null;

        $oldInput = [
            'product_code'         => $reworkSource ? ($reworkSource['product_code'] . '-RW') : '',
            'batch_no'             => $reworkSource ? (string)($reworkSource['batch_no'] ?? '') : '',
            'confidence_threshold' => $defaultThreshold,
            'operator_note'        => $reworkSource ? ("Kiểm định lại sau Rework cho hồ sơ #{$reworkOfId}") : '',
            'enhance_contrast'     => false,
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $productCode = trim($_POST['product_code'] ?? '');
            $batchNo = trim($_POST['batch_no'] ?? '');
            $operatorNote = mb_substr(trim($_POST['operator_note'] ?? ''), 0, 1000);
            $rawThreshold = trim($_POST['confidence_threshold'] ?? '0.45');
            $confThreshold = is_numeric($rawThreshold) ? (float)$rawThreshold : -1;
            $enhanceContrast = isset($_POST['enhance_contrast']);
            $tiledInference = isset($_POST['tiled_inference']);
            $useTta = isset($_POST['use_tta']);
            $ensemble = isset($_POST['ensemble']);

            $oldInput = [
                'product_code'         => $productCode,
                'batch_no'             => $batchNo,
                'confidence_threshold' => $rawThreshold,
                'operator_note'        => $operatorNote,
                'enhance_contrast'     => $enhanceContrast,
                'tiled_inference'      => $tiledInference,
                'use_tta'              => $useTta,
                'ensemble'             => $ensemble,
            ];

            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang và thử lại.';
            } else {
                if ($productCode === '' || !preg_match('/^[A-Za-z0-9._-]{1,64}$/', $productCode)) {
                    $fieldErrors['product_code'] = 'Mã sản phẩm (product_code) chỉ gồm chữ, số, dấu (- _ .) và dài tối đa 64 ký tự.';
                }

                if ($batchNo !== '' && strlen($batchNo) > 64) {
                    $fieldErrors['batch_no'] = 'Mã lô sản xuất tối đa 64 ký tự.';
                }

                if ($confThreshold < 0.05 || $confThreshold > 0.99) {
                    $fieldErrors['confidence_threshold'] = 'Ngưỡng tin cậy (confidence_threshold) phải nằm trong khoảng 0.05 - 0.99.';
                }

                $maxUploadBytes = ((int)(getenv('MAX_UPLOAD_MB') ?: 10)) * 1024 * 1024;
                $uploadValidation = SecurityHelper::validateUploadedImage($_FILES['surface_image'] ?? [], $maxUploadBytes);
                if (!$uploadValidation['valid']) {
                    $fieldErrors['surface_image'] = $uploadValidation['error'];
                }

                if (!empty($fieldErrors)) {
                    $error = 'Vui lòng kiểm tra lại các trường thông tin được đánh dấu bên dưới.';
                } else {
                    $file = $_FILES['surface_image'];
                    $selectedShiftId = (int)($_POST['shift_session_id'] ?? 0);
                    $stationGate = (new ShiftModel())->checkStationGate($batchNo ?: null, $selectedShiftId > 0 ? $selectedShiftId : null);
                    $andonStop = OcapService::findActiveAndonStop($batchNo ?: null);
                    $incomingSha = @hash_file('sha256', (string)$file['tmp_name']) ?: '';
                    $dupBlock = OcapService::checkDuplicateSha256BeforeScan($incomingSha, $batchNo ?: null, (int)$user['id'], $reworkOfId > 0);

                    if (!$stationGate['allowed']) {
                        $error = $stationGate['reason'];
                    } elseif ($andonStop !== null) {
                        $error = "Lệnh dừng chuyền đỏ đang kích hoạt ({$andonStop['alert_code']}): {$andonStop['details']} — Trưởng ca phải xác nhận khắc phục tại trang Vận hành Ca & Andon trước khi quét tiếp!";
                    } elseif ($dupBlock !== null) {
                        $error = $dupBlock['reason'];
                    } else {
                    $safeExt = (string)$uploadValidation['ext'];
                    $storedRaw = \App\Services\EvidenceStorage::storeUploadedRaw($file['tmp_name'], $safeExt, 'img');

                    if ($storedRaw !== null) {
                        if ($batchNo !== '') {
                            (new BatchModel())->ensureBatchExists($batchNo, [
                                'inspector_lead_id' => (int)$user['id'],
                            ]);
                        }
                        $targetUploadPath = $storedRaw['abs_path'];
                        $relativePath = $storedRaw['ref'];

                        // Tránh tạo bản ghi trùng nếu mã sản phẩm này đang ở trạng thái Chưa chấm (PENDING)
                        $existingPending = $reworkOfId > 0 ? null : $this->productModel->findPendingByProductCode($productCode);
                        if ($existingPending) {
                            $inspectionId = (int)$existingPending['id'];
                            $this->productModel->updatePendingSubmission(
                                $inspectionId,
                                $batchNo ?: $existingPending['batch_no'],
                                $relativePath,
                                (int)$user['id'],
                                $operatorNote ?: $existingPending['operator_note'],
                                $storedRaw['sha256']
                            );
                            $this->historyModel->log(
                                $inspectionId,
                                'RESUBMIT_PENDING',
                                'PENDING',
                                'PENDING',
                                (int)$user['id'],
                                'Gửi lại yêu cầu trên bản ghi Chưa chấm cùng mã sản phẩm (tránh tạo trùng)'
                            );
                        } else {
                            $inspectionId = $this->productModel->create([
                                'product_code'            => $productCode,
                                'batch_no'                => $batchNo,
                                'shift_session_id'        => $stationGate['shift']['id'] ?? null,
                                'original_image'          => $relativePath,
                                'raw_image_sha256'        => $storedRaw['sha256'],
                                'rework_of_inspection_id' => $reworkOfId > 0 ? $reworkOfId : null,
                                'ncr_id'                  => $linkedNcrId > 0 ? $linkedNcrId : null,
                                'operator_id'             => $user['id'],
                                'operator_note'           => $operatorNote
                            ]);

                            $this->historyModel->log(
                                $inspectionId,
                                $reworkOfId > 0 ? 'REWORK_REINSPECT' : 'UPLOAD_IMAGE',
                                null,
                                'PENDING',
                                (int)$user['id'],
                                ($reworkOfId > 0 ? "Tải ảnh kiểm định lại sau Rework (gốc #{$reworkOfId})" : 'Tải ảnh bề mặt lên hệ thống kiểm tra')
                                . ' [SHA-256: ' . substr($storedRaw['sha256'], 0, 12) . ']'
                            );
                        }

                        // Gọi API sang dịch vụ Python AI và lưu kết quả vào đúng $inspectionId
                        $outcome = $this->runAiAndPersist(
                            $inspectionId,
                            $targetUploadPath,
                            $productCode,
                            $confThreshold,
                            $enhanceContrast,
                            '',
                            (int)$user['id'],
                            'PENDING',
                            $tiledInference,
                            $useTta,
                            $ensemble
                        );

                        if ($outcome['success']) {
                            header("Location: index.php?page=inspection_detail&id={$inspectionId}&status=success");
                            exit;
                        }

                        header("Location: index.php?page=inspection_detail&id={$inspectionId}&warning=" . urlencode($outcome['error']));
                        exit;
                    } else {
                        $error = 'Không thể lưu tệp ảnh tải lên máy chủ.';
                    }
                    }
                }
            }
        }

        $batchModel = new BatchModel();
        $activeBatches = $batchModel->getActiveBatchCodes();
        $stationGate = $stationGate ?? (new ShiftModel())->checkStationGate($oldInput['batch_no'] ?: null);

        require __DIR__ . '/../../templates/inspection/scan_single.php';
    }

    /**
     * API JSON quét từng ảnh trong hàng đợi Đa ảnh bất đồng bộ (cho phép quét 50–200+ ảnh liên tục có thanh tiến độ thực, không bị timeout HTTP)
     */
    public function apiBatchScanItem(): void
    {
        $user = AuthController::requireAuth(true);
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Phiên gửi không hợp lệ (CSRF).'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $prefixCode = preg_replace('/[^A-Za-z0-9._-]/', '', trim((string)($_POST['code_prefix'] ?? 'LOT'))) ?: 'LOT';
        $seqIndex = max(1, (int)($_POST['seq_index'] ?? 1));
        $customCode = trim((string)($_POST['product_code'] ?? ''));
        $productCode = ($customCode !== '' && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $customCode))
            ? $customCode
            : (substr($prefixCode, 0, 36) . '-' . date('His') . '-' . str_pad((string)$seqIndex, 3, '0', STR_PAD_LEFT));

        $batchNo = strtoupper(trim((string)($_POST['batch_no'] ?? '')));
        $batchName = trim((string)($_POST['batch_name'] ?? ''));
        $materialType = trim((string)($_POST['material_type'] ?? ''));
        $confThreshold = max(0.05, min(0.99, (float)($_POST['confidence_threshold'] ?? 0.45)));
        $enhanceContrast = ($_POST['enhance_contrast'] ?? '') === '1';
        $tiledInference = ($_POST['tiled_inference'] ?? '') === '1';
        $useTta = ($_POST['use_tta'] ?? '') === '1';
        $ensemble = ($_POST['ensemble'] ?? '') === '1';

        $maxUploadBytes = ((int)(getenv('MAX_UPLOAD_MB') ?: 10)) * 1024 * 1024;
        $fileInput = $_FILES['surface_image'] ?? [];
        $validation = SecurityHelper::validateUploadedImage($fileInput, $maxUploadBytes);
        if (!$validation['valid']) {
            http_response_code(422);
            echo json_encode([
                'success'      => false,
                'filename'     => $fileInput['name'] ?? 'unknown',
                'product_code' => $productCode,
                'error'        => $validation['error'],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $selectedShiftId = (int)($_POST['shift_session_id'] ?? 0);
        $stationGate = (new ShiftModel())->checkStationGate($batchNo ?: null, $selectedShiftId > 0 ? $selectedShiftId : null);
        if (!$stationGate['allowed']) {
            http_response_code(409);
            echo json_encode(['success' => false, 'filename' => $fileInput['name'] ?? 'unknown', 'product_code' => $productCode, 'error' => $stationGate['reason']], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $andonStop = OcapService::findActiveAndonStop($batchNo ?: null);
        if ($andonStop !== null) {
            http_response_code(409);
            echo json_encode(['success' => false, 'filename' => $fileInput['name'] ?? 'unknown', 'product_code' => $productCode, 'error' => "ANDON DỪNG CHUYỀN ({$andonStop['alert_code']}): {$andonStop['details']}"], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $incomingSha = @hash_file('sha256', (string)$fileInput['tmp_name']) ?: '';
        $dupBlock = OcapService::checkDuplicateSha256BeforeScan($incomingSha, $batchNo ?: null, (int)$user['id'], false);
        if ($dupBlock !== null) {
            http_response_code(409);
            echo json_encode(['success' => false, 'filename' => $fileInput['name'] ?? 'unknown', 'product_code' => $productCode, 'error' => $dupBlock['reason']], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($batchNo !== '') {
            (new BatchModel())->ensureBatchExists($batchNo, [
                'batch_name'        => $batchName,
                'material_type'     => $materialType,
                'shift_code'        => $stationGate['shift']['shift_code'] ?? null,
                'production_line'   => $stationGate['shift']['production_line'] ?? null,
                'target_quantity'   => max(20, (int)($_POST['expected_total'] ?? 100)),
                'inspector_lead_id' => (int)$user['id'],
            ]);
        }

        $storedRaw = \App\Services\EvidenceStorage::storeUploadedRaw($fileInput['tmp_name'], (string)$validation['ext'], 'batchq');
        if ($storedRaw === null) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Không thể lưu ảnh vào kho bằng chứng.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $duplicateCode = null;
        $origName = basename((string)($fileInput['name'] ?? 'image'));
        $inspectionId = $this->productModel->create([
            'product_code'     => $productCode,
            'batch_no'         => $batchNo !== '' ? $batchNo : null,
            'shift_session_id' => $stationGate['shift']['id'] ?? null,
            'original_image'   => $storedRaw['ref'],
            'raw_image_sha256' => $storedRaw['sha256'],
            'operator_id'      => (int)$user['id'],
            'operator_note'    => "Quét đa ảnh từ tệp: {$origName}",
        ]);

        $this->historyModel->log(
            $inspectionId,
            'UPLOAD_IMAGE',
            null,
            'PENDING',
            (int)$user['id'],
            "Tải ảnh từ hàng đợi Đa ảnh ({$origName}) [SHA-256: " . substr($storedRaw['sha256'], 0, 12) . ']'
        );

        $outcome = $this->runAiAndPersist(
            $inspectionId,
            $storedRaw['abs_path'],
            $productCode,
            $confThreshold,
            $enhanceContrast,
            '',
            (int)$user['id'],
            'PENDING',
            $tiledInference,
            $useTta,
            $ensemble
        );

        $savedRow = $this->productModel->getById($inspectionId);
        $savedDefects = !empty($savedRow['defect_details']) ? json_decode((string)$savedRow['defect_details'], true) : [];
        $viNames = [];
        if (is_array($savedDefects)) {
            foreach ($savedDefects as $sd) {
                $viNames[] = DefectTranslator::toVietnamese((string)($sd['defect_type'] ?? ''));
            }
        }
        $viNames = array_values(array_unique(array_filter($viNames)));
        $defCnt = (int)($savedRow['defect_count'] ?? 0);

        echo json_encode([
            'success'            => true,
            'ai_online'          => $outcome['success'],
            'id'                 => $inspectionId,
            'filename'           => $origName,
            'product_code'       => $productCode,
            'batch_no'           => $batchNo ?: null,
            'status'             => $savedRow['final_status'] ?? 'PENDING',
            'business_verdict'   => $savedRow['business_verdict'] ?? null,
            'defect_count'       => $defCnt,
            'defect_names_vi'    => $viNames,
            'max_confidence'     => $savedRow['confidence_score'] !== null ? round((float)$savedRow['confidence_score'], 4) : null,
            'processing_time_ms' => $savedRow['processing_time_ms'] !== null ? round((float)$savedRow['processing_time_ms'], 1) : null,
            'original_image'     => $savedRow['original_image'] ?? null,
            'result_image'       => $savedRow['result_image'] ?? null,
            'duplicate_of'       => $duplicateCode,
            'sha256_short'       => substr($storedRaw['sha256'], 0, 12),
            'note'               => $outcome['success']
                ? ($defCnt > 0 ? ("Phát hiện {$defCnt} lỗi: " . implode(', ', $viNames)) : 'Đạt chuẩn (0 lỗi)')
                : ($outcome['error'] ?? 'Fallback MANUAL_ONLY'),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Kiểm định hàng loạt nhiều ảnh cùng lúc (hỗ trợ tối đa 50 ảnh trực tiếp hoặc tải gói nén .ZIP nhiều ảnh, cộng hàng đợi bất đồng bộ không giới hạn trên UI)
     */
    public function batchCreate(): void
    {
        $user = AuthController::requireAuth();
        $batchModel = new BatchModel();
        $activeBatches = $batchModel->getActiveBatchCodes();
        $allBatches = $batchModel->getAllWithStats();
        $shiftsList = (new ShiftModel())->getAll(15);
        $registryModel = new ModelRegistryModel();
        $defaultThreshold = (string)$registryModel->getActiveDefaultThreshold();
        $prefillBatchNo = strtoupper(trim((string)($_GET['batch_no'] ?? '')));
        $error = null;
        $batchResults = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $contentLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($contentLen > 0 && empty($_POST) && empty($_FILES)) {
                $error = 'Tệp .ZIP vượt quá giới hạn post_max_size của PHP (' . ini_get('post_max_size') . '). Hãy khởi động lại bằng scripts/start_qc_station.sh để mở giới hạn 64 MB.';
            } elseif (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.';
            } else {
                $prefixCode = trim($_POST['code_prefix'] ?? 'PROD');
                $batchNo = strtoupper(trim($_POST['batch_no'] ?? ''));
                $batchName = trim($_POST['batch_name'] ?? '');
                $materialType = trim($_POST['material_type'] ?? '');
                $rawThreshold = trim($_POST['confidence_threshold'] ?? '0.45');
                $confThreshold = is_numeric($rawThreshold) ? (float)$rawThreshold : 0.45;
                $enhanceContrast = isset($_POST['enhance_contrast']);
                $tiledInference = isset($_POST['tiled_inference']);

                $zipErrCode = (int)($_FILES['zip_archive']['error'] ?? UPLOAD_ERR_NO_FILE);
                $hasMultiFiles = !empty($_FILES['surface_images']['name'][0]);
                $hasZip = !empty($_FILES['zip_archive']['tmp_name']) && $zipErrCode === UPLOAD_ERR_OK;

                if ($zipErrCode === UPLOAD_ERR_INI_SIZE || $zipErrCode === UPLOAD_ERR_FORM_SIZE) {
                    $error = 'Tệp .ZIP lớn hơn giới hạn upload_max_filesize của PHP hiện tại (' . ini_get('upload_max_filesize') . '). Hãy khởi động lại server bằng scripts/start_qc_station.sh (đã nâng lên 64M).';
                } elseif (!preg_match('/^[A-Za-z0-9._-]{1,40}$/', $prefixCode)) {
                    $error = 'Tiền tố mã sản phẩm chỉ gồm chữ, số, dấu (- _ .) và dài tối đa 40 ký tự.';
                } elseif ($confThreshold < 0.05 || $confThreshold > 0.99) {
                    $error = 'Ngưỡng tin cậy phải nằm trong khoảng 0.05 – 0.99.';
                } elseif (!$hasMultiFiles && !$hasZip) {
                    $error = 'Vui lòng chọn các tệp ảnh bề mặt hoặc tệp nén .ZIP chứa ảnh.';
                } else {
                    $candidateItems = [];
                    $tempExtractedFiles = [];
                    $maxUploadBytes = ((int)(getenv('MAX_UPLOAD_MB') ?: 10)) * 1024 * 1024;

                    if ($hasZip) {
                        $zipSize = (int)($_FILES['zip_archive']['size'] ?? 0);
                        if ($zipSize <= 0 || $zipSize > 50 * 1024 * 1024) {
                            $error = 'Gói nén .ZIP vượt quá giới hạn 50 MB.';
                        } elseif (class_exists('ZipArchive')) {
                            $za = new \ZipArchive();
                            if ($za->open($_FILES['zip_archive']['tmp_name']) === true) {
                                $totalUncompressed = 0;
                                for ($zi = 0; $zi < $za->numFiles && count($candidateItems) < 50; $zi++) {
                                    $stat = $za->statIndex($zi);
                                    if (!$stat) continue;
                                    $entryName = (string)$stat['name'];
                                    if (str_ends_with($entryName, '/') || str_contains($entryName, '..') || str_starts_with(basename($entryName), '.')) {
                                        continue;
                                    }
                                    $ext = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                                    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'bmp'], true)) {
                                        continue;
                                    }
                                    $uSize = (int)($stat['size'] ?? 0);
                                    if ($uSize <= 0 || $uSize > $maxUploadBytes || ($totalUncompressed + $uSize) > 80 * 1024 * 1024) {
                                        continue;
                                    }
                                    $stream = $za->getStream($entryName);
                                    if (!$stream) continue;
                                    $tmpExtracted = tempnam(sys_get_temp_dir(), 'qczip_');
                                    $bytes = stream_get_contents($stream, $maxUploadBytes + 1);
                                    fclose($stream);
                                    if ($bytes === false || strlen($bytes) > $maxUploadBytes) {
                                        @unlink($tmpExtracted);
                                        continue;
                                    }
                                    file_put_contents($tmpExtracted, $bytes);
                                    $totalUncompressed += strlen($bytes);
                                    $tempExtractedFiles[] = $tmpExtracted;
                                    $candidateItems[] = [
                                        'name'     => basename($entryName),
                                        'type'     => 'image/jpeg',
                                        'tmp_name' => $tmpExtracted,
                                        'error'    => UPLOAD_ERR_OK,
                                        'size'     => strlen($bytes),
                                    ];
                                }
                                $za->close();
                            } else {
                                $error = 'Không thể giải nén tệp .ZIP tải lên.';
                            }
                        } else {
                            // Fallback an toàn dùng Python3 zipfile stdlib khi máy chủ PHP chưa cài php-zip
                            $extractDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qczip_dir_' . bin2hex(random_bytes(6));
                            @mkdir($extractDir, 0700, true);
                            $pyHelper = realpath(__DIR__ . '/../../../scripts/extract_zip_safe.py');
                            $outLines = [];
                            $exitCode = 1;
                            if ($pyHelper && is_file($pyHelper)) {
                                $cmd = 'python3 ' . escapeshellarg($pyHelper) . ' ' . escapeshellarg((string)$_FILES['zip_archive']['tmp_name']) . ' ' . escapeshellarg($extractDir) . ' ' . (int)$maxUploadBytes . ' 2>&1';
                                @exec($cmd, $outLines, $exitCode);
                            }
                            if ($exitCode === 0 && is_dir($extractDir)) {
                                $extracted = scandir($extractDir) ?: [];
                                sort($extracted);
                                foreach ($extracted as $ef) {
                                    if ($ef === '.' || $ef === '..') continue;
                                    $fullEf = $extractDir . DIRECTORY_SEPARATOR . $ef;
                                    if (!is_file($fullEf)) continue;
                                    $tempExtractedFiles[] = $fullEf;
                                    $candidateItems[] = [
                                        'name'     => preg_replace('/^\d{2}_/', '', $ef) ?: $ef,
                                        'type'     => 'image/jpeg',
                                        'tmp_name' => $fullEf,
                                        'error'    => UPLOAD_ERR_OK,
                                        'size'     => (int)filesize($fullEf),
                                    ];
                                }
                                $tempExtractedFiles[] = $extractDir;
                            } else {
                                $error = 'Không thể giải nén tệp .ZIP (thiếu php-zip và python3).';
                            }
                        }
                    }

                    if ($error === null && $hasMultiFiles) {
                        $files = $_FILES['surface_images'];
                        $totalFiles = count($files['name']);
                        for ($i = 0; $i < $totalFiles; $i++) {
                            $candidateItems[] = [
                                'name'     => $files['name'][$i],
                                'type'     => $files['type'][$i],
                                'tmp_name' => $files['tmp_name'][$i],
                                'error'    => $files['error'][$i],
                                'size'     => $files['size'][$i],
                            ];
                        }
                    }

                    if ($error === null && count($candidateItems) > 50) {
                        $error = 'Chế độ tải ZIP đồng bộ hỗ trợ tối đa 50 ảnh/lượt (hãy dùng Hàng đợi Quét Đa ảnh trên giao diện để quét 100+ ảnh).';
                    }

                    $stationGateBatch = (new ShiftModel())->checkStationGate($batchNo ?: null);
                    $andonStopBatch = OcapService::findActiveAndonStop($batchNo ?: null);
                    if ($error === null && !$stationGateBatch['allowed']) {
                        $error = $stationGateBatch['reason'];
                    } elseif ($error === null && $andonStopBatch !== null) {
                        $error = "ANDON DỪNG CHUYỀN ({$andonStopBatch['alert_code']}): {$andonStopBatch['details']}";
                    }

                    if ($error === null) {
                        if ($batchNo !== '') {
                            $batchModel->ensureBatchExists($batchNo, [
                                'batch_name'        => $batchName,
                                'material_type'     => $materialType,
                                'target_quantity'   => max(20, count($candidateItems)),
                                'inspector_lead_id' => (int)$user['id'],
                            ]);
                        }

                        foreach ($candidateItems as $idx => $singleFile) {
                            $productCode = $prefixCode . '-' . date('His') . '-' . str_pad((string)($idx + 1), 3, '0', STR_PAD_LEFT);
                            $validation = SecurityHelper::validateUploadedImage($singleFile, $maxUploadBytes);

                            if (!$validation['valid']) {
                                $batchResults[] = [
                                    'filename'     => $singleFile['name'],
                                    'product_code' => $productCode,
                                    'status'       => 'SKIPPED',
                                    'id'           => null,
                                    'note'         => $validation['error'],
                                ];
                                continue;
                            }

                            $incomingSha = @hash_file('sha256', (string)$singleFile['tmp_name']) ?: '';
                            $dupBlock = OcapService::checkDuplicateSha256BeforeScan($incomingSha, $batchNo ?: null, (int)$user['id'], false);
                            if ($dupBlock !== null) {
                                $batchResults[] = [
                                    'filename'     => $singleFile['name'],
                                    'product_code' => $productCode,
                                    'status'       => 'BLOCKED_ANTI_BYPASS',
                                    'id'           => null,
                                    'note'         => $dupBlock['reason'],
                                ];
                                continue;
                            }

                            $storedRaw = \App\Services\EvidenceStorage::storeUploadedRaw($singleFile['tmp_name'], (string)$validation['ext'], 'batch');
                            if ($storedRaw === null) {
                                $batchResults[] = [
                                    'filename'     => $singleFile['name'],
                                    'product_code' => $productCode,
                                    'status'       => 'ERROR',
                                    'id'           => null,
                                    'note'         => 'Không thể lưu tệp ảnh vào kho bằng chứng.',
                                ];
                                continue;
                            }

                            $inspectionId = $this->productModel->create([
                                'product_code'     => $productCode,
                                'batch_no'         => $batchNo ?: null,
                                'shift_session_id' => $stationGateBatch['shift']['id'] ?? null,
                                'original_image'   => $storedRaw['ref'],
                                'raw_image_sha256' => $storedRaw['sha256'],
                                'operator_id'      => $user['id'],
                                'operator_note'    => 'Kiểm định hàng loạt từ file: ' . $singleFile['name'],
                            ]);

                            $this->historyModel->log(
                                $inspectionId,
                                'UPLOAD_IMAGE',
                                null,
                                'PENDING',
                                (int)$user['id'],
                                'Tải ảnh kiểm định hàng loạt [SHA-256: ' . substr($storedRaw['sha256'], 0, 12) . ']'
                            );

                            $outcome = $this->runAiAndPersist(
                                $inspectionId,
                                $storedRaw['abs_path'],
                                $productCode,
                                $confThreshold,
                                $enhanceContrast,
                                '',
                                (int)$user['id'],
                                'PENDING',
                                $tiledInference
                            );

                            $savedRow = $this->productModel->getById($inspectionId);
                            $savedDefects = !empty($savedRow['defect_details']) ? json_decode((string)$savedRow['defect_details'], true) : [];
                            $viNames = [];
                            if (is_array($savedDefects)) {
                                foreach ($savedDefects as $sd) {
                                    $viNames[] = DefectTranslator::toVietnamese((string)($sd['defect_type'] ?? ''));
                                }
                            }
                            $viNames = array_values(array_unique(array_filter($viNames)));
                            $defCntSaved = (int)($savedRow['defect_count'] ?? 0);
                            $summaryNote = $outcome['success']
                                ? ($defCntSaved > 0
                                    ? ('Phát hiện ' . $defCntSaved . ' lỗi: ' . implode(', ', $viNames))
                                    : 'Bề mặt đạt chuẩn (0 lỗi)')
                                : $outcome['error'];

                            $batchResults[] = [
                                'filename'        => $singleFile['name'],
                                'product_code'    => $productCode,
                                'status'          => $savedRow['final_status'] ?? 'PENDING',
                                'id'              => $inspectionId,
                                'original_image'  => $savedRow['original_image'] ?? null,
                                'result_image'    => $savedRow['result_image'] ?? null,
                                'defect_names_vi' => $viNames,
                                'note'            => $summaryNote,
                            ];
                        }

                        foreach ($tempExtractedFiles as $tf) {
                            @unlink($tf);
                        }
                        $prefillBatchNo = $batchNo;
                    }
                }
            }
        }

        require __DIR__ . '/../../templates/inspection/scan_batch.php';
    }

    /**
     * Chạy test lại AI hàng loạt cho tối đa 10 bản ghi (hỗ trợ cả PENDING hoặc test lại các mẫu đã quét)
     */
    public function bulkRetry(): void
    {
        $user = AuthController::requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            header('Location: index.php?page=inspection');
            exit;
        }

        $mode = (string)($_POST['retest_mode'] ?? 'pending');
        $filterStatus = trim((string)($_POST['filter_status'] ?? ''));
        $filterKeyword = trim((string)($_POST['filter_keyword'] ?? ''));

        if ($mode === 'recent') {
            $targetRows = $this->productModel->getAll($filterStatus !== '' ? $filterStatus : null, $filterKeyword, 1, 10);
        } else {
            $targetRows = $this->productModel->getAll('PENDING', '', 1, 10);
        }

        $registryModel = new ModelRegistryModel();
        $defaultThreshold = $registryModel->getActiveDefaultThreshold();

        $publicRoot = __DIR__ . '/../../public/';
        $storageDir = $publicRoot . 'storage';
        $resultsDir = $publicRoot . 'storage/results/';
        if (!is_dir($resultsDir)) {
            mkdir($resultsDir, 0755, true);
        }

        $retestedCount = 0;
        foreach ($targetRows as $row) {
            $imgPath = \App\Services\EvidenceStorage::resolvePhysicalPath((string)($row['raw_storage_ref'] ?? $row['original_image'] ?? ''));
            if ($imgPath === null) {
                continue;
            }
            $outcome = $this->runAiAndPersist(
                (int)$row['id'],
                $imgPath,
                (string)$row['product_code'],
                $defaultThreshold,
                false,
                '',
                (int)$user['id'],
                (string)($row['final_status'] ?? 'PENDING')
            );
            if ($outcome['success']) {
                $retestedCount++;
            }
        }

        $qs = 'page=inspection&retested=' . $retestedCount;
        if ($filterStatus !== '') {
            $qs .= '&status=' . urlencode($filterStatus);
        }
        if ($filterKeyword !== '') {
            $qs .= '&keyword=' . urlencode($filterKeyword);
        }
        header('Location: index.php?' . $qs);
        exit;
    }

    /**
     * Chạy test lại AI cho bất kỳ bản ghi kiểm định nào (cả mẫu đã quét OK/DEFECT lẫn mẫu PENDING)
     */
    public function retry(): void
    {
        $user = AuthController::requireAuth();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=inspection');
            exit;
        }

        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            die('Yêu cầu không hợp lệ (CSRF). Vui lòng quay lại và tải lại trang.');
        }

        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        $returnTo = (string)($_POST['return_to'] ?? 'detail');
        $inspection = $this->productModel->getById($id);

        if (!$inspection) {
            header('Location: index.php?page=inspection');
            exit;
        }

        $lockedShift = (new ShiftModel())->findLockedShiftForInspection($inspection);
        if ($lockedShift !== null) {
            $warn = "Hồ sơ thuộc ca {$lockedShift['shift_code']} ({$lockedShift['shift_date']}) đã Khóa sổ (Shift Lock) — không được chạy lại AI. Hãy lập Phiếu yêu cầu điều chỉnh (Amendment Request).";
            if ($returnTo === 'queue') {
                header('Location: index.php?page=inspection&warning=' . urlencode($warn));
                exit;
            }
            header("Location: index.php?page=inspection_detail&id={$id}&warning=" . urlencode($warn));
            exit;
        }

        $imageAbsPath = \App\Services\EvidenceStorage::resolvePhysicalPath((string)($inspection['raw_storage_ref'] ?? $inspection['original_image'] ?? ''));
        if ($imageAbsPath === null) {
            header("Location: index.php?page=inspection_detail&id={$id}&warning=" . urlencode('Đường dẫn tệp ảnh gốc không hợp lệ.'));
            exit;
        }

        $resultsDir = '';

        $registryModel = new ModelRegistryModel();
        $defaultThreshold = $registryModel->getActiveDefaultThreshold();

        $confThreshold = isset($_POST['confidence_threshold']) && is_numeric($_POST['confidence_threshold'])
            ? (float)$_POST['confidence_threshold']
            : $defaultThreshold;
        $confThreshold = max(0.05, min(0.99, $confThreshold));
        $enhanceContrast = isset($_POST['enhance_contrast']);
        $tiledInference = isset($_POST['tiled_inference']);
        $useTta = isset($_POST['use_tta']);
        $ensemble = isset($_POST['ensemble']);
        $previousStatus = $inspection['final_status'] ?? 'PENDING';

        $outcome = $this->runAiAndPersist(
            $id,
            $imageAbsPath,
            $inspection['product_code'],
            $confThreshold,
            $enhanceContrast,
            $resultsDir,
            (int)$user['id'],
            $previousStatus,
            $tiledInference,
            $useTta,
            $ensemble
        );

        if ($returnTo === 'queue') {
            $qs = 'page=inspection&retested=' . ($outcome['success'] ? '1' : '0') . '&retest_code=' . urlencode((string)$inspection['product_code']);
            if (!empty($_POST['filter_status'])) {
                $qs .= '&status=' . urlencode((string)$_POST['filter_status']);
            }
            if (!empty($_POST['filter_keyword'])) {
                $qs .= '&keyword=' . urlencode((string)$_POST['filter_keyword']);
            }
            if (!$outcome['success']) {
                $qs .= '&warning=' . urlencode((string)$outcome['error']);
            }
            header('Location: index.php?' . $qs);
            exit;
        }

        if ($outcome['success']) {
            header("Location: index.php?page=inspection_detail&id={$id}&status=retry_success");
            exit;
        }

        header("Location: index.php?page=inspection_detail&id={$id}&warning=" . urlencode($outcome['error']));
        exit;
    }

    /**
     * Hàm dùng chung gọi Python AI và cập nhật đúng bản ghi vào MySQL
     */
    private function runAiAndPersist(
        int $inspectionId,
        string $imageAbsPath,
        string $productCode,
        ?float $confThreshold,
        bool $enhanceContrast,
        string $resultsDir,
        ?int $triggeredByUserId = null,
        string $previousStatus = 'PENDING',
        bool $tiledInference = false,
        bool $useTta = false,
        bool $ensemble = false
    ): array {
        $aiResult = $this->aiClient->inspectImage(
            $imageAbsPath,
            $productCode,
            $confThreshold,
            $enhanceContrast,
            $tiledInference,
            $useTta,
            $ensemble
        );

        if ($aiResult['success'] && isset($aiResult['data'])) {
            $data = $aiResult['data'];
            $aiStatus = $data['status'] ?? 'OK';
            $defectCount = (int)($data['defect_count'] ?? 0);
            $maxConf = isset($data['max_confidence']) ? (float)$data['max_confidence'] : 0.0;
            $modelVersion = $data['model_version'] ?? null;
            $processingTimeMs = isset($data['processing_time_ms']) ? (float)$data['processing_time_ms'] : null;
            $defectsList = is_array($data['defects'] ?? null) ? $data['defects'] : [];
            $viSummaryNames = [];
            foreach ($defectsList as &$dItem) {
                $code = (string)($dItem['defect_type'] ?? 'unknown');
                $viLabel = DefectTranslator::toVietnamese($code);
                $dItem['defect_type_vi'] = $viLabel;
                $viSummaryNames[] = $viLabel;
            }
            unset($dItem);
            $defectDetails = json_encode($defectsList, JSON_UNESCAPED_UNICODE);

            $relativeResultPath = null;
            if (!empty($data['annotated_image_base64'])) {
                $decodedBytes = SecurityHelper::decodeValidatedImageBase64((string)$data['annotated_image_base64']);
                if ($decodedBytes !== null) {
                    $annStored = \App\Services\EvidenceStorage::storeAnnotatedBytes($decodedBytes, 'jpg');
                    $relativeResultPath = $annStored ? $annStored['ref'] : null;
                }
            }

            $this->productModel->updateAiResult(
                $inspectionId,
                $aiStatus,
                $aiStatus,
                $defectCount,
                $maxConf,
                $defectDetails,
                $relativeResultPath,
                $modelVersion,
                $processingTimeMs,
                $defectsList
            );

            $currentRow = $this->productModel->getById($inspectionId);
            $qmsEval = \App\Services\StandardEvaluator::evaluateAndApply(
                $inspectionId,
                $productCode,
                $currentRow['batch_no'] ?? null,
                true,
                $aiStatus,
                $defectsList,
                $maxConf,
                $imageAbsPath,
                $triggeredByUserId
            );

            $ocapTriggered = OcapService::evaluateAfterInspection(
                $inspectionId,
                $currentRow['batch_no'] ?? null,
                $currentRow['raw_image_sha256'] ?? null
            );

            $actionName = $triggeredByUserId ? 'AI_RETRY_SUCCESS' : 'AI_INFERRED';
            $viListText = !empty($viSummaryNames) ? (' [' . implode(', ', array_unique($viSummaryNames)) . ']') : '';
            $ocapSuffix = !empty($ocapTriggered) ? (' · OCAP Triggered: ' . implode(',', $ocapTriggered)) : '';
            $this->historyModel->log(
                $inspectionId,
                $actionName,
                $previousStatus,
                $aiStatus,
                $triggeredByUserId,
                "AI ({$modelVersion}) phân loại: {$aiStatus} (Phát hiện {$defectCount} khuyết tật{$viListText}, max conf: {$maxConf}) · QMS Verdict: {$qmsEval['verdict']}{$ocapSuffix}"
            );

            return ['success' => true, 'error' => null];
        }

        $errorMsg = $aiResult['error'] ?? 'Lỗi không xác định từ máy chủ AI';
        $currentRow = $this->productModel->getById($inspectionId);
        \App\Services\StandardEvaluator::evaluateAndApply(
            $inspectionId,
            $productCode,
            $currentRow['batch_no'] ?? null,
            false,
            'ERROR',
            [],
            0.0,
            $imageAbsPath,
            $triggeredByUserId
        );
        $actionName = $triggeredByUserId ? 'AI_RETRY_FAILED' : 'AI_CALL_FAILED';
        $this->historyModel->log($inspectionId, $actionName, $previousStatus, $previousStatus, $triggeredByUserId, $errorMsg . ' [Fallback MANUAL_ONLY / AI_BYPASSED]');

        return ['success' => false, 'error' => $errorMsg];
    }

    /**
     * Chi tiết sản phẩm, so sánh ảnh & chỉnh sửa nhãn kiểm định thủ công
     */
    public function detail(): void
    {
        $user = AuthController::requireAuth();
        $id = (int)($_GET['id'] ?? 0);
        $inspection = $this->productModel->getById($id);

        if (!$inspection) {
            die('Không tìm thấy bản ghi kiểm định sản phẩm.');
        }

        $message = null;
        $overrideError = null;
        $shiftModel = new ShiftModel();
        $lockedShift = $shiftModel->findLockedShiftForInspection($inspection);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $overrideError = 'Phiên làm việc không hợp lệ (CSRF). Vui lòng tải lại trang trước khi lưu.';
            } elseif (isset($_POST['create_shift_amendment'])) {
                if ($lockedShift === null) {
                    $overrideError = 'Ca sản xuất của hồ sơ này chưa khóa sổ, bạn có thể cập nhật trực tiếp.';
                } else {
                    $propSt = (string)($_POST['proposed_status'] ?? 'DEFECT');
                    $amReason = mb_substr(trim((string)($_POST['amendment_reason'] ?? '')), 0, 2000);
                    if (!in_array($propSt, ['OK', 'DEFECT'], true) || $amReason === '') {
                        $overrideError = 'Vui lòng chọn kết luận đề xuất và nhập rõ lý do yêu cầu điều chỉnh sau khóa ca.';
                    } else {
                        $amId = $shiftModel->createAmendment((int)$lockedShift['id'], $id, $propSt, $amReason, (int)$user['id']);
                        $this->historyModel->log($id, 'SHIFT_AMENDMENT_REQUESTED', $inspection['final_status'], $propSt, (int)$user['id'], "Lập phiếu điều chỉnh sau khóa ca #AMEND-{$amId}: {$amReason}");
                        SecurityHelper::logSecurityEvent('SHIFT_AMENDMENT_REQUESTED', "amendment_id={$amId} inspection_id={$id}");
                        $message = "Đã gửi Phiếu yêu cầu điều chỉnh #AMEND-{$amId} tới QA Manager phê duyệt!";
                    }
                }
            } elseif ($lockedShift !== null && (isset($_POST['toggle_fp_defect_id']) || isset($_POST['manual_defect_code']) || isset($_POST['override_status']))) {
                $overrideError = "Hồ sơ thuộc phiên ca {$lockedShift['shift_code']} ({$lockedShift['shift_date']}) đã Khóa sổ (Shift Lock) — mọi chỉnh sửa trực tiếp bị đóng băng. Vui lòng gửi Phiếu yêu cầu điều chỉnh (Amendment Request) cho QA Manager.";
            } elseif (isset($_POST['toggle_fp_defect_id'])) {
                $defectId = (int)$_POST['toggle_fp_defect_id'];
                $newFpState = ((int)($_POST['new_fp_state'] ?? 0)) === 1;
                if ($this->productModel->toggleDefectFalsePositive($defectId, $id, $newFpState)) {
                    $this->historyModel->log(
                        $id,
                        'MARK_FALSE_POSITIVE',
                        null,
                        null,
                        (int)$user['id'],
                        ($newFpState ? 'Đánh dấu' : 'Bỏ đánh dấu') . " vùng lỗi #{$defectId} là dương tính giả"
                    );
                    $message = "Đã cập nhật trạng thái dương tính giả cho vùng lỗi #{$defectId}.";
                }
            } elseif (isset($_POST['manual_defect_code'])) {
                $defectCode = trim((string)$_POST['manual_defect_code']);
                $x1 = max(0, (int)($_POST['bbox_x1'] ?? 0));
                $y1 = max(0, (int)($_POST['bbox_y1'] ?? 0));
                $x2 = max(0, (int)($_POST['bbox_x2'] ?? 0));
                $y2 = max(0, (int)($_POST['bbox_y2'] ?? 0));
                $area = max(0, ($x2 - $x1) * ($y2 - $y1));

                if ($defectCode === '' || !preg_match('/^[a-zA-Z0-9_-]{2,40}$/', $defectCode) || $area <= 0) {
                    $overrideError = 'Vui lòng khoanh vùng hợp lệ trên ảnh và chọn loại khuyết tật hợp lệ.';
                } else {
                    $pdo = \App\Config\Database::getConnection();
                    $stmt = $pdo->prepare(
                        'INSERT INTO inspection_defects (inspection_id, defect_code, confidence, bbox_x1, bbox_y1, bbox_x2, bbox_y2, area_px, is_false_positive)
                         VALUES (:insp_id, :code, 1.0, :x1, :y1, :x2, :y2, :area, 0)'
                    );
                    $stmt->execute([
                        ':insp_id' => $id,
                        ':code'    => $defectCode,
                        ':x1'      => $x1,
                        ':y1'      => $y1,
                        ':x2'      => $x2,
                        ':y2'      => $y2,
                        ':area'    => $area,
                    ]);
                    $pdo->prepare("UPDATE inspections SET defect_count = defect_count + 1, final_status = 'DEFECT' WHERE id = :id")
                        ->execute([':id' => $id]);

                    $this->historyModel->log(
                        $id,
                        'MANUAL_BBOX',
                        $inspection['final_status'],
                        'DEFECT',
                        (int)$user['id'],
                        "Khoanh vùng thủ công lỗi {$defectCode} [{$x1}, {$y1}, {$x2}, {$y2}]"
                    );
                    $message = "Đã thêm vùng lỗi thủ công ({$defectCode}) vào hồ sơ #{$id}.";
                    $inspection = $this->productModel->getById($id);
                }
            } elseif (isset($_POST['override_status'])) {
                $newStatus = $_POST['override_status'];
                $reason = mb_substr(trim($_POST['override_reason'] ?? ''), 0, 1000);

                if (!in_array($user['role'] ?? '', ['qc_operator', 'qc_lead', 'qa_manager', 'admin'], true)) {
                    $overrideError = 'Tài khoản của bạn không có quyền chỉnh sửa nhãn kiểm định.';
                } elseif (!in_array($newStatus, ['OK', 'DEFECT'], true)) {
                    $overrideError = 'Trạng thái chọn không hợp lệ (chỉ chấp nhận OK hoặc DEFECT).';
                } elseif ($reason === '') {
                    $overrideError = 'Vui lòng nhập lý do chỉnh sửa nhãn để lưu vào lịch sử kiểm toán.';
                } else {
                    $prevStatus = $inspection['final_status'];
                    $this->productModel->updateFinalStatus($id, $newStatus, (int)$user['id'], $reason);
                    $verdictAfter = (!empty($inspection['rework_of_inspection_id']) && $newStatus === 'OK')
                        ? 'PASS_AFTER_REWORK'
                        : 'MANUAL_OVERRIDE';
                    $this->productModel->updateQmsEvaluation(
                        $id,
                        $verdictAfter,
                        !empty($inspection['applied_standard_id']) ? (int)$inspection['applied_standard_id'] : null,
                        "QC Review ({$user['username']}): {$reason}",
                        !empty($inspection['ai_bypassed'])
                    );
                    if ($verdictAfter === 'PASS_AFTER_REWORK') {
                        try {
                            \App\Config\Database::getConnection()->prepare("
                                UPDATE nonconformances
                                SET rework_inspection_id = :rw_id,
                                    status = CASE WHEN status IN ('OPEN','UNDER_REVIEW','CONTAINED','CORRECTIVE_ACTION') THEN 'VERIFICATION' ELSE status END,
                                    updated_at = NOW()
                                WHERE inspection_id = :orig_id OR id = :ncr_id
                            ")->execute([
                                ':rw_id'   => $id,
                                ':orig_id' => (int)$inspection['rework_of_inspection_id'],
                                ':ncr_id'  => (int)($inspection['ncr_id'] ?? 0),
                            ]);
                        } catch (\Throwable $e) {
                        }
                    }
                    $this->historyModel->log($id, 'LABEL_OVERRIDE', $prevStatus, $newStatus, (int)$user['id'], $reason);
                    SecurityHelper::logSecurityEvent('LABEL_OVERRIDE', "inspection_id={$id} {$prevStatus}->{$newStatus}");

                    $rubberStamped = false;
                    if ($newStatus === 'OK') {
                        $rubberStamped = OcapService::checkRubberStampOverride((int)$user['id'], $id, $inspection['batch_no'] ?? null);
                    }

                    $message = "Đã cập nhật trạng thái kiểm định sang: {$newStatus}"
                        . ($rubberStamped ? ' — [CẢNH BÁO ANTI-BYPASS: Phát hiện tốc độ duyệt OK hàng loạt bất thường (Rubber-Stamping), đã ghi nhận cảnh báo vào sổ OCAP!]' : '');
                    $inspection = $this->productModel->getById($id);
                }
            }
        }

        $history = $this->historyModel->getByInspectionId($id);
        $normalizedDefects = $this->productModel->getNormalizedDefects($id);
        $defects = !empty($inspection['defect_details']) ? json_decode($inspection['defect_details'], true) : [];
        $diagnostics = $this->computeInspectionDiagnostics($inspection, $normalizedDefects, is_array($defects) ? $defects : []);
        $evidenceIntegrity = \App\Services\EvidenceStorage::verifyIntegrity($inspection);
        $appliedStandard = (new \App\Models\StandardModel())->resolveActiveStandard(
            (string)$inspection['product_code'],
            !empty($inspection['batch_no']) ? (string)$inspection['batch_no'] : null
        );
        $registryModel = new ModelRegistryModel();
        $defaultThreshold = (string)$registryModel->getActiveDefaultThreshold();
        $ncrOpenUrl = 'index.php?page=ncr&inspection_id=' . (int)$inspection['id'];
        $shiftAmendments = $shiftModel->getAmendmentsForInspection($id);

        require __DIR__ . '/../../templates/inspection/inspection_review.php';
    }

    /**
     * Tính toán chỉ số mức độ nghiêm trọng (% diện tích lỗi, khuyến nghị PASS/REWORK/SCRAP) & chất lượng ảnh
     */
    private function computeInspectionDiagnostics(array $inspection, array $normalizedDefects, array $rawDefects): array
    {
        $imgPath = \App\Services\EvidenceStorage::resolvePhysicalPath((string)($inspection['raw_storage_ref'] ?? $inspection['original_image'] ?? ''));

        $w = 640;
        $h = 640;
        $meanBrightness = null;
        $contrastStd = null;
        $lightingStatus = 'NORMAL';

        if ($imgPath !== null) {
            $info = @getimagesize($imgPath);
            if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
                $w = (int)$info[0];
                $h = (int)$info[1];
            }
            if (function_exists('imagecreatefromstring')) {
                $rawBytes = @file_get_contents($imgPath);
                $im = $rawBytes ? @imagecreatefromstring($rawBytes) : false;
                if ($im !== false) {
                    $sampleW = 48;
                    $sampleH = 48;
                    $thumb = imagecreatetruecolor($sampleW, $sampleH);
                    imagecopyresampled($thumb, $im, 0, 0, 0, 0, $sampleW, $sampleH, imagesx($im), imagesy($im));
                    $vals = [];
                    for ($yy = 0; $yy < $sampleH; $yy++) {
                        for ($xx = 0; $xx < $sampleW; $xx++) {
                            $rgb = imagecolorat($thumb, $xx, $yy);
                            $r = ($rgb >> 16) & 0xFF;
                            $g = ($rgb >> 8) & 0xFF;
                            $b = $rgb & 0xFF;
                            $vals[] = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                        }
                    }
                    imagedestroy($thumb);
                    imagedestroy($im);
                    $n = count($vals);
                    if ($n > 0) {
                        $mean = array_sum($vals) / $n;
                        $var = 0.0;
                        foreach ($vals as $v) {
                            $var += ($v - $mean) * ($v - $mean);
                        }
                        $std = sqrt($var / $n);
                        $meanBrightness = round($mean, 1);
                        $contrastStd = round($std, 1);
                        if ($mean < 60.0) {
                            $lightingStatus = 'UNDEREXPOSED';
                        } elseif ($mean > 220.0) {
                            $lightingStatus = 'OVEREXPOSED';
                        } elseif ($std > 3.0 && $std < 24.0) {
                            $lightingStatus = 'LOW_CONTRAST';
                        }
                    }
                }
            }
        }

        $totalArea = max(1, $w * $h);
        $defectArea = 0;
        $activeCount = 0;

        if (!empty($normalizedDefects)) {
            foreach ($normalizedDefects as $nd) {
                if (!empty($nd['is_false_positive'])) {
                    continue;
                }
                $activeCount++;
                $bx = max(0, (int)($nd['bbox_x2'] ?? 0) - (int)($nd['bbox_x1'] ?? 0));
                $by = max(0, (int)($nd['bbox_y2'] ?? 0) - (int)($nd['bbox_y1'] ?? 0));
                $defectArea += ($bx * $by) > 0 ? ($bx * $by) : max(0, (int)($nd['area_px'] ?? 0));
            }
        } elseif (!empty($rawDefects)) {
            foreach ($rawDefects as $d) {
                $activeCount++;
                $box = $d['box'] ?? [];
                $bx = max(0, (int)($box['x2'] ?? 0) - (int)($box['x1'] ?? 0));
                $by = max(0, (int)($box['y2'] ?? 0) - (int)($box['y1'] ?? 0));
                $defectArea += $bx * $by;
            }
        }

        if (($inspection['final_status'] ?? '') === 'OK') {
            $activeCount = 0;
            $defectArea = 0;
        }

        $coveragePct = round(min(100.0, ($defectArea / $totalArea) * 100.0), 2);
        if ($activeCount === 0 && ($inspection['final_status'] ?? '') !== 'DEFECT') {
            $grade = 'NONE';
            $action = 'PASS';
        } elseif ($coveragePct >= 15.0 || $activeCount >= 4) {
            $grade = 'CRITICAL';
            $action = 'SCRAP';
        } elseif ($coveragePct >= 5.0 || $activeCount >= 2) {
            $grade = 'HIGH';
            $action = 'SCRAP';
        } elseif ($coveragePct >= 1.5) {
            $grade = 'MEDIUM';
            $action = 'REWORK';
        } else {
            $grade = 'LOW';
            $action = 'REWORK';
        }

        return [
            'width'               => $w,
            'height'              => $h,
            'active_defect_count' => $activeCount,
            'coverage_pct'        => $coveragePct,
            'severity_grade'      => $grade,
            'recommended_action'  => $action,
            'mean_brightness'     => $meanBrightness,
            'contrast_std'        => $contrastStd,
            'lighting_status'     => $lightingStatus,
        ];
    }
}
