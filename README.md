# Surface Defect Detection QC System — FIT4111 (Đề tài 23)

**Phiên bản:** `v1.0.0` · **Giấy phép:** [MIT License](LICENSE) · **Đóng góp:** [CONTRIBUTING.md](CONTRIBUTING.md)

Hệ thống **Kiểm định Khuyết tật Bề mặt Sản phẩm Công nghiệp** sử dụng thị giác máy tính (**YOLOv8 + OpenCV + SAHI**) kết hợp nền tảng quản trị chất lượng (**PHP 8 + MySQL 8 + Bootstrap 5 + Alpine.js + Chart.js**).

---

## 1. Hướng dẫn Cài đặt (Từ thư mục trống)

### Bước 1: Clone mã nguồn
```bash
git clone https://github.com/namp12/PTPMMNM-KHMT18-01-NHOM-2.git
cd PTPMMNM-KHMT18-01-NHOM-2
```

### Bước 2: Cài đặt thư viện Python AI
**Trên Windows (PowerShell):**
```powershell
python -m venv service-python\.venv
service-python\.venv\Scripts\pip install -r service-python\requirements.txt
```

**Trên Ubuntu / WSL2:**
```bash
python3 -m venv ~/.venvs/surface-defect
~/.venvs/surface-defect/bin/pip install -r service-python/requirements.txt
```

### Bước 3: Tạo tệp cấu hình `.env` (không commit `.env` lên Git)
Tạo file `.env` ở thư mục gốc dự án:
```env
APP_ENV=development
APP_DEBUG=true
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=surface_defect_db
DB_USER=qc_app
DB_PASS=your_password
PYTHON_API_URL=http://127.0.0.1:8000
MAX_UPLOAD_MB=10
```

### Bước 4: Khởi tạo cơ sở dữ liệu MySQL (nếu có tệp SQL cục bộ)
```bash
mysql -u qc_app -p surface_defect_db < database/migrations/001_schema.sql
mysql -u qc_app -p surface_defect_db < database/seed/001_seed.sql
```

---

## 2. Hướng dẫn Chạy Hệ thống (Đúng thứ tự)

### Cách A: Chạy bằng Docker Compose (Nhanh nhất)
```bash
docker compose up -d --build
docker compose ps
```
*(Container `qc_php` chỉ khởi chạy sau khi `qc_mysql` và `qc_python_ai` đạt trạng thái `healthy`. Xem log DB khi cần: `docker compose logs -f mysql`.)*

### Cách B: Chạy trực tiếp trên Windows (PowerShell)
1. **Bật MySQL / MariaDB** trên cổng `3306`.
2. **Terminal 1 — Chạy Python FastAPI AI:**
   ```powershell
   cd service-python
   .\.venv\Scripts\python.exe -m uvicorn app.main:app --host 127.0.0.1 --port 8000
   ```
   - Kiểm tra sẵn sàng: `http://127.0.0.1:8000/health` trả `"status":"healthy", "model_loaded":true`.
3. **Terminal 2 — Chạy Web PHP QC:**
   ```powershell
   cd app-php\public
   php -S 127.0.0.1:8080
   ```
   *(Hoặc chạy nhanh bằng file `scripts\run_all.bat` nếu `php` và `uvicorn` đã có trong `PATH`.)*

### Cách C: Chạy trực tiếp trên Ubuntu / WSL2
1. **Khởi động MySQL:** `sudo service mysql start` (cổng `3306` đang `LISTEN`).
2. **Khởi động Python FastAPI:**
   ```bash
   cd service-python
   ~/.venvs/surface-defect/bin/python -m uvicorn app.main:app --host 127.0.0.1 --port 8000
   ```
3. **Khởi động Web PHP:**
   ```bash
   cd app-php/public
   php -S 127.0.0.1:8080
   ```
*(Hoặc chạy gộp bằng 1 lệnh: `bash scripts/start_qc_station.sh`.)*

### Truy cập sau khi khởi động
- **Web Trạm QC:** `http://127.0.0.1:8080/index.php?page=login` *(Topbar hiển thị pill **AI: Online**)*
- **Swagger API AI:** `http://127.0.0.1:8000/docs`
- **Health Check AI:** `http://127.0.0.1:8000/health`
- **Tài khoản mẫu (mật khẩu chung `password`):** `qc_operator` · `qc_lead` · `qa_manager` · `admin`

---

## Mục lục
- [1. Hướng dẫn Cài đặt (Từ thư mục trống)](#1-hướng-dẫn-cài-đặt-từ-thư-mục-trống)
- [2. Hướng dẫn Chạy Hệ thống (Đúng thứ tự)](#2-hướng-dẫn-chạy-hệ-thống-đúng-thứ-tự)
- [3. Thử một luồng End-to-End](#3-thử-một-luồng-end-to-end)
- [4. Môi trường đã kiểm thử & Cấu trúc thư mục](#4-môi-trường-đã-kiểm-thử--cấu-trúc-thư-mục)
- [5. Đánh giá Mô hình AI & 15 lớp khuyết tật](#5-đánh-giá-mô-hình-ai--15-lớp-khuyết-tật)
- [6. Kiểm thử & Tài liệu tham khảo](#6-kiểm-thử--tài-liệu-tham-khảo)
- [7. Tổng hợp Chức năng & Mức độ Hoàn thiện](#7-tổng-hợp-chức-năng--mức-độ-hoàn-thiện-12--12--100)
- [8. Vòng lặp Tự học AI & Tối ưu Thuật toán](#8-vòng-lặp-tự-học-ai--tối-ưu-thuật-toán)

---

## 3. Thử một luồng End-to-End

1. **Đăng nhập Web:** Mở `http://127.0.0.1:8080/index.php?page=login`, dùng tài khoản mẫu (mật khẩu chung `password`):
   - `qc_operator` (Nhân viên kiểm định) · `qc_lead` (Trưởng nhóm duyệt) · `admin` (Quản trị).
2. **Kiểm định ảnh mẫu:** Vào **Kiểm định đơn lẻ** → nhập mã sản phẩm `DEMO-023`, chọn ảnh `data/sample/sample_defect_01.jpg` → bấm **Gửi AI phân tích & Lưu kết quả**.
   - **Kết quả trên màn hình:** Trạng thái `DEFECT`, hiển thị ảnh khoanh vùng, bảng tọa độ lỗi, thanh kéo Trước/Sau và form sửa nhãn thủ công.
3. **Thử gọi API Python trực tiếp từ PowerShell:**
   ```powershell
   curl.exe -F "product_code=DEMO-023" -F "confidence_threshold=0.45" -F "file=@data/sample/sample_defect_01.jpg" http://127.0.0.1:8000/v1/inspect
   ```
4. **Xuất & kiểm tra CSV:** Vào **Lịch sử kiểm định** → bấm **Xuất CSV**, mở bằng Excel/LibreOffice Calc để đối chiếu mã sản phẩm với bộ lọc đang chọn.

---

## 4. Môi trường đã kiểm thử & Cấu trúc thư mục

| Thành phần | Phiên bản đã chạy thử | Ghi chú |
| :--- | :--- | :--- |
| **PHP** | `8.3` – `8.5.4` (hỗ trợ `>= 8.2`) | Extensions: `pdo_mysql`, `curl`, `mbstring`, `gd`, `zip`, `fileinfo` |
| **Python** | `3.12` – `3.14.4` (hỗ trợ `>= 3.10`) | `fastapi`, `uvicorn`, `ultralytics`, `torch`, `opencv-python-headless` |
| **CSDL** | `MySQL 8.0` / `MariaDB 11.4` | Lược đồ `surface_defect_db` (7 bảng, 3 Views, 2 Stored Procedures) |
| **Mô hình AI** | `YOLOv8n` (`best.pt`) | Đặt tại `service-python/models/best.pt` (~`6.5 MB`, 15 lớp) & `best_gc10.pt` (~`6.5 MB`, 10 lớp) |

### Cấu trúc thư mục chính
```text
PTPMMNM-KHMT18-01-NHOM-2/
├── app-php/                 # Web quản trị QC (PHP 8 MVC, Bootstrap 5, Alpine.js, Chart.js)
├── service-python/          # Microservice AI (FastAPI, YOLOv8, WBF/TTA/SAHI, Auto-Retrain)
├── database/                # Schema migrations & seed data MySQL 8
├── data/                    # Ảnh mẫu & datasets (NEU-DET, GC10-DET, merged-surface-15)
├── docker/                  # Cấu hình Nginx Gateway, PHP-FPM & Python non-root container
├── scripts/                 # Script khởi động nhanh (run_all.bat, start_qc_station.sh)
├── skills/                  # Kho skills hỗ trợ phát triển & vận hành
├── docs/                    # Tài liệu kiến trúc, API spec, kế hoạch triển khai
└── docker-compose.yml       # Triển khai container hóa (Nginx + PHP + Python AI + MySQL)
```

---

## 5. Đánh giá Mô hình AI & 15 lớp khuyết tật

- **Nguồn dữ liệu:** Gộp từ **NEU-DET** (`KeenForgeAI/NEU-DET-corrected`, 6 lớp) và **GC10-DET** (`dronefreak/GC10-DET`, 10 lớp) thành **15 lớp thống nhất** ([merge_datasets.py](service-python/merge_datasets.py)).
- **Cách chia tập:** `3.277` ảnh Train (`NEU 1.437 + GC10 1.840`) / `410` ảnh Validation (`NEU 180 + GC10 230`).
- **Lệnh huấn luyện & đánh giá:**
  ```bash
  ~/.venvs/surface-defect/bin/python service-python/train_surface_detector.py --data data/datasets/merged-surface-15/data.yaml --epochs 35 --imgsz 640
  ```
- **So sánh kết quả:**
  - **Baseline đơn giản (OpenCV heuristic):** Chỉ dựa vào ngưỡng độ sáng/contour, không phân loại được tên 15 loại lỗi công nghiệp.
  - **YOLOv8n (15 lớp trên RTX 3050):** **`mAP50 = 0.697`**, Precision `0.682`, Recall `0.664`, tốc độ `2.4 ms/ảnh` (nổi bật: `punching_hole 0.939`, `scratches 0.935`, `crescent_gap 0.932`, `patches 0.924`).
- **Ví dụ trường hợp mô hình dễ đoán sai:** Lớp `rolled_pit` chỉ có `2` ảnh / `7` nhãn trong tập validation của GC10-DET (`mAP50 = 0.120`) và lớp `crazing` có các vết nứt rất mảnh dễ bị bỏ sót khi ảnh thiếu sáng nếu không bật **CLAHE** hoặc **Quét siêu chi tiết (SAHI Tiled)**.

<details>
<summary><strong>Xem danh sách 15 lớp khuyết tật bề mặt được hỗ trợ</strong></summary>

| ID | Tên lớp | Mô tả tiếng Việt |
| :-: | :--- | :--- |
| `0` | `crazing` | Vết nứt rạn / nứt chân chim |
| `1` | `inclusion` | Tạp chất lẫn trên bề mặt (NEU) |
| `2` | `patches` | Vết ố / mảng bám bề mặt |
| `3` | `pitted_surface` | Bề mặt bị rỗ / lỗ khí |
| `4` | `rolled_in_scale` | Vảy cán ép vào bề mặt |
| `5` | `scratches` | Vết trầy xước |
| `6` | `crease` | Nếp gấp / vết nhăn kim loại |
| `7` | `crescent_gap` | Khuyết tật mép hình lưỡi liềm |
| `8` | `inclusion_gc10` | Tạp chất / xỉ cán (GC10) |
| `9` | `oil_spot` | Vết dầu loang |
| `10` | `punching` | Lỗi đột lỗ / thủng |
| `11` | `rolled_pit` | Lỗ rỗ do trục cán |
| `12` | `silk_spot` | Vết xước mảnh dạng sợi |
| `13` | `waist_folding` | Nếp gấp ngang thân tấm |
| `14` | `water_spot` | Vết nước / đọng ẩm |

</details>

---

## 6. Kiểm thử & Tài liệu tham khảo
- **PHP Tests:** `php app-php/tests/run_tests.php` (**`34 PASS / 0 FAIL`**).
- **Chạy Migration có phiên bản:** `php scripts/migrate_db.php` (`001_schema.sql` &rarr; `004_qms_phase1_foundation.sql`).
- **Python Tests:** `pytest service-python/tests/ -v`.
- **Tài liệu chi tiết:** [data_dictionary.md](docs/data_dictionary.md) · [quality_workflow.md](docs/quality_workflow.md) · [ai_validation_report.md](docs/ai_validation_report.md) · [service-python/README.md](service-python/README.md) · [app-php/README.md](app-php/README.md) · [api_spec.md](docs/api_spec.md) · [deployment_guide.md](docs/deployment_guide.md).

---

## 7. Tổng hợp Chức năng & Mức độ Hoàn thiện (core QC + QMS pilot)

| STT | Nhóm chức năng | Trạng thái | Mức độ hoàn thiện | Minh chứng kiểm thử / tệp nguồn |
| :-: | :--- | :---: | :---: | :--- |
| 1 | **Đăng nhập, Đăng xuất & Phân quyền RBAC (3 vai trò)** | Hoàn thành | `100%` | `AuthController.php`, `staff_access.php` (CSRF + BCRYPT + Brute-force lock + Idle timeout 30p) |
| 2 | **Kiểm định ảnh đơn lẻ (Upload + Ngưỡng + CLAHE + SAHI)** | Hoàn thành | `100%` | `InspectionController::create()`, `scan_single.php` |
| 3 | **Kiểm định hàng loạt (tối đa 10 ảnh/lượt)** | Hoàn thành | `100%` | `InspectionController::batchCreate()`, `scan_batch.php` |
| 4 | **Camera Realtime (`Live BBox` + `Auto-Scan` + Motion Gate)** | Hoàn thành | `100%` | `api_camera_live`, `api_camera_scan`, `live_camera_station.php` |
| 5 | **Optical Studio & Sửa nhãn thủ công (`Audit Trail`)** | Hoàn thành | `100%` | `inspection_review.php` (Song song, Thanh kéo Trước/Sau, Zoom, Đánh dấu giả) |
| 6 | **Khoanh vùng lỗi thủ công (`Manual BBox Annotator`)** | Hoàn thành | `100%` | `InspectionController::detail()`, `inspection_review.php` (`MANUAL_BBOX`) |
| 7 | **Xử lý hàng đợi Pending (Đơn lẻ & Hàng loạt)** | Hoàn thành | `100%` | `retry()`, `bulkRetry()`, `inspection_queue.php` |
| 8 | **Quản lý Lô QMS, Tách/Gộp Lô, 5 Biểu đồ & So sánh 2 Lô** | Hoàn thành | `100%` | `BatchController.php`, `batch_detail.php`, `batch_lineages`, `batch_audit_logs` |
| 9 | **Dashboard Thống kê & Xuất CSV an toàn** | Hoàn thành | `100%` | `dashboard.php` (4 KPI + 3 biểu đồ Chart.js), `ReportController::exportCsv()` |
| 10 | **Quản lý Mô hình AI, Nạp trọng số động & Dataset Hub** | Hoàn thành | `100%` | `ModelController.php`, `model_registry.php`, `POST /v1/models/reload`, `dataset_sample` |
| 11 | **Active Learning Export (JSON & YOLO `.zip`) & Auto-Retrain** | Hoàn thành | `100%` | `exportActiveLearningJson()`, `triggerAutoRetrain()`, `retrainStatus()` |
| 12 | **Huấn luyện YOLOv8n 15 lớp (`NEU-DET + GC10-DET`) & Docker** | Hoàn thành | `100%` | `best.pt` (`mAP50 = 0.697`), `best_gc10.pt` (`mAP50 = 0.663`), `docker-compose.yml` |
| 13 | **QMS Giai đoạn 1: Khóa Storage SHA-256, Standards Rules, NCR/MRB/Rework & E-Signature 3 cấp** | Hoàn thành | `100%` | `004_qms_phase1_foundation.sql`, `EvidenceStorage`, `StandardEvaluator`, `ApprovalService`, `ncr.php`, `standards.php` |

> **Kết quả kiểm chứng hiện tại:** `22/22` PHP smoke tests (`PASS`) khi chạy trên môi trường có MySQL; PHP lint toàn bộ source và Docker Compose config đã kiểm tra. QMS pilot cần chạy migration 003 trên database đích trước khi dùng route `ncr`.

---

## 8. Vòng lặp Tự học AI & Tối ưu Thuật toán

Hệ thống hỗ trợ AI tự học liên tục từ dữ liệu thực tế đã được QC xác nhận và tích hợp các thuật toán tối ưu:

1. **Đóng gói dữ liệu phân tầng (Stratified Split 80/20) & Uncertainty Sampling:**
   - `ModelRegistryModel::getVerifiedActiveLearningSamples()` ưu tiên các mẫu có độ tin cậy vùng lưỡng lự (`0.35 ≤ confidence ≤ 0.65`).
   - `ModelController::triggerAutoRetrain()` gom ảnh & nhãn YOLO từ các ca đã xác nhận, chia đều `train/val` theo từng loại lỗi.
2. **Huấn luyện nền & Tiến độ realtime:**
   - Python FastAPI (`POST /v1/retrain`, `GET /v1/retrain/status`) fine-tune từ `best.pt` trên `threading.Thread`, cập nhật `%` tiến độ theo từng epoch (`on_train_epoch_end`).
3. **Auto-Evaluate Guard, Nạp nóng & Tự động đăng ký:**
   - So sánh `mAP50` mới với mô hình hiện tại trước khi nạp nóng (`detector.reload`); nếu đạt chuẩn, tự động lưu `models/best_al_<timestamp>.pt`, ghi vào `model_registry` và vẽ biểu đồ tiến hóa `mAP50` (`Chart.js`).
4. **Kích hoạt huấn luyện có chủ đích:**
   - Huấn luyện lại chỉ bắt đầu từ thao tác POST có xác thực và CSRF; mở trang Model Registry không tự chạy training.
5. **WBF+IOS, TTA, Multi-Model Ensemble, Hybrid SAHI & Motion Gate:**
   - `detector.py` hỗ trợ `Weighted Box Fusion`, `IOS containment merging`, `TTA 3 góc nhìn`, `Ensemble` đa mô hình `.pt` và `Hybrid SAHI Tiled Inference` để bắt lỗi siêu nhỏ (`crazing`, `rolled_pit`).
   - `live_camera_station.php` dùng **Frame Differencing** (`64×48`) bỏ qua khung hình tĩnh khi chạy `Auto-Scan`.
