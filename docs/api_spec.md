# Đặc tả API — Surface Defect Detection QC System

Tài liệu mô tả đầy đủ các giao thức kết nối giữa **Web Portal (PHP 8)** và **AI Microservice (Python FastAPI)**.

---

## 1. Python FastAPI AI Service (`http://127.0.0.1:8000`)

> **Xác thực & Giới hạn tần suất:**
> - Khi biến môi trường `AI_API_KEY` được cấu hình, các request tới `/v1/*` phải đính kèm header `X-API-Key: <key>`.
> - Bộ giới hạn tần suất theo IP (`RATE_LIMIT_PER_MINUTE`, mặc định `120` req/phút) trả về `429 Too Many Requests` kèm header `Retry-After: 60` nếu vượt ngưỡng.

### 1.1. `GET /health` & `GET /`
Kiểm tra trạng thái hoạt động của microservice và mô hình hiện hành (tự động ẩn đường dẫn tuyệt đối máy chủ).
```json
{
  "status": "healthy",
  "app_name": "Surface Defect Detection AI Service",
  "version": "1.0.0",
  "model_loaded": true,
  "model_path": "best.pt",
  "defect_classes": ["crazing", "inclusion", "patches", "pitted_surface", "rolled-in_scale", "scratches"]
}
```

### 1.2. `GET /v1/classes` & `GET /v1/stats`
- `GET /v1/classes`: Trả về mảng `classes`, `count` và `model_version`.
- `GET /v1/stats`: Trả về `active_model`, `model_loaded`, `total_requests`, `total_defects`, `avg_latency_ms` và thống kê tần suất theo từng lớp `class_counts`.

### 1.3. `POST /v1/inspect`
Nhận diện khuyết tật từ tệp ảnh tải lên (`multipart/form-data`) kèm tiền xử lý quang học tự thích ứng.
- **Tham số Form:**
  - `file` *(bắt buộc)*: Ảnh `.jpg`, `.jpeg`, `.png`, `.bmp` (tối đa `10 MB`, `<= 25 MP`).
  - `product_code` *(bắt buộc)*: Mã sản phẩm (`^[A-Za-z0-9._-]{1,64}$`).
  - `confidence_threshold` *(tùy chọn, mặc định `0.45`)*: `0.05` – `0.99`.
  - `enhance_contrast` *(tùy chọn, mặc định `false`)*: Bắt buộc bật CLAHE (ngoài chế độ Auto-CLAHE khi ảnh tối).
  - `tiled_inference` *(tùy chọn, mặc định `false`)*: Bật **Hybrid Full-Frame + Sliced Tiles SAHI + WBF**.
  - `use_tta` *(tùy chọn, mặc định `false`)*: Bật **Test-Time Augmentation 3 góc nhìn + WBF**.
  - `ensemble` *(tùy chọn, mặc định `false`)*: Bật **Multi-Model Ensemble** kết hợp các tệp `.pt` trong `models/`.
  - `include_heatmap` *(tùy chọn, mặc định `false`)*: Sinh kèm ảnh `saliency_heatmap_base64`.
- **Response (`200 OK`):**
```json
{
  "success": true,
  "product_code": "STEEL-01",
  "status": "DEFECT",
  "defect_count": 1,
  "max_confidence": 0.9124,
  "severity_grade": "MEDIUM",
  "defect_coverage_pct": 2.15,
  "recommended_action": "REWORK",
  "inference_mode": "tta",
  "image_quality": {
    "sharpness_score": 182.4,
    "mean_brightness": 134.2,
    "contrast_std": 41.8,
    "is_blurry": false,
    "lighting_status": "NORMAL",
    "clahe_applied": false,
    "warnings": []
  },
  "defects": [
    {
      "defect_type": "scratches",
      "confidence": 0.9124,
      "box": { "x1": 42, "y1": 18, "x2": 180, "y2": 64 }
    }
  ],
  "annotated_image_base64": "...",
  "saliency_heatmap_base64": null,
  "model_version": "yolov8n-surface-v1",
  "processing_time_ms": 14.2,
  "message": "Kiểm định bề mặt thành công"
}
```

### 1.4. `POST /v1/inspect-base64` & `POST /v1/inspect-batch`
- `POST /v1/inspect-base64`: Nhận chuỗi JSON Base64 (`product_code`, `image_base64`, `confidence_threshold`, `enhance_contrast`, `tiled_inference`, `use_tta`, `ensemble`, `include_heatmap`).
- `POST /v1/inspect-batch`: Kiểm định hàng loạt tối đa 10 tệp ảnh (`files[]`) trong 1 request.

### 1.5. `POST /v1/analyze-severity` & `POST /v1/explain-heatmap`
- `POST /v1/analyze-severity`: Trả về kích thước ảnh, `%` diện tích lỗi, `severity_grade` và `recommended_action` (`PASS / REWORK / SCRAP`).
- `POST /v1/explain-heatmap`: Sinh ảnh bản đồ nhiệt giải thích vùng chú ý AI (`saliency_heatmap_base64`) kèm ảnh khoanh vùng (`annotated_image_base64`).

### 1.6. `GET /v1/uncertainty-samples` (Active Learning)
Lấy danh sách mẫu dự đoán bất định cao nhất (sắp xếp theo điểm kết hợp **Margin + Shannon Entropy**).
- **Query Params:** `threshold` (`0.05..1.0`, mặc định `0.6`), `limit` (`1..500`, mặc định `50`), `include_ok` (`false`).

### 1.7. Quản lý Mô hình & Tự học (`Models & Auto-Retrain`)
- `GET /v1/models/list`: Liệt kê danh sách tệp `.pt` trong `service-python/models/` kèm dung lượng `MB` và cờ `is_active`.
- `POST /v1/models/reload`: Nạp nóng tệp `.pt` theo tên (`model_path`).
- `POST /v1/compare-models`: Chạy đối chứng song song A/B (`file`, `model_a`, `model_b`, `confidence_threshold`).
- `POST /v1/retrain`: Tải lên gói `dataset_zip` chuẩn YOLO để fine-tune nền (`epochs`, `imgsz`, `auto_reload`), tích hợp chống Zip Bomb/Zip Slip và chốt chặn `mAP50 Guard`.
- `GET /v1/retrain/status`: Theo dõi `%` tiến độ huấn luyện, thông điệp epoch và chỉ số `metrics` sau khi hoàn tất.

---

## 2. PHP Web Portal Endpoints (`app-php/public/index.php`)

- `GET index.php?page=ai_health`: Proxy JSON kiểm tra trạng thái FastAPI cho Topbar pill.
- `POST index.php?page=api_camera_scan`: Nhận ảnh chụp từ Camera (`csrf_token` + `surface_image`), kiểm tra Rate Limit + Magic Bytes, lưu vào MySQL + `storage/` và trả JSON kết quả.
- `POST index.php?page=api_camera_live`: Nhận khung hình realtime (`csrf_token` + `surface_image`), xác thực ảnh hợp lệ, gọi FastAPI và trả JSON `defects[]` để vẽ `<canvas>` overlay.
- `POST index.php?page=api_compare_models`: Chạy đối chứng A/B hai trọng số `.pt` (yêu cầu quyền `qc_lead` / `admin` + CSRF).
- `POST index.php?page=api_retrain_start` & `GET index.php?page=api_retrain_status`: Kích hoạt và theo dõi tiến trình tự học khép kín Active Learning.
- `GET index.php?page=verify_certificate&id=...&sig=...`: Xác thực chữ ký số `HMAC-SHA256` in trên Phiếu kiểm định QC.
- `GET index.php?page=export_csv`: Xuất danh sách kiểm định ra CSV (đã làm sạch chống Formula Injection).
- `GET index.php?page=export_active_learning` & `GET index.php?page=export_active_learning_yolo`: Xuất dữ liệu đã QC duyệt ra JSON hoặc gói `.zip` chuẩn Ultralytics YOLOv8.
