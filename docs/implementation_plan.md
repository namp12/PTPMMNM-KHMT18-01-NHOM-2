# Kế hoạch Thực hiện & Đặc tả Hệ thống Chi tiết — BTL FIT4111 (Đề tài 23)

**Tên đề tài:** Hệ thống Kiểm định Khuyết tật Bề mặt Sản phẩm bằng Thị giác Máy tính (**Surface Defect Detection QC System**)  
**Môn học:** Phát triển Phần mềm Mã nguồn mở (`FIT4111`) — Nhóm 2  
**Kiến trúc tổng thể:** Hybrid Web Portal (**PHP 8 + MySQL 8**) kết hợp AI Microservice (**Python FastAPI + Ultralytics YOLOv8 / OpenCV**) và đóng gói **Docker Compose**.

---

## 1. Bối cảnh Bài toán & Mục tiêu Hệ thống

Trong dây chuyền sản xuất công nghiệp (đặc biệt là thép cán nóng/nguội và bề mặt kim loại), việc kiểm tra ngoại quan bằng mắt thường dễ bỏ sót lỗi nhỏ, thiếu nhất quán giữa các ca làm việc và khó lưu vết truy xuất nguồn gốc.

Hệ thống **Surface Defect Detection QC** giải quyết bài toán trên với các mục tiêu cốt lõi:
1. **Tự động nhận diện & khoanh vùng lỗi** theo thời gian thực qua ảnh chụp hoặc luồng Camera băng chuyền.
2. **Chuẩn hóa 6 nhóm khuyết tật công nghiệp** theo bộ chuẩn **NEU-DET**:

| STT | Mã lỗi (`defect_code`) | Tên tiếng Việt | Mô tả đặc trưng |
| :-: | :--- | :--- | :--- |
| 1 | `crazing` | Vết rạn / nứt chân chim | Mạng lưới vết nứt mảnh đan xen trên bề mặt |
| 2 | `inclusion` | Tạp chất / đốm lạ | Hạt tạp chất sẫm màu lẫn trong vật liệu |
| 3 | `patches` | Mảng bám / biến màu | Vùng bề mặt bị ố màu, oxy hóa hoặc bám bẩn diện rộng |
| 4 | `pitted_surface` | Rỗ bề mặt | Cụm lỗ rỗ li ti phân bố cục bộ hoặc rải rác |
| 5 | `rolled-in_scale` | Vảy cán / oxit bề mặt | Dải vảy oxit bị ép lún vào bề mặt khi cán |
| 6 | `scratches` | Vết cào / xước | Đường xước thẳng hoặc cong sắc cạnh |

3. **Kiểm soát chất lượng khép kín (Human-in-the-loop):** Cho phép nhân viên QC đối chiếu ảnh gốc – ảnh AI, đánh dấu dương tính giả (*False Positive*), ghi đè kết luận kèm lý do (Audit Trail), tự động tạm giữ lô (`HOLD`) khi tỷ lệ lỗi vượt ngưỡng, và xuất lại tập dữ liệu chuẩn **YOLOv8 `.zip`** để tái huấn luyện mô hình.

---

## 2. Sơ đồ Kiến trúc & Luồng Xử lý Dữ liệu

### 2.1. Kiến trúc Triển khai (Docker & Hybrid Services)

```mermaid
flowchart LR
    User["Trình duyệt QC / Camera Trạm"] -->|HTTP/HTTPS :8080| Nginx["Nginx Reverse Proxy (qc-gateway.conf)"]
    Nginx -->|FastCGI :9000| PHP["PHP 8.3-FPM (app-php)"]
    Nginx -->|Static & Storage| VolImg[("Shared Storage: uploads/ & results/")]

    PHP -->|"PDO :3306"| MySQL[("MySQL 8.0 (surface_defect_db)")]
    PHP -->|"HTTP + X-API-Key :8000"| AI["FastAPI + YOLOv8 (service-python)"]

    AI -->|"CUDA / RTX GPU"| Weights[("Weights: models/best.pt")]
    AI -->|"Annotate BBox"| VolImg
```

### 2.2. Luồng Kiểm định Một Sản phẩm

```mermaid
sequenceDiagram
    participant QC as Nhân viên QC
    participant PHP as Web Portal (PHP)
    participant DB as MySQL
    participant AI as FastAPI + YOLOv8

    QC->>PHP: Tải ảnh / Chụp Camera + Mã SP + Mã lô
    PHP->>PHP: Kiểm tra CSRF, MIME type, kích thước file
    PHP->>DB: Tạo bản ghi PENDING + log UPLOAD_IMAGE
    PHP->>AI: POST /v1/inspect (ảnh, threshold, CLAHE)
    AI->>AI: Tiền xử lý CLAHE (nếu bật) + suy luận YOLOv8
    AI-->>PHP: Trả về status, defects[], annotated_image_base64, latency_ms
    PHP->>DB: Lưu ảnh kết quả, cập nhật product_inspections & inspection_defects
    PHP-->>QC: Hiển thị Optical Studio (Song song / Thanh kéo Trước-Sau)
```

---

## 3. Thiết kế Cơ sở Dữ liệu (`surface_defect_db`)

Hệ thống sử dụng **7 bảng chính**, **3 Views** và **2 Stored Procedures**:

### 3.1. Các bảng dữ liệu
1. **`users`**: Lưu tài khoản đăng nhập, họ tên, mật khẩu băm `BCRYPT`, vai trò (`qc_operator`, `qc_lead`, `admin`), trạng thái hoạt động (`is_active`).
2. **`defect_catalog`**: Danh mục chuẩn hóa 6 mã lỗi NEU-DET kèm `display_name_vi`, mô tả kỹ thuật, mức độ nghiêm trọng (`severity_level`) và khuyến nghị xử lý.
3. **`production_batches`**: Quản lý lô sản xuất (`batch_no`, `material_type`, `production_line`, `shift_code`, `target_quantity`, `status`: `IN_PROGRESS` / `COMPLETED` / `HOLD`).
4. **`model_registry`**: Theo dõi các phiên bản mô hình AI (`model_version`, `architecture`, `dataset_name`, `map50`, `default_conf_threshold`, `weights_path`, `is_active`).
5. **`product_inspections`**: Bảng trung tâm lưu từng lượt kiểm định (`product_code`, `batch_no`, `original_image`, `result_image`, `ai_status`, `final_status`, `defect_count`, `confidence_score`, `processing_time_ms`, `model_version`, `operator_id`, `reviewer_id`).
6. **`inspection_defects`**: Lưu chi tiết từng vùng khuyết tật đã chuẩn hóa (`inspection_id`, `defect_code`, `confidence`, `bbox_x1..y2`, `area_px`, `is_false_positive`).
7. **`inspection_history`**: Nhật ký kiểm toán (Audit Log) ghi lại mọi hành động (`UPLOAD_IMAGE`, `AI_INSPECT`, `MANUAL_OVERRIDE`, `RETRY_AI`, `TOGGLE_FALSE_POSITIVE`).

### 3.2. Views & Stored Procedures
- **Views:** Tổng hợp hiệu suất theo Lô (`pass_rate_pct`), thống kê tần suất 6 loại khuyết tật, và thống kê hoạt động nhân viên QC.
- **`sp_evaluate_batch_hold(batch_no, max_defect_pct)`:** Tính tỷ lệ lỗi thực tế của lô và tự động chuyển trạng thái lô sang `HOLD` nếu vượt ngưỡng cho phép.
- **`sp_get_daily_qc_report()`:** Trả về xu hướng đạt/lỗi theo ngày trong 14 ngày gần nhất phục vụ biểu đồ Dashboard.

---

## 4. Đặc tả AI Microservice (`service-python`) & Huấn luyện Mô hình

### 4.1. Các API Endpoint chính
- `GET /health`: Trả về `status`, `model_loaded` (`true` khi đã nạp `best.pt`), `model_path` và danh sách `defect_classes`.
- `GET /v1/classes`: Trả về danh sách lớp lỗi mà mô hình đang hỗ trợ.
- `POST /v1/inspect`: Nhận `multipart/form-data` (`file`, `product_code`, `confidence_threshold`, `enhance_contrast`), trả về kết luận `OK`/`DEFECT`, danh sách `defects` kèm bounding box và ảnh đã vẽ khung dạng Base64.
- `POST /v1/inspect-base64`: Hỗ trợ gửi ảnh dạng chuỗi Base64 JSON.

### 4.2. Bộ dữ liệu & Kết quả Huấn luyện
- **Dataset đã tải cục bộ (`data/datasets/`, loại trừ khỏi Git):**
  1. **NEU-DET** (`data/datasets/neu-det-yolo`): `5.399` tệp chuẩn YOLO cho 6 lớp lỗi thép cán.
  2. **GC10-DET** (`data/datasets/gc10-det`): `4.609` tệp chuẩn YOLO cho 10 lớp lỗi bề mặt kim loại mở rộng.
- **Kết quả huấn luyện thực tế (`train_surface_detector.py`):**
  - Phần cứng: **NVIDIA GeForce RTX 3050 6GB Laptop GPU** (`CUDA:0`).
  - Cấu hình: `yolov8n.pt`, `50 epochs`, `imgsz=640`, `batch=16` (`0.190 giờ`).
  - Kết quả validation (`180` ảnh / `441` nhãn lỗi): **`mAP50 = 0.767`**, Precision `0.711`, Recall `0.736`, tốc độ suy luận **`2.8 ms/ảnh`**.
  - Trọng số đầu ra lưu tại `service-python/models/best.pt` (`6.5 MB`).

---

## 5. Đặc tả Web Portal (`app-php`) & Phân quyền

### 5.1. Ma trận Phân quyền
| Chức năng | `qc_operator` | `qc_lead` | `admin` |
| :--- | :---: | :---: | :---: |
| Xem Dashboard, Lịch sử, Chi tiết, In phiếu | ✓ | ✓ | ✓ |
| Kiểm định đơn lẻ, Hàng loạt, Camera Realtime | ✓ | ✓ | ✓ |
| Sửa nhãn thủ công, Đánh dấu dương tính giả | ✓ | ✓ | ✓ |
| Tạo lô, Check ngưỡng HOLD, In biên bản lô | ✓ | ✓ | ✓ |
| Đăng ký / Cập nhật cấu hình mô hình AI | ✗ | ✓ | ✓ |
| Quản lý tài khoản, Khóa/Mở, Đặt lại mật khẩu | ✗ | ✗ | ✓ |

### 5.2. Các màn hình & Route chính (`app-php/public/index.php`)
- `login` / `logout`: Đăng nhập bảo mật, đăng xuất `POST` kèm CSRF.
- `dashboard`: 4 KPI cards + 3 biểu đồ Chart.js (Chất lượng theo Lô, Phân bố 6 lỗi, Xu hướng 14 ngày) + bảng hoạt động gần nhất.
- `inspection`: Lọc theo trạng thái (`OK`, `DEFECT`, `PENDING`), tìm kiếm theo mã SP/lô/ghi chú, xem nhanh modal, **Thử lại Pending hàng loạt (`inspection_bulk_retry`)**, xuất CSV (`export_csv`).
- `inspection_create` (`scan_single.php`): Dropzone kéo thả, chỉnh ngưỡng AI, bật CLAHE.
- `inspection_batch` (`scan_batch.php`): Upload tối đa 10 ảnh/lượt và bảng tổng hợp kết quả.
- `inspection_camera` (`live_camera_station.php`): Chụp từ webcam/camera công nghiệp, **Auto-Scan (`2s/3s/5s`)**, âm báo lỗi Web Audio API, lịch sử 5 ảnh vừa quét.
- `inspection_detail` (`inspection_review.php`) & `inspection_print` (`qc_certificate_print.php`): Optical Studio (Song song, Thanh kéo Trước/Sau, Zoom), bảng lỗi chuẩn hóa, timeline Audit Log, form ghi đè nhãn, form chạy lại AI và mẫu in phiếu QC.
- `batches` (`batch_monitor.php`) & `batch_print` (`batch_print.php`): Quản lý tiến độ lô, đánh giá ngưỡng HOLD, in biên bản nghiệm thu cả lô.
- `models` (`model_registry.php`): Quản lý `model_registry`, **Kho Dataset cục bộ (`dataset_sample`)**, xuất Active Learning JSON (`export_active_learning`) và xuất gói **YOLO `.zip` (`export_active_learning_yolo`)**.
- `users` (`staff_access.php`): Quản trị nhân sự (chỉ `admin`).

---

## 6. Bảo mật & Vận hành

- **Chống CSRF:** 100% biểu mẫu `POST` (18/18 form) sử dụng `SecurityHelper::csrfField()` và kiểm tra `verifyCsrfToken()`.
- **Chống SQL Injection & XSS:** Toàn bộ truy vấn dùng PDO Prepared Statements; toàn bộ dữ liệu xuất ra HTML dùng `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- **Chống CSV Formula Injection:** `SecurityHelper::sanitizeCsvCell()` vô hiệu hóa các ký tự đầu dòng `=`, `+`, `-`, `@`.
- **An toàn tệp tin & bí mật:** Kiểm tra MIME thực tế (`finfo`), giới hạn kích thước upload, chặn đường dẫn traversal (`realpath` check ở `dataset_sample` & `export_active_learning_yolo`); `.env`, `database/`, `data/datasets/` bị chặn hoàn toàn trong `.gitignore`.

---

## 7. Kiểm thử & Triển khai

### 7.1. Chạy phát triển trên Ubuntu / WSL2
```bash
bash scripts/start_qc_station.sh
```
- Web QC: `http://127.0.0.1:8080`
- FastAPI Swagger: `http://127.0.0.1:8000/docs`

### 7.2. Triển khai Production bằng Docker Compose
```bash
docker compose up -d --build
```
- Mở duy nhất cổng `8080` qua Nginx (`qc-gateway.conf`), giữ kín `mysql:3306` và `python-ai:8000` trong mạng nội bộ Docker.

### 7.3. Tiêu chí nghiệm thu kiểm thử
- `php -l` trên toàn bộ mã nguồn PHP: 0 lỗi cú pháp.
- `php app-php/tests/run_tests.php`: **`19 PASS / 0 FAIL`**.
- `pytest service-python/tests/test_api.py -v`: **`8 passed`**.
- Kiểm tra live HTTP với `display_errors=1`, `E_ALL`: toàn bộ các route chính trả về **HTTP 200**, không có `Warning`/`Notice`/`Fatal error`/`SQLSTATE`.
