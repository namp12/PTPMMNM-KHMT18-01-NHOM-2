# Đặc tả API Dịch vụ AI Phát hiện Lỗi Bề mặt (`service-python`)

Base URL mặc định: `http://127.0.0.1:8000`

---

## 1. Kiểm tra trạng thái hệ thống (`GET /health`)

Kiểm tra sức khỏe dịch vụ FastAPI và trạng thái nạp mô hình YOLOv8 (`best.pt`).

### Response `200 OK`
```json
{
  "status": "healthy",
  "app_name": "Surface Defect Detection AI Service",
  "version": "1.0.0",
  "model_loaded": false,
  "model_path": "service-python/models/best.pt",
  "defect_classes": [
    "crazing",
    "inclusion",
    "patches",
    "pitted_surface",
    "rolled-in_scale",
    "scratches"
  ]
}
```

---

## 2. Kiểm định bề mặt qua tệp tải lên (`POST /v1/inspect`)

Endpoint chính được `app-php/src/Services/PythonAiClient.php` gọi khi nhân viên QC tải ảnh sản phẩm lên hoặc bấm **Thử lại chấm AI**.

### Request (`multipart/form-data`)
| Tham số | Kiểu dữ liệu | Bắt buộc | Mô tả |
| :--- | :--- | :---: | :--- |
| `file` | File (Binary) | Có | Tệp ảnh bề mặt (`JPG`, `JPEG`, `PNG`, `BMP`) |
| `product_code` | String | Có | Mã nhận diện sản phẩm (không được rỗng) |
| `confidence_threshold` | Float | Không | Ngưỡng tin cậy từ `0.05` đến `0.99` (Mặc định: `0.45`) |
| `enhance_contrast` | Boolean | Không | `true` để chạy bộ lọc CLAHE tăng tương phản trước khi suy luận |

### Ví dụ gọi bằng `curl.exe` (PowerShell)
```powershell
curl.exe -X POST http://127.0.0.1:8000/v1/inspect `
  -F "file=@data/sample/sample_defect_01.jpg" `
  -F "product_code=STEEL-ROLL-002" `
  -F "confidence_threshold=0.45" `
  -F "enhance_contrast=false"
```

---

## 3. Kiểm định bề mặt qua JSON Base64 (`POST /v1/inspect-base64`)

Hỗ trợ gọi trực tiếp bằng tệp JSON mẫu [`data/sample/sample_request.json`](../data/sample/sample_request.json):
```powershell
curl.exe -H "Content-Type: application/json" --data-binary "@data/sample/sample_request.json" http://127.0.0.1:8000/v1/inspect-base64
```

### Response `200 OK`
```json
{
  "success": true,
  "product_code": "DEMO-023",
  "status": "OK",
  "defect_count": 0,
  "max_confidence": 0.0,
  "defects": [],
  "annotated_image_base64": "/9j/4AAQSkZJRgABAQAAAQABAAD...",
  "model_version": "yolov8n-surface-v1",
  "processing_time_ms": 24.5,
  "message": "Kiểm định bề mặt thành công"
}
```

---

## 4. Bảng mã lỗi HTTP chuẩn hóa (kèm trường liên quan)

| Mã lỗi | `error_code` | Ý nghĩa & Trường liên quan (`field`) |
| :--- | :--- | :--- |
| `400 Bad Request` | `INVALID_FILE_TYPE` / `EMPTY_FILE` | `field: "file"` — Tệp ảnh rỗng (0 bytes) hoặc sai định dạng (không phải JPG/PNG/BMP). |
| `422 Unprocessable Entity` | `VALIDATION_ERROR` / `MISSING_FIELD` | Chỉ rõ `field` bị thiếu hoặc rỗng (VD: `file`, `product_code`, `image_base64`). |
| `422 Unprocessable Entity` | `INVALID_RANGE` | `field: "confidence_threshold"` — Giá trị nằm ngoài khoảng `[0.05, 0.99]`. |
| `422 Unprocessable Entity` | `UNDECODABLE_IMAGE` | `field: "file"` hoặc `"image_base64"` — Dữ liệu ảnh bị hỏng không giải mã được bằng OpenCV. |
| `500 Internal Server Error` | `INTERNAL_ERROR` | `field: "server"` — Lỗi nội bộ trong quá trình suy luận mô hình. |
