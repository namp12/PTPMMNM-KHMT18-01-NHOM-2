<?php

namespace App\Controllers;

use App\Models\ModelRegistryModel;
use App\Services\SecurityHelper;

class ModelController
{
    private ModelRegistryModel $registryModel;

    public function __construct()
    {
        $this->registryModel = new ModelRegistryModel();
    }

    /**
     * Trang quản lý phiên bản mô hình AI & Active Learning Export
     */
    public function index(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.';
            } elseif (!in_array($user['role'] ?? '', ['qc_lead', 'admin'], true)) {
                $error = 'Chỉ Trưởng nhóm QC (qc_lead) hoặc Quản trị (admin) mới được thay đổi mô hình AI.';
            } elseif (isset($_POST['create_model'])) {
                $modelVersion = trim($_POST['model_version'] ?? '');
                $architecture = trim($_POST['architecture'] ?? 'YOLOv8 Nano');
                $datasetName = trim($_POST['dataset_name'] ?? 'NEU-DET');
                $rawMap = trim($_POST['map50'] ?? '');
                $map50 = ($rawMap !== '' && is_numeric($rawMap)) ? (float)$rawMap : null;
                $conf = (float)($_POST['default_conf_threshold'] ?? 0.45);
                $weightsPath = trim($_POST['weights_path'] ?? '');
                $notes = mb_substr(trim($_POST['notes'] ?? ''), 0, 500);
                $isActive = isset($_POST['is_active']);

                if ($modelVersion === '' || !preg_match('/^[A-Za-z0-9._-]{2,64}$/', $modelVersion)) {
                    $error = 'Tên phiên bản mô hình chỉ gồm chữ, số, (- _ .) và dài 2–64 ký tự.';
                } elseif ($conf < 0.05 || $conf > 0.99) {
                    $error = 'Ngưỡng tin cậy mặc định phải nằm trong khoảng 0.05 – 0.99.';
                } elseif ($map50 !== null && ($map50 < 0 || $map50 > 1)) {
                    $error = 'Chỉ số mAP@50 phải nằm trong khoảng 0.00 – 1.00.';
                } else {
                    try {
                        $this->registryModel->create([
                            'model_version'          => $modelVersion,
                            'architecture'           => $architecture,
                            'dataset_name'           => $datasetName,
                            'map50'                  => $map50,
                            'default_conf_threshold' => $conf,
                            'weights_path'           => $weightsPath,
                            'is_active'              => $isActive,
                            'notes'                  => $notes,
                        ]);
                        $message = "Đã đăng ký phiên bản mô hình mới: {$modelVersion}";
                    } catch (\Throwable $e) {
                        error_log('[ModelController::create] ' . $e->getMessage());
                        $error = 'Không thể thêm mô hình (tên phiên bản có thể đã tồn tại).';
                    }
                }
            } elseif (isset($_POST['update_model_config'])) {
                $id = (int)($_POST['model_id'] ?? 0);
                $conf = (float)($_POST['default_conf_threshold'] ?? 0.45);
                $isActive = isset($_POST['is_active']);

                if ($conf < 0.05 || $conf > 0.99) {
                    $error = 'Ngưỡng tin cậy mặc định phải nằm trong khoảng 0.05 – 0.99.';
                } else {
                    $this->registryModel->updateConfig($id, $conf, $isActive);
                    $message = "Đã cập nhật cấu hình cho mô hình #{$id}.";
                }
            }
        }

        $models = $this->registryModel->getAll();
        $verifiedSamples = $this->registryModel->getVerifiedActiveLearningSamples(100);

        require __DIR__ . '/../../templates/models/index.php';
    }

    /**
     * Xuất tập mẫu đã kiểm duyệt QC ra JSON phục vụ tái huấn luyện YOLOv8 (Active Learning)
     */
    public function exportActiveLearningJson(): void
    {
        AuthController::requireAuth();
        $rows = $this->registryModel->getVerifiedActiveLearningSamples(1000);

        $grouped = [];
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            if (!isset($grouped[$id])) {
                $grouped[$id] = [
                    'inspection_id' => $id,
                    'product_code'  => $r['product_code'],
                    'image_path'    => $r['original_image'],
                    'final_label'   => $r['final_status'],
                    'annotations'   => [],
                ];
            }
            if (!empty($r['defect_code']) && $r['final_status'] === 'DEFECT') {
                $grouped[$id]['annotations'][] = [
                    'class'      => $r['defect_code'],
                    'bbox'       => [(int)$r['bbox_x1'], (int)$r['bbox_y1'], (int)$r['bbox_x2'], (int)$r['bbox_y2']],
                    'confidence' => (float)$r['confidence'],
                ];
            }
        }

        $filename = 'active_learning_dataset_' . date('Ymd_His') . '.json';
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(array_values($grouped), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
