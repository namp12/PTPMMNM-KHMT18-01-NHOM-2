# Đặc tả API — Surface Defect Detection QC System

Tài liệu mô tả đầy đủ các endpoint giữa **Web Portal (PHP 8)** và **AI Microservice (Python FastAPI)**.

---

## 1. Python FastAPI AI Service (`http://127.0.0.1:8000`)

> **Xác thực:** Nếu biến môi trường `AI_API_KEY` được cấu hình, mọi request `POST` phải gửi kèm header `X-API-Key: <key>`.

### 1.1. `GET /health` & `GET /`
Kiểm tra trạng thái dịch vụ và mô hình đang nạp.
- **Response (`200 OK`):**
```json
{
  "status": "healthy",
  "app_name": "Surface Defect Detection AI Service",
  "version": "1.0.0",
  "model_loaded": true,
  "model_path": "/mnt/d/ptpmmnm/service-python/models/best.pt",
  "defect_classes": ["crazing", "inclusion", "patches", "..."]
}
```

### 1.2. `GET /v1/classes`
Trả về danh sách các lớp khuyết tật mà mô hình hiện tại hỗ trợ (`6`, `10` hoặc `15` lớp).

### 1.3. `POST /v1/inspect`
Nhận diện khuyết tật từ tệp ảnh tải lên (`multipart/form-data`).
- **Tham số Form:**
  - `file` *(bắt buộc)*: Ảnh `.jpg`, `.jpeg`, `.png`, `.bmp` (tối đa `MAX_UPLOAD_MB=10`).
  - `product_code` *(bắt buộc)*: Mã sản phẩm (`^[A-Za-z0-9._-]{1,64}$`).
  - `confidence_threshold` *(tùy chọn, mặc định `0.45`)*: `0.05` – `0.99`.
  - `enhance_contrast` *(tùy chọn, mặc định `false`)*: Bật bộ lọc CLAHE.
- **Response (`200 OK`):**
```json
{
  "success": true,
  "product_code": "STEEL-01",
  "status": "DEFECT",
  "defect_count": 1,
  "max_confidence": 0.9124,
  "defects": [
    {
      "defect_type": "scratches",
      "confidence": 0.9124,
      "box": { "x1": 42, "y1": 18, "x2": 180, "y2": 64 }
    }
  ],
  "annotated_image_base64": "...",
  "model_version": "yolov8n-surface-v1",
  "processing_time_ms": 14.2,
  "message": "Kiểm định bề mặt thành công"
}
```

### 1.4. `POST /v1/inspect-base64`
Nhận diện khuyết tật từ chuỗi ảnh Base64 (`application/json` với `product_code`, `image_base64`, `confidence_threshold`, `enhance_contrast`).

### 1.5. `POST /v1/models/reload`
Nạp lại trọng số `.pt` động từ thư mục `service-python/models/` mà không cần khởi động lại FastAPI.
- **Tham số Form:** `model_path` (ví dụ `best.pt` hoặc `best_gc10.pt`).
- **Response (`200 OK`):** Trả về `success`, `model_loaded`, `model_path` và danh sách `defect_classes` mới.

---

## 2. PHP Web Portal Endpoints (`app-php/public/index.php`)

- `GET index.php?page=ai_health`: Proxy JSON kiểm tra trạng thái FastAPI cho Topbar pill.
- `POST index.php?page=api_camera_scan`: Nhận ảnh chụp từ Camera (`csrf_token` + `surface_image`), lưu vào MySQL + `storage/` và trả JSON kết quả.
- `POST index.php?page=api_camera_live`: Nhận khung hình realtime (`csrf_token` + `surface_image`), gọi FastAPI, xóa file tạm ngay và trả JSON `defects[]` để vẽ `<canvas>` overlay (không ghi vào MySQL).
- `GET index.php?page=export_csv`: Xuất danh sách kiểm định ra CSV (đã làm sạch chống Formula Injection).
- `GET index.php?page=export_active_learning`: Xuất dữ liệu đã QC duyệt ra JSON.
- `GET index.php?page=export_active_learning_yolo`: Xuất dữ liệu đã QC duyệt ra gói `.zip` chuẩn Ultralytics YOLOv8 (`data.yaml`, `images/train/`, `labels/train/`).
- `GET index.php?page=dataset_sample&path=...`: Phục vụ ảnh mẫu an toàn từ `data/datasets/`.
