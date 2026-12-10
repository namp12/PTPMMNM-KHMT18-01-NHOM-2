<?php

namespace App\Controllers;

use App\Models\ModelRegistryModel;
use App\Services\PythonAiClient;
use App\Services\SecurityHelper;

class ModelController
{
    private ModelRegistryModel $registryModel;
    private PythonAiClient $aiClient;

    public function __construct()
    {
        $this->registryModel = new ModelRegistryModel();
        $this->aiClient = new PythonAiClient();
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
                        SecurityHelper::logSecurityEvent('MODEL_CREATED', "version={$modelVersion}");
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
                    SecurityHelper::logSecurityEvent('MODEL_CONFIG_UPDATED', "model_id={$id} conf={$conf}");
                    $message = "Đã cập nhật cấu hình cho mô hình #{$id}.";
                }
            } elseif (isset($_POST['reload_weights_path'])) {
                $weights = trim((string)$_POST['reload_weights_path']);
                $res = $this->aiClient->reloadModel($weights);
                if (!empty($res['success'])) {
                    $clsCount = count($res['defect_classes'] ?? []);
                    SecurityHelper::logSecurityEvent('MODEL_RELOADED', 'weights=' . basename($weights));
                    $message = "AI Service đã nạp trọng số " . basename($weights) . " ({$clsCount} lớp khuyết tật).";
                } else {
                    $error = 'Không thể nạp trọng số lên AI Service: ' . ($res['error'] ?? 'FastAPI offline');
                }
            }
        }

        $csrfToken = SecurityHelper::getCsrfToken();
        $models = $this->registryModel->getAll();
        $verifiedSamples = $this->registryModel->getVerifiedActiveLearningSamples(100);
        $uncertainInspections = $this->registryModel->getUncertainInspections(0.65, 12);
        $liveUncertainty = $this->aiClient->getUncertaintySamples(0.65, 10);
        $availableWeights = $this->discoverWeightFiles();
        $localDatasets = $this->scanLocalDatasets();
        $autoTriggered = $this->maybeAutoTriggerRetrain();

        require __DIR__ . '/../../templates/models/model_registry.php';
    }

    /**
     * Thu thập danh sách tệp trọng số .pt từ AI Service hoặc thư mục service-python/models/
     */
    private function discoverWeightFiles(): array
    {
        $remote = $this->aiClient->listAvailableWeights();
        if (!empty($remote)) {
            return array_values(array_map(static fn($m) => (string)($m['filename'] ?? ''), $remote));
        }
        $modelsDir = __DIR__ . '/../../../service-python/models';
        if (!is_dir($modelsDir)) {
            return ['best.pt'];
        }
        $files = [];
        foreach (scandir($modelsDir) ?: [] as $fn) {
            if (str_ends_with(strtolower($fn), '.pt') && is_file($modelsDir . DIRECTORY_SEPARATOR . $fn)) {
                $files[] = $fn;
            }
        }
        sort($files);
        return !empty($files) ? $files : ['best.pt'];
    }

    /**
     * API JSON chạy đối chứng A/B hai phiên bản trọng số .pt trên cùng một ảnh kiểm thử
     */
    public function apiCompareModels(): void
    {
        AuthController::requireRole(['admin', 'qc_lead'], true);
        header('Content-Type: application/json; charset=UTF-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
            return;
        }
        AuthController::verifyCsrfToken(true);

        if (!SecurityHelper::checkRateLimit('compare_models', 15, 60)) {
            http_response_code(429);
            echo json_encode(['success' => false, 'error' => 'Tần suất đối chứng mô hình vượt giới hạn (tối đa 15 lần/phút).'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $modelA = basename(trim((string)($_POST['model_a'] ?? '')));
        $modelB = basename(trim((string)($_POST['model_b'] ?? '')));
        $threshold = max(0.05, min(0.99, (float)($_POST['confidence_threshold'] ?? 0.45)));

        if (!preg_match('/^[A-Za-z0-9._-]+\.pt$/', $modelA) || !preg_match('/^[A-Za-z0-9._-]+\.pt$/', $modelB)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Vui lòng chọn hai tệp trọng số .pt hợp lệ.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $maxUploadBytes = ((int)(getenv('MAX_UPLOAD_MB') ?: 10)) * 1024 * 1024;
        $validation = SecurityHelper::validateUploadedImage($_FILES['compare_image'] ?? [], $maxUploadBytes);
        if (!$validation['valid']) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $validation['error']], JSON_UNESCAPED_UNICODE);
            return;
        }

        $tmpImg = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ab_cmp_' . bin2hex(random_bytes(8)) . '.' . $validation['ext'];
        if (!move_uploaded_file($_FILES['compare_image']['tmp_name'], $tmpImg)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Không thể xử lý tệp ảnh tạm.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $result = $this->aiClient->compareModels($tmpImg, $modelA, $modelB, $threshold);
        @unlink($tmpImg);
        SecurityHelper::logSecurityEvent('MODEL_AB_COMPARE', "{$modelA}_vs_{$modelB}");
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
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
                $allowedExt = ['jpg' => true, 'jpeg' => true, 'png' => true, 'bmp' => true];
                $scanSplit = static function (string $dirPath, string $splitName) use (&$counts, &$samples, $datasetsRoot, $allowedExt, &$scanSplit): void {
                    $entries = @scandir($dirPath);
                    if (!$entries) {
                        return;
                    }
                    foreach ($entries as $item) {
                        if ($item === '.' || $item === '..') {
                            continue;
                        }
                        $full = $dirPath . DIRECTORY_SEPARATOR . $item;
                        $ext = strtolower(pathinfo($item, PATHINFO_EXTENSION));
                        if (isset($allowedExt[$ext])) {
                            $counts['total']++;
                            if (isset($counts[$splitName])) {
                                $counts[$splitName]++;
                            }
                            if (count($samples) < 6) {
                                $samples[] = ltrim(str_replace('\\', '/', substr($full, strlen($datasetsRoot))), '/');
                            }
                        } elseif ($ext === '' && is_dir($full)) {
                            $nextSplit = in_array($item, ['train', 'val', 'test'], true) ? $item : $splitName;
                            $scanSplit($full, $nextSplit);
                        }
                    }
                };
                $scanSplit($imgBase, 'other');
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
        $abs = SecurityHelper::resolvePathWithin(__DIR__ . '/../../../data/datasets', (string)($_GET['path'] ?? ''));
        if ($abs === null) {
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

        $abs = SecurityHelper::resolvePathWithin(__DIR__ . '/../../../data/datasets', (string)($_POST['sample_path'] ?? ''));
        if ($abs === null) {
            header('Location: index.php?page=models');
            exit;
        }

        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'bmp'], true)) {
            header('Location: index.php?page=models');
            exit;
        }

        $publicRoot = __DIR__ . '/../../public/';
        $uploadsDir = $publicRoot . 'storage/uploads/';
        $resultsDir = $publicRoot . 'storage/results/';
        if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0755, true);
        if (!is_dir($resultsDir)) mkdir($resultsDir, 0755, true);

        $uniqueName = 'ds_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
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

        $res = $this->aiClient->inspectImage($targetUpload, $productCode, 0.45, false);
        if (!empty($res['success'])) {
            $d = $res['data'] ?? [];
            $relRes = null;
            if (!empty($d['annotated_image_base64'])) {
                $decodedImg = SecurityHelper::decodeValidatedImageBase64((string)$d['annotated_image_base64']);
                if ($decodedImg !== null) {
                    $resName = 'res_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.jpg';
                    file_put_contents($resultsDir . $resName, $decodedImg);
                    $relRes = 'storage/results/' . $resName;
                }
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
            $absImg = SecurityHelper::resolvePathWithin($publicRoot, $item['image_path']);
            if ($absImg === null) {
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
                SecurityHelper::logSecurityEvent('STORAGE_CLEANUP', "deleted_files={$deleted}");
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

    /**
     * Đóng gói dữ liệu Active Learning đã xác nhận thành YOLO .zip và gửi sang Python AI tự học nền.
     */
    public function triggerAutoRetrain(): void
    {
        AuthController::requireRole(['admin', 'qc_lead'], true);
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
            return;
        }
        AuthController::verifyCsrfToken(true);

        if (!SecurityHelper::checkRateLimit('retrain_start', 5, 300)) {
            http_response_code(429);
            echo json_encode(['success' => false, 'error' => 'Thao tác huấn luyện lại được gọi quá nhanh. Vui lòng thử lại sau ít phút.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $epochs = max(1, min(50, (int)($_POST['epochs'] ?? 5)));
        $autoReload = ($_POST['auto_reload'] ?? '1') === '1';

        $samples = $this->registryModel->getVerifiedActiveLearningSamples(500);
        if (empty($samples)) {
            echo json_encode(['success' => false, 'error' => 'Chưa có mẫu Active Learning nào được xác nhận để huấn luyện.']);
            return;
        }

        if (!class_exists('ZipArchive')) {
            echo json_encode(['success' => false, 'error' => 'PHP ZipArchive extension chưa được bật.']);
            return;
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'al_retrain_') . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            echo json_encode(['success' => false, 'error' => 'Không thể tạo tệp nén dataset.']);
            return;
        }

        $classMap = [
            'crazing' => 0, 'inclusion' => 1, 'patches' => 2, 'pitted_surface' => 3,
            'rolled_in_scale' => 4, 'scratches' => 5, 'crease' => 6, 'crescent_gap' => 7,
            'inclusion_gc10' => 8, 'oil_spot' => 9, 'punching' => 10, 'rolled_pit' => 11,
            'silk_spot' => 12, 'waist_folding' => 13, 'water_spot' => 14,
            'welding_line' => 14, 'defect' => 5,
        ];

        $yamlLines = [
            "path: .",
            "train: images/train",
            "val: images/val",
            "names:",
            "  0: crazing", "  1: inclusion", "  2: patches", "  3: pitted_surface",
            "  4: rolled_in_scale", "  5: scratches", "  6: crease", "  7: crescent_gap",
            "  8: inclusion_gc10", "  9: oil_spot", "  10: punching", "  11: rolled_pit",
            "  12: silk_spot", "  13: waist_folding", "  14: water_spot",
        ];
        $zip->addFromString('data.yaml', implode("\n", $yamlLines) . "\n");

        $added = 0;
        $uploadsRoot = __DIR__ . '/../../public/storage';
        $classCounters = [];
        foreach ($samples as $row) {
            $relImg = preg_replace('#^storage/#', '', ltrim((string)($row['image_path'] ?? ''), '/')) ?? '';
            $absImg = SecurityHelper::resolvePathWithin($uploadsRoot, $relImg);
            if ($absImg === null) {
                continue;
            }
            $defects = json_decode((string)($row['defects_json'] ?? '[]'), true);
            $primaryCls = (is_array($defects) && !empty($defects[0]['class_name']))
                ? strtolower((string)$defects[0]['class_name'])
                : 'ok';
            $classCounters[$primaryCls] = ($classCounters[$primaryCls] ?? 0) + 1;
            $split = ($classCounters[$primaryCls] % 5 === 0) ? 'val' : 'train';

            $baseName = 'al_' . (int)$row['id'] . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($absImg));
            $zip->addFile($absImg, "images/{$split}/{$baseName}");

            $labelLines = [];
            if (is_array($defects)) {
                $imgInfo = @getimagesize($absImg);
                $w = $imgInfo[0] ?? 640;
                $h = $imgInfo[1] ?? 640;
                foreach ($defects as $d) {
                    $clsName = strtolower((string)($d['class_name'] ?? 'defect'));
                    $clsId = $classMap[$clsName] ?? 5;
                    $bbox = $d['bbox'] ?? null;
                    if (is_array($bbox) && count($bbox) === 4 && $w > 0 && $h > 0) {
                        $cx = (($bbox[0] + $bbox[2]) / 2.0) / $w;
                        $cy = (($bbox[1] + $bbox[3]) / 2.0) / $h;
                        $bw = abs($bbox[2] - $bbox[0]) / $w;
                        $bh = abs($bbox[3] - $bbox[1]) / $h;
                        $labelLines[] = sprintf('%d %.6f %.6f %.6f %.6f', $clsId, $cx, $cy, $bw, $bh);
                    }
                }
            }
            $txtName = pathinfo($baseName, PATHINFO_FILENAME) . '.txt';
            $zip->addFromString("labels/{$split}/{$txtName}", implode("\n", $labelLines));
            $added++;
        }
        $zip->close();

        if ($added === 0) {
            @unlink($zipPath);
            echo json_encode(['success' => false, 'error' => 'Không tìm thấy tệp ảnh hợp lệ trong các mẫu đã xác nhận.']);
            return;
        }

        SecurityHelper::logSecurityEvent('RETRAIN_TRIGGERED', "samples={$added} epochs={$epochs}");
        $res = $this->aiClient->startRetrain($zipPath, $epochs, $autoReload);
        @unlink($zipPath);
        echo json_encode($res);
    }

    /**
     * API JSON trả về trạng thái tiến trình tự học (Auto-Retrain) từ Python AI.
     * Tự động đăng ký phiên bản mới vào model_registry khi huấn luyện hoàn tất.
     */
    public function retrainStatus(): void
    {
        AuthController::requireAuth();
        header('Content-Type: application/json; charset=utf-8');
        $res = $this->aiClient->getRetrainStatus();

        $state = $res['state'] ?? [];
        if (($state['status'] ?? '') === 'completed' && !empty($state['new_model_path'])) {
            $newPath = (string)$state['new_model_path'];
            $markerFile = sys_get_temp_dir() . '/qc_registered_al_models.json';
            $registered = is_file($markerFile) ? (json_decode((string)file_get_contents($markerFile), true) ?: []) : [];
            if (!in_array($newPath, $registered, true)) {
                $map50 = $state['metrics']['metrics/mAP50(B)'] ?? null;
                try {
                    $this->registryModel->create([
                        'model_version'          => 'al-' . date('Ymd-His'),
                        'architecture'           => 'YOLOv8n (Active Learning)',
                        'dataset_name'           => 'active-learning-' . (int)($state['sample_count'] ?? 0),
                        'map50'                  => is_numeric($map50) ? round((float)$map50, 4) : null,
                        'default_conf_threshold' => 0.45,
                        'weights_path'           => basename($newPath),
                        'is_active'              => 1,
                        'notes'                  => 'Tự động huấn luyện & đăng ký từ Active Learning.',
                    ]);
                    $registered[] = $newPath;
                    @file_put_contents($markerFile, json_encode($registered));
                    $res['auto_registered'] = true;
                } catch (\Throwable $e) {
                    // Ignore duplicate/DB errors during polling
                }
            }
        }

        echo json_encode($res);
    }

    /**
     * Tự động kích hoạt huấn luyện nền nếu số mẫu Active Learning mới đạt ngưỡng (>= 20 mẫu).
     */
    public function maybeAutoTriggerRetrain(int $threshold = 20): bool
    {
        $cfgFile = sys_get_temp_dir() . '/qc_auto_retrain_cfg.json';
        $cfg = is_file($cfgFile) ? (json_decode((string)file_get_contents($cfgFile), true) ?: []) : [];
        $lastCount = (int)($cfg['last_count'] ?? 0);

        $samples = $this->registryModel->getVerifiedActiveLearningSamples(500);
        $currentCount = count($samples);
        if (($currentCount - $lastCount) < $threshold) {
            return false;
        }

        $status = $this->aiClient->getRetrainStatus();
        $st = $status['state']['status'] ?? 'offline';
        if (!in_array($st, ['idle', 'completed'], true)) {
            return false;
        }

        if (!class_exists('ZipArchive')) {
            return false;
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'al_auto_') . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $zip->addFromString('data.yaml', "path: .\ntrain: images/train\nval: images/val\nnames:\n  0: crazing\n  1: inclusion\n  2: patches\n  3: pitted_surface\n  4: rolled_in_scale\n  5: scratches\n  6: crease\n  7: crescent_gap\n  8: inclusion_gc10\n  9: oil_spot\n  10: punching\n  11: rolled_pit\n  12: silk_spot\n  13: waist_folding\n  14: water_spot\n");
        $uploadsRoot = __DIR__ . '/../../public/storage';
        $added = 0;
        foreach ($samples as $idx => $row) {
            $relImg = preg_replace('#^storage/#', '', ltrim((string)($row['image_path'] ?? ''), '/')) ?? '';
            $absImg = SecurityHelper::resolvePathWithin($uploadsRoot, $relImg);
            if ($absImg === null) {
                continue;
            }
            $split = ($idx % 5 === 0) ? 'val' : 'train';
            $baseName = 'al_' . (int)$row['id'] . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($absImg));
            $zip->addFile($absImg, "images/{$split}/{$baseName}");
            $zip->addFromString("labels/{$split}/" . pathinfo($baseName, PATHINFO_FILENAME) . '.txt', '');
            $added++;
        }
        $zip->close();

        if ($added === 0) {
            @unlink($zipPath);
            return false;
        }

        $res = $this->aiClient->startRetrain($zipPath, 5, true);
        @unlink($zipPath);
        if (!empty($res['success'])) {
            $cfg['last_count'] = $currentCount;
            @file_put_contents($cfgFile, json_encode($cfg));
            return true;
        }
        return false;
    }
}
