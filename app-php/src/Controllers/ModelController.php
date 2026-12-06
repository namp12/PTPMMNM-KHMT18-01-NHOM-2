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
            } elseif (isset($_POST['reload_weights_path'])) {
                $weights = trim((string)$_POST['reload_weights_path']);
                $client = new \App\Services\PythonAiClient();
                $res = $client->reloadModel($weights);
                if (!empty($res['success'])) {
                    $clsCount = count($res['defect_classes'] ?? []);
                    $message = "AI Service đã nạp trọng số " . basename($weights) . " ({$clsCount} lớp khuyết tật).";
                } else {
                    $error = 'Không thể nạp trọng số lên AI Service: ' . ($res['error'] ?? 'FastAPI offline');
                }
            }
        }

        $models = $this->registryModel->getAll();
        $verifiedSamples = $this->registryModel->getVerifiedActiveLearningSamples(100);
        $localDatasets = $this->scanLocalDatasets();

        require __DIR__ . '/../../templates/models/model_registry.php';
    }

    /**
     * Quét các bộ dataset chuẩn YOLO trong thư mục data/datasets/
     */
    private function scanLocalDatasets(): array
    {
        $datasetsRoot = realpath(__DIR__ . '/../../../data/datasets');
        if (!$datasetsRoot || !is_dir($datasetsRoot)) {
            return [];
        }

        $cacheFile = sys_get_temp_dir() . '/qc_local_datasets_cache.json';
        $forceRefresh = isset($_GET['refresh_datasets']) && $_GET['refresh_datasets'] === '1';
        if (!$forceRefresh && is_file($cacheFile) && (time() - filemtime($cacheFile)) < 300) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $results = [];
        foreach (scandir($datasetsRoot) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $dir = $datasetsRoot . DIRECTORY_SEPARATOR . $entry;
            if (!is_dir($dir)) {
                continue;
            }

            $yamlPath = is_file($dir . '/data.yaml') ? $dir . '/data.yaml' : (is_file($dir . '/data/data.yaml') ? $dir . '/data/data.yaml' : null);
            $classes = [];
            if ($yamlPath) {
                $yamlText = (string)file_get_contents($yamlPath);
                if (preg_match_all('/^\s*\d+\s*:\s*(.+)$/m', $yamlText, $m)) {
                    $classes = array_map('trim', $m[1]);
                }
            }

            $imgBase = is_dir($dir . '/images') ? $dir . '/images' : (is_dir($dir . '/data/images') ? $dir . '/data/images' : null);
            $counts = ['train' => 0, 'val' => 0, 'test' => 0, 'total' => 0];
            $samples = [];

            if ($imgBase) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($imgBase, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $file) {
                    if (!$file->isFile()) {
                        continue;
                    }
                    $ext = strtolower($file->getExtension());
                    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'bmp'], true)) {
                        continue;
                    }
                    $counts['total']++;
                    $sub = str_replace('\\', '/', $file->getPathname());
                    if (strpos($sub, '/train/') !== false) {
                        $counts['train']++;
                    } elseif (strpos($sub, '/val/') !== false) {
                        $counts['val']++;
                    } elseif (strpos($sub, '/test/') !== false) {
                        $counts['test']++;
                    }
                    if (count($samples) < 6) {
                        $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($datasetsRoot))), '/');
                        $samples[] = $rel;
                    }
                }
            }

            $results[] = [
                'name'    => $entry,
                'has_yaml' => $yamlPath !== null,
                'classes' => $classes,
                'counts'  => $counts,
                'samples' => $samples,
            ];
        }

        @file_put_contents($cacheFile, json_encode($results, JSON_UNESCAPED_UNICODE));

        return $results;
    }

    /**
     * Phục vụ ảnh mẫu an toàn từ data/datasets/ để xem trước trên giao diện
     */
    public function serveDatasetSample(): void
    {
        AuthController::requireAuth();
        $rel = ltrim(str_replace(['..', '\\'], ['', '/'], (string)($_GET['path'] ?? '')), '/');
        $datasetsRoot = realpath(__DIR__ . '/../../../data/datasets');
        if (!$datasetsRoot || $rel === '') {
            http_response_code(404);
            exit;
        }
        $abs = realpath($datasetsRoot . '/' . $rel);
        if (!$abs || strpos($abs, $datasetsRoot) !== 0 || !is_file($abs)) {
            http_response_code(404);
            exit;
        }
        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'bmp' => 'image/bmp',
            default => null,
        };
        if (!$mime) {
            http_response_code(403);
            exit;
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($abs));
        header('Cache-Control: private, max-age=3600');
        readfile($abs);
        exit;
    }

    /**
     * Quét thử nhanh 1 ảnh mẫu từ Kho Dataset (1-Click Sample Inspect)
     */
    public function inspectDatasetSample(): void
    {
        $user = AuthController::requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            header('Location: index.php?page=models');
            exit;
        }

        $rel = ltrim(str_replace(['..', '\\'], ['', '/'], (string)($_POST['sample_path'] ?? '')), '/');
        $datasetsRoot = realpath(__DIR__ . '/../../../data/datasets');
        $abs = ($datasetsRoot && $rel !== '') ? realpath($datasetsRoot . '/' . $rel) : false;
        if (!$abs || strpos($abs, $datasetsRoot) !== 0 || !is_file($abs)) {
            header('Location: index.php?page=models');
            exit;
        }

        $publicRoot = __DIR__ . '/../../public/';
        $uploadsDir = $publicRoot . 'storage/uploads/';
        $resultsDir = $publicRoot . 'storage/results/';
        if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0775, true);
        if (!is_dir($resultsDir)) mkdir($resultsDir, 0775, true);

        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION)) ?: 'jpg';
        $uniqueName = 'ds_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $targetUpload = $uploadsDir . $uniqueName;
        copy($abs, $targetUpload);

        $productCode = 'DS-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', pathinfo($abs, PATHINFO_FILENAME)), 0, 12)) . '-' . date('His');
        $productModel = new \App\Models\ProductModel();
        $historyModel = new \App\Models\HistoryModel();

        $inspId = $productModel->create([
            'product_code'   => $productCode,
            'batch_no'       => null,
            'original_image' => 'storage/uploads/' . $uniqueName,
            'operator_id'    => (int)$user['id'],
            'operator_note'  => 'Quét thử từ Dataset Hub: ' . basename($abs),
        ]);
        $historyModel->log($inspId, 'UPLOAD_IMAGE', null, 'PENDING', (int)$user['id'], 'Quét thử ảnh mẫu từ Dataset Hub');

        $aiClient = new \App\Services\PythonAiClient();
        $res = $aiClient->inspectImage($targetUpload, $productCode, 0.45, false);
        if (!empty($res['success'])) {
            $d = $res['data'] ?? [];
            $relRes = null;
            if (!empty($d['annotated_image_base64'])) {
                $resName = 'res_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.jpg';
                file_put_contents($resultsDir . $resName, base64_decode($d['annotated_image_base64']));
                $relRes = 'storage/results/' . $resName;
            }
            $aiStatus = $d['status'] ?? 'OK';
            $productModel->updateAiResult(
                $inspId,
                $aiStatus,
                $aiStatus,
                (int)($d['defect_count'] ?? 0),
                isset($d['max_confidence']) ? (float)$d['max_confidence'] : null,
                !empty($d['defects']) ? json_encode($d['defects'], JSON_UNESCAPED_UNICODE) : null,
                $relRes,
                $d['model_version'] ?? 'yolov8',
                isset($d['processing_time_ms']) ? (float)$d['processing_time_ms'] : null,
                $d['defects'] ?? []
            );
        }

        header('Location: index.php?page=inspection_detail&id=' . $inspId);
        exit;
    }

    /**
     * Xuất tập mẫu đã kiểm duyệt QC ra JSON phục vụ tái huấn luyện YOLOv8 (Active Learning)
     */
    public function exportActiveLearningJson(): void
    {
        $user = AuthController::requireAuth();
        if (!in_array($user['role'] ?? '', ['qc_lead', 'admin'], true)) {
            SecurityHelper::logSecurityEvent('RBAC_DENIED', 'export_active_learning_yolo');
            http_response_code(403);
            echo 'Chỉ Trưởng nhóm QC hoặc Quản trị viên mới được xuất dữ liệu Active Learning.';
            exit;
        }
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

    /**
     * Xuất tập mẫu đã kiểm duyệt QC ra gói ZIP chuẩn Ultralytics YOLOv8
     * (gồm data.yaml, images/train/*.jpg và labels/train/*.txt)
     */
    public function exportActiveLearningYolo(): void
    {
        $user = AuthController::requireAuth();
        if (!in_array($user['role'] ?? '', ['qc_lead', 'admin'], true)) {
            SecurityHelper::logSecurityEvent('RBAC_DENIED', 'export_active_learning_yolo');
            http_response_code(403);
            echo 'Chỉ Trưởng nhóm QC hoặc Quản trị viên mới được xuất gói dữ liệu YOLO.';
            exit;
        }

        if (!class_exists('ZipArchive')) {
            http_response_code(501);
            echo 'Máy chủ PHP chưa bật extension ZipArchive (php-zip).';
            exit;
        }

        $classes = ['crazing', 'inclusion', 'patches', 'pitted_surface', 'rolled-in_scale', 'scratches'];
        $classMap = array_flip($classes);
        $publicRoot = realpath(__DIR__ . '/../../public');

        $rows = $this->registryModel->getVerifiedActiveLearningSamples(1000);
        $grouped = [];
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            if (!isset($grouped[$id])) {
                $grouped[$id] = [
                    'product_code' => (string)$r['product_code'],
                    'image_path'   => (string)$r['original_image'],
                    'final_status' => (string)$r['final_status'],
                    'annotations'  => [],
                ];
            }
            if (!empty($r['defect_code']) && $r['final_status'] === 'DEFECT' && isset($classMap[$r['defect_code']])) {
                $grouped[$id]['annotations'][] = [
                    'cls' => (int)$classMap[$r['defect_code']],
                    'x1'  => (int)$r['bbox_x1'],
                    'y1'  => (int)$r['bbox_y1'],
                    'x2'  => (int)$r['bbox_x2'],
                    'y2'  => (int)$r['bbox_y2'],
                ];
            }
        }

        $tmpZip = tempnam(sys_get_temp_dir(), 'qc_yolo_');
        $zip = new \ZipArchive();
        if ($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            http_response_code(500);
            echo 'Không thể tạo tệp nén ZIP tạm thời.';
            exit;
        }

        $yaml = "path: .\ntrain: images/train\nval: images/train\nnc: 6\nnames:\n";
        foreach ($classes as $idx => $name) {
            $yaml .= "  {$idx}: {$name}\n";
        }
        $zip->addFromString('data.yaml', $yaml);

        foreach ($grouped as $id => $item) {
            if (!$publicRoot) {
                continue;
            }
            $rel = ltrim(str_replace(['..', '\\'], ['', '/'], $item['image_path']), '/');
            $absImg = realpath($publicRoot . '/' . $rel);
            if (!$absImg || strpos($absImg, $publicRoot) !== 0 || !is_file($absImg)) {
                continue;
            }

            $dims = @getimagesize($absImg);
            if (!$dims || empty($dims[0]) || empty($dims[1])) {
                continue;
            }
            $wImg = (float)$dims[0];
            $hImg = (float)$dims[1];

            $ext = pathinfo($absImg, PATHINFO_EXTENSION) ?: 'jpg';
            $stem = 'sample_' . $id . '_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $item['product_code']);
            $zip->addFile($absImg, "images/train/{$stem}.{$ext}");

            $lines = [];
            foreach ($item['annotations'] as $ann) {
                $cx = max(0.0, min(1.0, (($ann['x1'] + $ann['x2']) / 2.0) / $wImg));
                $cy = max(0.0, min(1.0, (($ann['y1'] + $ann['y2']) / 2.0) / $hImg));
                $bw = max(0.0, min(1.0, ($ann['x2'] - $ann['x1']) / $wImg));
                $bh = max(0.0, min(1.0, ($ann['y2'] - $ann['y1']) / $hImg));
                if ($bw > 0 && $bh > 0) {
                    $lines[] = sprintf('%d %.6f %.6f %.6f %.6f', $ann['cls'], $cx, $cy, $bw, $bh);
                }
            }
            $zip->addFromString("labels/train/{$stem}.txt", implode("\n", $lines));
        }

        $zip->close();

        $downloadName = 'yolo_active_learning_' . date('Ymd_His') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . filesize($tmpZip));
        header('X-Content-Type-Options: nosniff');
        readfile($tmpZip);
        @unlink($tmpZip);
        exit;
    }

    /**
     * Quản lý dung lượng lưu trữ ảnh & trọng số AI
     */
    public function storageManager(): void
    {
        $user = AuthController::requireAuth();
        if (!in_array($user['role'] ?? '', ['qc_lead', 'admin'], true)) {
            SecurityHelper::logSecurityEvent('RBAC_DENIED', 'storage_manager');
            http_response_code(403);
            die('Chỉ Trưởng nhóm QC hoặc Quản trị viên mới được truy cập Quản lý Lưu trữ.');
        }

        $message = null;
        $publicRoot = __DIR__ . '/../../public/';
        $uploadsDir = $publicRoot . 'storage/uploads/';
        $resultsDir = $publicRoot . 'storage/results/';
        $modelsDir = __DIR__ . '/../../../service-python/models/';

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cleanup_orphans'])) {
            if (SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $pdo = \App\Config\Database::getConnection();
                $used = [];
                foreach ($pdo->query('SELECT original_image, result_image FROM product_inspections')->fetchAll() as $row) {
                    if (!empty($row['original_image'])) $used[basename((string)$row['original_image'])] = true;
                    if (!empty($row['result_image'])) $used[basename((string)$row['result_image'])] = true;
                }
                $deleted = 0;
                foreach ([$uploadsDir, $resultsDir] as $dir) {
                    if (!is_dir($dir)) continue;
                    foreach (scandir($dir) ?: [] as $f) {
                        if ($f === '.' || $f === '..' || $f === '.gitkeep' || str_starts_with($f, 'sample_')) continue;
                        if (!isset($used[$f]) && is_file($dir . $f)) {
                            @unlink($dir . $f);
                            $deleted++;
                        }
                    }
                }
                $message = "Đã dọn dẹp {$deleted} tệp ảnh mồ côi không còn trong CSDL.";
            }
        }

        $measure = static function (string $dir, ?string $extFilter = null): array {
            if (!is_dir($dir)) return [0, 0.0];
            $count = 0; $bytes = 0;
            foreach (scandir($dir) ?: [] as $f) {
                if ($f === '.' || $f === '..' || $f === '.gitkeep') continue;
                $p = $dir . $f;
                if (!is_file($p)) continue;
                if ($extFilter !== null && strtolower(pathinfo($p, PATHINFO_EXTENSION)) !== $extFilter) continue;
                $count++;
                $bytes += (int)filesize($p);
            }
            return [$count, round($bytes / (1024 * 1024), 2)];
        };

        [$uCnt, $uMb] = $measure($uploadsDir);
        [$rCnt, $rMb] = $measure($resultsDir);
        [$mCnt, $mMb] = $measure($modelsDir, 'pt');

        $storageStats = [
            'uploads_count' => $uCnt, 'uploads_mb' => $uMb,
            'results_count' => $rCnt, 'results_mb' => $rMb,
            'models_count'  => $mCnt, 'models_mb'  => $mMb,
        ];

        require __DIR__ . '/../../templates/models/storage_manager.php';
    }
}
