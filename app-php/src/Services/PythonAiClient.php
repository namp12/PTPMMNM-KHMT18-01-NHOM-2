<?php

namespace App\Services;

use CURLFile;
use Exception;

class PythonAiClient
{
    private string $baseUrl;
    private int $timeout;
    private int $maxRetries;
    private string $apiKey;

    public function __construct(?string $baseUrl = null, int $timeout = 20, int $maxRetries = 2, ?string $apiKey = null)
    {
        $this->baseUrl = rtrim($baseUrl ?: (getenv('PYTHON_API_URL') ?: 'http://127.0.0.1:8000'), '/');
        $this->timeout = $timeout;
        $this->maxRetries = $maxRetries;
        $this->apiKey = (string)($apiKey ?? (getenv('AI_API_KEY') ?: ''));
    }

    /**
     * Gửi tệp ảnh lên dịch vụ AI FastAPI để phát hiện khuyết tật bề mặt.
     *
     * @param string $absoluteImagePath Đường dẫn tuyệt đối đến file ảnh
     * @param string $productCode Mã sản phẩm
     * @param float|null $confidenceThreshold Ngưỡng tin cậy (0.0 - 1.0)
     * @param bool $enhanceContrast Có áp dụng tăng cường tương phản CLAHE không
     * @return array Kết quả chuẩn hóa gồm success, data, error
     */
    public function inspectImage(
        string $absoluteImagePath,
        string $productCode,
        ?float $confidenceThreshold = null,
        bool $enhanceContrast = false,
        bool $tiledInference = false,
        bool $useTta = false,
        bool $ensemble = false
    ): array {
        if (!file_exists($absoluteImagePath)) {
            return [
                'success' => false,
                'data' => null,
                'error' => "Tệp ảnh không tồn tại tại đường dẫn: {$absoluteImagePath}"
            ];
        }

        $endpoint = "{$this->baseUrl}/v1/inspect";
        $mimeType = mime_content_type($absoluteImagePath) ?: 'image/jpeg';
        
        $postData = [
            'file' => new CURLFile($absoluteImagePath, $mimeType, basename($absoluteImagePath)),
            'product_code' => $productCode,
            'enhance_contrast' => $enhanceContrast ? 'true' : 'false',
            'tiled_inference' => $tiledInference ? 'true' : 'false',
            'use_tta' => $useTta ? 'true' : 'false',
            'ensemble' => $ensemble ? 'true' : 'false',
        ];

        if ($confidenceThreshold !== null) {
            $postData['confidence_threshold'] = (string)$confidenceThreshold;
        }

        $attempt = 0;
        $lastError = '';

        while ($attempt <= $this->maxRetries) {
            $attempt++;
            $ch = curl_init();

            $headers = ['Accept: application/json'];
            if ($this->apiKey !== '') {
                $headers[] = 'X-API-Key: ' . $this->apiKey;
            }

            curl_setopt_array($ch, [
                CURLOPT_URL => $endpoint,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $postData,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER => $headers
            ]);

            $responseBody = curl_exec($ch);
            $curlError = curl_error($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($responseBody === false || !empty($curlError)) {
                $lastError = "Lỗi kết nối cURL (lần thử {$attempt}): {$curlError}";
                if ($attempt <= $this->maxRetries) {
                    usleep(500000); // Đợi 500ms trước khi thử lại
                    continue;
                }
                break;
            }

            $decoded = json_decode($responseBody, true);

            if ($httpCode >= 200 && $httpCode < 300 && is_array($decoded)) {
                return [
                    'success' => true,
                    'data' => $decoded,
                    'error' => null
                ];
            }

            $errorMessage = $decoded['detail'] ?? "Máy chủ AI trả về mã lỗi HTTP {$httpCode}";
            $lastError = "Lỗi API AI: {$errorMessage}";
            break;
        }

        return [
            'success' => false,
            'data' => null,
            'error' => $lastError ?: "Không thể kết nối tới dịch vụ AI ({$this->baseUrl})"
        ];
    }

    /**
     * Yêu cầu FastAPI nạp lại tệp trọng số .pt động
     */
    public function reloadModel(string $modelFilename): array
    {
        $ch = curl_init("{$this->baseUrl}/v1/models/reload");
        $headers = ['Accept: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['model_path' => basename($modelFilename)],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 300) {
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return ['success' => false, 'error' => $decoded['detail'] ?? ($err ?: "HTTP {$code}")];
        }
        return json_decode($raw, true) ?: ['success' => true];
    }

    /**
     * Kiểm tra trạng thái hoạt động của dịch vụ AI
     */
    public function checkHealth(): array
    {
        $endpoint = "{$this->baseUrl}/health";
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            return json_decode($response, true) ?: ['status' => 'unknown'];
        }

        return ['status' => 'offline', 'error' => "Không thể kết nối FastAPI tại {$endpoint}"];
    }

    /**
     * Gửi gói YOLO dataset (.zip) sang Python AI để bắt đầu fine-tune ở chế độ nền.
     */
    public function startRetrain(string $zipPath, int $epochs = 5, bool $autoReload = true): array
    {
        if (!is_file($zipPath)) {
            return ['success' => false, 'error' => 'Không tìm thấy file dataset.zip'];
        }
        $headers = ['Accept: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => "{$this->baseUrl}/v1/retrain",
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'dataset_zip' => new CURLFile($zipPath, 'application/zip', 'active_learning_dataset.zip'),
                'epochs' => (string)max(1, min(100, $epochs)),
                'auto_reload' => $autoReload ? 'true' : 'false',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if ($raw === false || $code < 200 || $code >= 300) {
            return ['success' => false, 'error' => $decoded['detail'] ?? ($err ?: "HTTP {$code}")];
        }
        return is_array($decoded) ? $decoded : ['success' => true];
    }

    /**
     * Lấy trạng thái tiến trình tự học (Auto-Retrain) từ Python AI.
     */
    public function getRetrainStatus(): array
    {
        $headers = ['Accept: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => "{$this->baseUrl}/v1/retrain/status",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw !== false && $code === 200) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return ['success' => false, 'state' => ['status' => 'offline', 'message' => 'Không kết nối được Python AI Service.']];
    }

    /**
     * Lấy danh sách mẫu bất định (confidence thấp) thời gian thực từ Python FastAPI
     */
    public function getUncertaintySamples(float $threshold = 0.65, int $limit = 20): array
    {
        $headers = ['Accept: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }
        $qs = http_build_query(['threshold' => $threshold, 'limit' => $limit]);
        $ch = curl_init("{$this->baseUrl}/v1/uncertainty-samples?{$qs}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw !== false && $code === 200) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return ['count' => 0, 'threshold' => $threshold, 'samples' => []];
    }

    /**
     * Liệt kê các tệp trọng số .pt sẵn có trong thư mục models/ của dịch vụ AI
     */
    public function listAvailableWeights(): array
    {
        $headers = ['Accept: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }
        $ch = curl_init("{$this->baseUrl}/v1/models/list");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw !== false && $code === 200) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded['models'])) {
                return $decoded['models'];
            }
        }
        return [];
    }

    /**
     * Chạy so sánh đối chứng A/B hai mô hình .pt trên cùng 1 tệp ảnh bề mặt
     */
    public function compareModels(string $imagePath, string $modelA, string $modelB, float $threshold = 0.45): array
    {
        if (!is_file($imagePath)) {
            return ['success' => false, 'error' => 'Không tìm thấy tệp ảnh đối chứng.'];
        }
        $headers = ['Accept: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }
        $mimeType = mime_content_type($imagePath) ?: 'image/jpeg';
        $ch = curl_init("{$this->baseUrl}/v1/compare-models");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                'file'                 => new CURLFile($imagePath, $mimeType, basename($imagePath)),
                'model_a'              => basename($modelA),
                'model_b'              => basename($modelB),
                'confidence_threshold' => (string)$threshold,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if ($raw === false || $code < 200 || $code >= 300 || !is_array($decoded)) {
            return ['success' => false, 'error' => $decoded['detail'] ?? ($err ?: "HTTP {$code}")];
        }
        return $decoded;
    }
}
