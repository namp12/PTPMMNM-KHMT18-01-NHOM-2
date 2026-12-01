<?php

namespace App\Controllers;

use App\Models\ProductModel;
use App\Models\HistoryModel;
use App\Services\PythonAiClient;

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
        $recentInspections = $this->productModel->getAll(null, null, 1, 5);

        require __DIR__ . '/../../templates/inspection/dashboard.php';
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

        require __DIR__ . '/../../templates/inspection/index.php';
    }

    /**
     * Form tải ảnh bề mặt & thực hiện gọi suy luận AI
     */
    public function create(): void
    {
        $user = AuthController::requireAuth();
        $error = null;
        $fieldErrors = [];
        $oldInput = [
            'product_code'         => '',
            'batch_no'             => '',
            'confidence_threshold' => '0.45',
            'operator_note'        => '',
            'enhance_contrast'     => false,
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $productCode = trim($_POST['product_code'] ?? '');
            $batchNo = trim($_POST['batch_no'] ?? '');
            $operatorNote = trim($_POST['operator_note'] ?? '');
            $rawThreshold = trim($_POST['confidence_threshold'] ?? '0.45');
            $confThreshold = is_numeric($rawThreshold) ? (float)$rawThreshold : -1;
            $enhanceContrast = isset($_POST['enhance_contrast']);

            $oldInput = [
                'product_code'         => $productCode,
                'batch_no'             => $batchNo,
                'confidence_threshold' => $rawThreshold,
                'operator_note'        => $operatorNote,
                'enhance_contrast'     => $enhanceContrast,
            ];

            if ($productCode === '') {
                $fieldErrors['product_code'] = 'Trường Mã sản phẩm (product_code) không được để trống.';
            }

            if ($confThreshold < 0.05 || $confThreshold > 0.99) {
                $fieldErrors['confidence_threshold'] = 'Ngưỡng tin cậy (confidence_threshold) phải nằm trong khoảng 0.05 - 0.99.';
            }

            if (!isset($_FILES['surface_image']) || $_FILES['surface_image']['error'] !== UPLOAD_ERR_OK) {
                $fieldErrors['surface_image'] = 'Vui lòng chọn tệp ảnh bề mặt hợp lệ (surface_image).';
            } else {
                $allowedExts = ['jpg', 'jpeg', 'png', 'bmp'];
                $ext = strtolower(pathinfo($_FILES['surface_image']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowedExts, true)) {
                    $fieldErrors['surface_image'] = 'Chỉ chấp nhận tệp ảnh JPG, JPEG, PNG hoặc BMP.';
                }
            }

            if (!empty($fieldErrors)) {
                $error = 'Vui lòng kiểm tra lại các trường thông tin được đánh dấu bên dưới.';
            } else {
                $file = $_FILES['surface_image'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $uniqueName = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $uploadDir = __DIR__ . '/../../public/storage/uploads/';
                $resultsDir = __DIR__ . '/../../public/storage/results/';

                if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
                if (!is_dir($resultsDir)) mkdir($resultsDir, 0777, true);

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
                        $resultsDir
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

        require __DIR__ . '/../../templates/inspection/create.php';
    }

    /**
     * Thử lại chấm điểm AI cho bản ghi đang ở trạng thái Chưa chấm (PENDING/ERROR)
     */
    public function retry(): void
    {
        $user = AuthController::requireAuth();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=inspection');
            exit;
        }

        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        $inspection = $this->productModel->getById($id);

        if (!$inspection) {
            header('Location: index.php?page=inspection');
            exit;
        }

        $imageAbsPath = __DIR__ . '/../../public/' . ltrim($inspection['original_image'], '/');
        $resultsDir = __DIR__ . '/../../public/storage/results/';
        if (!is_dir($resultsDir)) mkdir($resultsDir, 0777, true);

        $confThreshold = isset($_POST['confidence_threshold']) && is_numeric($_POST['confidence_threshold'])
            ? (float)$_POST['confidence_threshold']
            : 0.45;
        $enhanceContrast = isset($_POST['enhance_contrast']);

        $outcome = $this->runAiAndPersist(
            $id,
            $imageAbsPath,
            $inspection['product_code'],
            $confThreshold,
            $enhanceContrast,
            $resultsDir,
            (int)$user['id']
        );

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
        ?int $triggeredByUserId = null
    ): array {
        $aiResult = $this->aiClient->inspectImage(
            $imageAbsPath,
            $productCode,
            $confThreshold,
            $enhanceContrast
        );

        if ($aiResult['success'] && isset($aiResult['data'])) {
            $data = $aiResult['data'];
            $aiStatus = $data['status'] ?? 'OK';
            $defectCount = (int)($data['defect_count'] ?? 0);
            $maxConf = isset($data['max_confidence']) ? (float)$data['max_confidence'] : 0.0;
            $modelVersion = $data['model_version'] ?? null;
            $processingTimeMs = isset($data['processing_time_ms']) ? (float)$data['processing_time_ms'] : null;
            $defectsList = is_array($data['defects'] ?? null) ? $data['defects'] : [];
            $defectDetails = json_encode($defectsList, JSON_UNESCAPED_UNICODE);

            $relativeResultPath = null;
            if (!empty($data['annotated_image_base64'])) {
                $resultFileName = 'res_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
                $resultFilePath = $resultsDir . $resultFileName;
                file_put_contents($resultFilePath, base64_decode($data['annotated_image_base64']));
                $relativeResultPath = 'storage/results/' . $resultFileName;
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
            $this->historyModel->log(
                $inspectionId,
                $actionName,
                'PENDING',
                $aiStatus,
                $triggeredByUserId,
                "AI ({$modelVersion}) phân loại: {$aiStatus} (Phát hiện {$defectCount} khuyết tật, max conf: {$maxConf})"
            );

            return ['success' => true, 'error' => null];
        }

        $errorMsg = $aiResult['error'] ?? 'Lỗi không xác định từ máy chủ AI';
        $actionName = $triggeredByUserId ? 'AI_RETRY_FAILED' : 'AI_CALL_FAILED';
        $this->historyModel->log($inspectionId, $actionName, 'PENDING', 'PENDING', $triggeredByUserId, $errorMsg);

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

        // Đánh dấu vùng lỗi dương tính giả (False Positive)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_fp_defect_id'])) {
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
        }

        // Xử lý QC override nhãn (Đạt / Lỗi)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['override_status'])) {
            $newStatus = $_POST['override_status'];
            $reason = trim($_POST['override_reason'] ?? '');

            if (!in_array($newStatus, ['OK', 'DEFECT'], true)) {
                $overrideError = 'Trạng thái chọn không hợp lệ (chỉ chấp nhận OK hoặc DEFECT).';
            } elseif ($reason === '') {
                $overrideError = 'Vui lòng nhập lý do chỉnh sửa nhãn để lưu vào lịch sử kiểm toán.';
            } else {
                $prevStatus = $inspection['final_status'];
                $this->productModel->updateFinalStatus($id, $newStatus, (int)$user['id'], $reason);
                $this->historyModel->log($id, 'LABEL_OVERRIDE', $prevStatus, $newStatus, (int)$user['id'], $reason);

                $message = "Đã cập nhật trạng thái kiểm định sang: {$newStatus}";
                $inspection = $this->productModel->getById($id);
            }
        }

        $history = $this->historyModel->getByInspectionId($id);
        $normalizedDefects = $this->productModel->getNormalizedDefects($id);
        $defects = !empty($inspection['defect_details']) ? json_decode($inspection['defect_details'], true) : [];

        require __DIR__ . '/../../templates/inspection/detail.php';
    }
}
