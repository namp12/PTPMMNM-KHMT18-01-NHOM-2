<?php

namespace App\Controllers;

use App\Models\ProductModel;
use App\Models\HistoryModel;
use App\Models\BatchModel;
use App\Models\ModelRegistryModel;
use App\Services\DefectTranslator;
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

        $uniqueName = 'cam_' . date('Ymd_His') . '_' . bin2hex(random_bytes(12)) . '.' . $uploadValidation['ext'];
        $uploadDir = __DIR__ . '/../../public/storage/uploads/';
        $resultsDir = __DIR__ . '/../../public/storage/results/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        if (!is_dir($resultsDir)) mkdir($resultsDir, 0755, true);

        $targetUploadPath = $uploadDir . $uniqueName;
        if (!move_uploaded_file($_FILES['surface_image']['tmp_name'], $targetUploadPath)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Không thể lưu ảnh chụp camera.']);
            exit;
        }

        $inspectionId = $this->productModel->create([
            'product_code'   => $productCode,
            'batch_no'       => $batchNo ?: null,
            'original_image' => 'storage/uploads/' . $uniqueName,
            'operator_id'    => $user['id'],
            'operator_note'  => 'Chụp trực tiếp từ Camera QC',
        ]);

        $this->historyModel->log($inspectionId, 'UPLOAD_IMAGE', null, 'PENDING', (int)$user['id'], 'Chụp ảnh trực tiếp từ Camera QC');

        $outcome = $this->runAiAndPersist(
            $inspectionId,
            $targetUploadPath,
            $productCode,
            $confThreshold,
            $enhanceContrast,
            $resultsDir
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
        $oldInput = [
            'product_code'         => '',
            'batch_no'             => '',
            'confidence_threshold' => $defaultThreshold,
            'operator_note'        => '',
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
                    $safeExt = $uploadValidation['ext'];
                    $uniqueName = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(16)) . '.' . $safeExt;
                    $uploadDir = __DIR__ . '/../../public/storage/uploads/';
                    $resultsDir = __DIR__ . '/../../public/storage/results/';

                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    if (!is_dir($resultsDir)) mkdir($resultsDir, 0755, true);

                    $targetUploadPath = $uploadDir . $uniqueName;

                    if (move_uploaded_file($file['tmp_name'], $targetUploadPath)) {
                        $relativePath = 'storage/uploads/' . $uniqueName;

                        // Tránh tạo bản ghi trùng nếu mã sản phẩm này đang ở trạng thái Chưa chấm (PENDING)
                        $existingPending = $this->productModel->findPendingByProductCode($productCode);
                        if ($existingPending) {
                            $inspectionId = (int)$existingPending['id'];
                            $this->productModel->updatePendingSubmission(
                                $inspectionId,
                                $batchNo ?: $existingPending['batch_no'],
                                $relativePath,
                                (int)$user['id'],
                                $operatorNote ?: $existingPending['operator_note']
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
                                'product_code'   => $productCode,
                                'batch_no'       => $batchNo,
                                'original_image' => $relativePath,
                                'operator_id'    => $user['id'],
                                'operator_note'  => $operatorNote
                            ]);

                            $this->historyModel->log(
                                $inspectionId,
                                'UPLOAD_IMAGE',
                                null,
                                'PENDING',
                                (int)$user['id'],
                                'Tải ảnh bề mặt lên hệ thống kiểm tra'
                            );
                        }

                        // Gọi API sang dịch vụ Python AI và lưu kết quả vào đúng $inspectionId
                        $outcome = $this->runAiAndPersist(
                            $inspectionId,
                            $targetUploadPath,
                            $productCode,
                            $confThreshold,
                            $enhanceContrast,
                            $resultsDir,
                            null,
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

        $batchModel = new BatchModel();
        $activeBatches = $batchModel->getActiveBatchCodes();

        require __DIR__ . '/../../templates/inspection/scan_single.php';
    }

    /**
     * Kiểm định hàng loạt nhiều ảnh cùng lúc (tối đa 10 ảnh/lần)
     */
    public function batchCreate(): void
    {
        $user = AuthController::requireAuth();
        $batchModel = new BatchModel();
        $activeBatches = $batchModel->getActiveBatchCodes();
        $registryModel = new ModelRegistryModel();
        $defaultThreshold = (string)$registryModel->getActiveDefaultThreshold();
        $error = null;
        $batchResults = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.';
            } else {
                $prefixCode = trim($_POST['code_prefix'] ?? 'PROD');
                $batchNo = trim($_POST['batch_no'] ?? '');
                $rawThreshold = trim($_POST['confidence_threshold'] ?? '0.45');
                $confThreshold = is_numeric($rawThreshold) ? (float)$rawThreshold : 0.45;
                $enhanceContrast = isset($_POST['enhance_contrast']);

                if (!preg_match('/^[A-Za-z0-9._-]{1,40}$/', $prefixCode)) {
                    $error = 'Tiền tố mã sản phẩm chỉ gồm chữ, số, dấu (- _ .) và dài tối đa 40 ký tự.';
                } elseif ($confThreshold < 0.05 || $confThreshold > 0.99) {
                    $error = 'Ngưỡng tin cậy phải nằm trong khoảng 0.05 – 0.99.';
                } elseif (empty($_FILES['surface_images']['name'][0])) {
                    $error = 'Vui lòng chọn ít nhất 1 tệp ảnh bề mặt.';
                } else {
                    $files = $_FILES['surface_images'];
                    $totalFiles = count($files['name']);
                    if ($totalFiles > 10) {
                        $error = 'Mỗi lượt chỉ cho phép kiểm định tối đa 10 ảnh để tránh quá tải máy chủ.';
                    } else {
                        $uploadDir = __DIR__ . '/../../public/storage/uploads/';
                        $resultsDir = __DIR__ . '/../../public/storage/results/';
                        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                        if (!is_dir($resultsDir)) mkdir($resultsDir, 0755, true);
                        $maxUploadBytes = ((int)(getenv('MAX_UPLOAD_MB') ?: 10)) * 1024 * 1024;

                        for ($i = 0; $i < $totalFiles; $i++) {
                            $singleFile = [
                                'name'     => $files['name'][$i],
                                'type'     => $files['type'][$i],
                                'tmp_name' => $files['tmp_name'][$i],
                                'error'    => $files['error'][$i],
                                'size'     => $files['size'][$i],
                            ];
                            $productCode = $prefixCode . '-' . date('His') . '-' . str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT);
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

                            $uniqueName = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(16)) . '.' . $validation['ext'];
                            $targetUploadPath = $uploadDir . $uniqueName;
                            if (!move_uploaded_file($singleFile['tmp_name'], $targetUploadPath)) {
                                $batchResults[] = [
                                    'filename'     => $singleFile['name'],
                                    'product_code' => $productCode,
                                    'status'       => 'ERROR',
                                    'id'           => null,
                                    'note'         => 'Không thể lưu tệp ảnh vào storage.',
                                ];
                                continue;
                            }

                            $inspectionId = $this->productModel->create([
                                'product_code'   => $productCode,
                                'batch_no'       => $batchNo ?: null,
                                'original_image' => 'storage/uploads/' . $uniqueName,
                                'operator_id'    => $user['id'],
                                'operator_note'  => 'Kiểm định hàng loạt từ file: ' . $singleFile['name'],
                            ]);

                            $this->historyModel->log(
                                $inspectionId,
                                'UPLOAD_IMAGE',
                                null,
                                'PENDING',
                                (int)$user['id'],
                                'Tải ảnh kiểm định hàng loạt'
                            );

                            $outcome = $this->runAiAndPersist(
                                $inspectionId,
                                $targetUploadPath,
                                $productCode,
                                $confThreshold,
                                $enhanceContrast,
                                $resultsDir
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
                                'defect_names_vi' => $viNames,
                                'note'            => $summaryNote,
                            ];
                        }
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
            $relStorage = preg_replace('#^storage/#', '', ltrim((string)($row['original_image'] ?? ''), '/')) ?? '';
            $imgPath = SecurityHelper::resolvePathWithin($storageDir, $relStorage);
            if ($imgPath === null) {
                continue;
            }
            $outcome = $this->runAiAndPersist(
                (int)$row['id'],
                $imgPath,
                (string)$row['product_code'],
                $defaultThreshold,
                false,
                $resultsDir,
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

        $relStorage = preg_replace('#^storage/#', '', ltrim((string)($inspection['original_image'] ?? ''), '/')) ?? '';
        $imageAbsPath = SecurityHelper::resolvePathWithin(__DIR__ . '/../../public/storage', $relStorage);
        if ($imageAbsPath === null) {
            header("Location: index.php?page=inspection_detail&id={$id}&warning=" . urlencode('Đường dẫn tệp ảnh gốc không hợp lệ.'));
            exit;
        }

        $resultsDir = __DIR__ . '/../../public/storage/results/';
        if (!is_dir($resultsDir)) mkdir($resultsDir, 0755, true);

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
                    $resultFileName = 'res_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.jpg';
                    $resultFilePath = $resultsDir . $resultFileName;
                    file_put_contents($resultFilePath, $decodedBytes);
                    $relativeResultPath = 'storage/results/' . $resultFileName;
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

            $actionName = $triggeredByUserId ? 'AI_RETRY_SUCCESS' : 'AI_INFERRED';
            $viListText = !empty($viSummaryNames) ? (' [' . implode(', ', array_unique($viSummaryNames)) . ']') : '';
            $this->historyModel->log(
                $inspectionId,
                $actionName,
                $previousStatus,
                $aiStatus,
                $triggeredByUserId,
                "AI ({$modelVersion}) phân loại: {$aiStatus} (Phát hiện {$defectCount} khuyết tật{$viListText}, max conf: {$maxConf})"
            );

            return ['success' => true, 'error' => null];
        }

        $errorMsg = $aiResult['error'] ?? 'Lỗi không xác định từ máy chủ AI';
        $actionName = $triggeredByUserId ? 'AI_RETRY_FAILED' : 'AI_CALL_FAILED';
        $this->historyModel->log($inspectionId, $actionName, $previousStatus, $previousStatus, $triggeredByUserId, $errorMsg);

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

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $overrideError = 'Phiên làm việc không hợp lệ (CSRF). Vui lòng tải lại trang trước khi lưu.';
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
                    $pdo->prepare("UPDATE product_inspections SET defect_count = defect_count + 1, final_status = 'DEFECT' WHERE id = :id")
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

                if (!in_array($user['role'] ?? '', ['qc_operator', 'qc_lead', 'admin'], true)) {
                    $overrideError = 'Tài khoản của bạn không có quyền chỉnh sửa nhãn kiểm định.';
                } elseif (!in_array($newStatus, ['OK', 'DEFECT'], true)) {
                    $overrideError = 'Trạng thái chọn không hợp lệ (chỉ chấp nhận OK hoặc DEFECT).';
                } elseif ($reason === '') {
                    $overrideError = 'Vui lòng nhập lý do chỉnh sửa nhãn để lưu vào lịch sử kiểm toán.';
                } else {
                    $prevStatus = $inspection['final_status'];
                    $this->productModel->updateFinalStatus($id, $newStatus, (int)$user['id'], $reason);
                    $this->historyModel->log($id, 'LABEL_OVERRIDE', $prevStatus, $newStatus, (int)$user['id'], $reason);
                    SecurityHelper::logSecurityEvent('LABEL_OVERRIDE', "inspection_id={$id} {$prevStatus}->{$newStatus}");

                    $message = "Đã cập nhật trạng thái kiểm định sang: {$newStatus}";
                    $inspection = $this->productModel->getById($id);
                }
            }
        }

        $history = $this->historyModel->getByInspectionId($id);
        $normalizedDefects = $this->productModel->getNormalizedDefects($id);
        $defects = !empty($inspection['defect_details']) ? json_decode($inspection['defect_details'], true) : [];
        $diagnostics = $this->computeInspectionDiagnostics($inspection, $normalizedDefects, is_array($defects) ? $defects : []);
        $registryModel = new ModelRegistryModel();
        $defaultThreshold = (string)$registryModel->getActiveDefaultThreshold();
        $ncrOpenUrl = 'index.php?page=ncr&inspection_id=' . (int)$inspection['id'];

        require __DIR__ . '/../../templates/inspection/inspection_review.php';
    }

    /**
     * Tính toán chỉ số mức độ nghiêm trọng (% diện tích lỗi, khuyến nghị PASS/REWORK/SCRAP) & chất lượng ảnh
     */
    private function computeInspectionDiagnostics(array $inspection, array $normalizedDefects, array $rawDefects): array
    {
        $publicRoot = __DIR__ . '/../../public/';
        $relStorage = preg_replace('#^storage/#', '', ltrim((string)($inspection['original_image'] ?? ''), '/')) ?? '';
        $imgPath = SecurityHelper::resolvePathWithin($publicRoot . 'storage', $relStorage);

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
