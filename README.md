# Surface Defect Detection QC System — FIT4111 (Đề tài 23)

**Phiên bản:** `v1.0.0` · **Giấy phép:** [MIT License](LICENSE) · **Đóng góp:** [CONTRIBUTING.md](CONTRIBUTING.md)

Hệ thống **Kiểm định Khuyết tật Bề mặt Sản phẩm Công nghiệp** sử dụng thị giác máy tính (**YOLOv8 + OpenCV + SAHI**) kết hợp nền tảng quản trị chất lượng (**PHP 8 + MySQL 8 + Bootstrap 5 + Alpine.js + Chart.js**).

---

## Mục lục
- [1. Môi trường đã kiểm thử](#1-môi-trường-đã-kiểm-thử)
- [2. Cài đặt từ đầu (từ thư mục trống)](#2-cài-đặt-từ-đầu-từ-thư-mục-trống)
- [3. Khởi động hệ thống (đúng thứ tự)](#3-khởi-động-hệ-thống-đúng-thứ-tự)
- [4. Thử một luồng End-to-End](#4-thử-một-luồng-end-to-end)
- [5. Đánh giá Mô hình AI & 15 lớp khuyết tật](#5-đánh-giá-mô-hình-ai--15-lớp-khuyết-tật)
- [6. Kiểm thử & Tài liệu tham khảo](#6-kiểm-thử--tài-liệu-tham-khảo)
- [7. Tổng hợp Chức năng & Mức độ Hoàn thiện](#7-tổng-hợp-chức-năng--mức-độ-hoàn-thiện-12--12--100)
- [8. Vòng lặp Tự học AI & Tối ưu Thuật toán](#8-vòng-lặp-tự-học-ai--tối-ưu-thuật-toán)

---

## 1. Môi trường đã kiểm thử

| Thành phần | Phiên bản đã chạy thử | Ghi chú |
| :--- | :--- | :--- |
| **PHP** | `8.5.4` (hỗ trợ `>= 8.2`) | Extensions: `pdo_mysql`, `curl`, `mbstring`, `gd`, `zip`, `fileinfo` |
| **Python** | `3.14.4` (hỗ trợ `>= 3.10`) | `fastapi`, `uvicorn`, `ultralytics 8.4.224`, `torch 2.15.0+cu132` |
| **CSDL** | `MySQL 8.0` | Lược đồ `surface_defect_db` (7 bảng, 3 Views, 2 Stored Procedures) |
| **Mô hình AI** | `YOLOv8n` (`best.pt`) | Đặt tại `service-python/models/best.pt` (~`6.5 MB`, 15 lớp) & `best_gc10.pt` (~`6.5 MB`, 10 lớp) |

### Cấu trúc thư mục chính
```text
ptpmmnm/
├── app-php/                 # Web quản trị QC (PHP 8 MVC, Bootstrap 5, Alpine.js, Chart.js)
├── service-python/          # Microservice AI (FastAPI, YOLOv8, SAHI Tiled, Auto-Retrain)
├── database/                # Schema migrations & seed data MySQL 8
├── data/                    # Ảnh mẫu & datasets (NEU-DET, GC10-DET, merged-surface-15)
├── scripts/                 # Script khởi động nhanh (start_qc_station.sh)
├── docs/                    # Tài liệu kiến trúc, API spec, kế hoạch triển khai
└── docker-compose.yml       # Triển khai container hóa (MySQL + Python AI + PHP)
```

---

## 2. Cài đặt từ đầu (từ thư mục trống)

```bash
# 1. Lấy mã nguồn (hoặc theo tag phát hành v1.0.0)
git clone https://github.com/namp12/PTPMMNM-KHMT18-01-NHOM-2.git
cd PTPMMNM-KHMT18-01-NHOM-2

# 2. Cài đặt thư viện Python trong virtualenv
python3 -m venv ~/.venvs/surface-defect
~/.venvs/surface-defect/bin/pip install -r service-python/requirements.txt

# 3. Tạo tệp cấu hình .env (không commit .env lên Git)
# Đặt các biến: DB_HOST, DB_PORT, DB_NAME=surface_defect_db, DB_USER=qc_app, DB_PASS, PYTHON_API_URL=http://127.0.0.1:8000

# 4. Tạo bảng và nạp dữ liệu mẫu MySQL (nếu có tệp SQL cục bộ)
mysql -u qc_app -p surface_defect_db < database/migrations/001_schema.sql
mysql -u qc_app -p surface_defect_db < database/seed/001_seed.sql
```

---

## 3. Khởi động hệ thống (đúng thứ tự)

### Cách A: Chạy trực tiếp trên Ubuntu / WSL2
1. **Khởi động MySQL:** `sudo service mysql start` (dấu hiệu sẵn sàng: cổng `3306` đang `LISTEN`).
2. **Khởi động Python FastAPI:**
   ```bash
   cd service-python
   ~/.venvs/surface-defect/bin/python -m uvicorn app.main:app --host 127.0.0.1 --port 8000
   ```
   - Dấu hiệu sẵn sàng: `Uvicorn running on http://127.0.0.1:8000` và `GET http://127.0.0.1:8000/health` trả `"status":"healthy", "model_loaded":true`.
3. **Khởi động Web PHP:**
   ```bash
   cd app-php/public
   php -S 127.0.0.1:8080
   ```
   - Địa chỉ web: **`http://127.0.0.1:8080/index.php?page=login`** (Topbar hiển thị pill **AI: Online**).

*(Hoặc chạy gộp bằng 1 lệnh từ PowerShell: `wsl -d Ubuntu bash /mnt/d/ptpmmnm/scripts/start_qc_station.sh`.)*

### Cách B: Triển khai bằng Docker Compose
```bash
docker compose up -d --build
```
- **Kiểm tra khi web đã mở nhưng CSDL đang khởi động:**
  ```bash
  docker compose ps
  docker compose logs -f mysql
  ```
  *(Container `qc_php` chỉ khởi chạy sau khi `qc_mysql` và `qc_python_ai` đạt trạng thái `healthy`.)*

---

## 4. Thử một luồng End-to-End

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
- **PHP Tests:** `php app-php/tests/run_tests.php` (**`19 PASS / 0 FAIL`**).
- **Python Tests:** `pytest service-python/tests/test_api.py -v` (**`8 passed`**).
- **Tài liệu chi tiết:** [implementation_plan.md](docs/implementation_plan.md) · [system_requirements.md](docs/system_requirements.md) · [api_spec.md](docs/api_spec.md) · [model_sources.md](docs/model_sources.md) · [deployment_guide.md](docs/deployment_guide.md).

---

## 7. Tổng hợp Chức năng & Mức độ Hoàn thiện (`12 / 12` — `100%`)

| STT | Nhóm chức năng | Trạng thái | Mức độ hoàn thiện | Minh chứng kiểm thử / tệp nguồn |
| :-: | :--- | :---: | :---: | :--- |
| 1 | **Đăng nhập, Đăng xuất & Phân quyền RBAC (3 vai trò)** | Hoàn thành | `100%` | `AuthController.php`, `staff_access.php` (CSRF + BCRYPT + Brute-force lock + Idle timeout 30p) |
| 2 | **Kiểm định ảnh đơn lẻ (Upload + Ngưỡng + CLAHE + SAHI)** | Hoàn thành | `100%` | `InspectionController::create()`, `scan_single.php` |
| 3 | **Kiểm định hàng loạt (tối đa 10 ảnh/lượt)** | Hoàn thành | `100%` | `InspectionController::batchCreate()`, `scan_batch.php` |
| 4 | **Camera Realtime (`Live BBox` + `Auto-Scan` + Motion Gate)** | Hoàn thành | `100%` | `api_camera_live`, `api_camera_scan`, `live_camera_station.php` |
| 5 | **Optical Studio & Sửa nhãn thủ công (`Audit Trail`)** | Hoàn thành | `100%` | `inspection_review.php` (Song song, Thanh kéo Trước/Sau, Zoom, Đánh dấu giả) |
| 6 | **Khoanh vùng lỗi thủ công (`Manual BBox Annotator`)** | Hoàn thành | `100%` | `InspectionController::detail()`, `inspection_review.php` (`MANUAL_BBOX`) |
| 7 | **Xử lý hàng đợi Pending (Đơn lẻ & Hàng loạt)** | Hoàn thành | `100%` | `retry()`, `bulkRetry()`, `inspection_queue.php` |
| 8 | **Quản lý Lô sản xuất, `HOLD` tự động & In biên bản** | Hoàn thành | `100%` | `BatchController.php`, `batch_monitor.php`, `batch_print.php`, `sp_evaluate_batch_hold` |
| 9 | **Dashboard Thống kê & Xuất CSV an toàn** | Hoàn thành | `100%` | `dashboard.php` (4 KPI + 3 biểu đồ Chart.js), `ReportController::exportCsv()` |
| 10 | **Quản lý Mô hình AI, Nạp trọng số động & Dataset Hub** | Hoàn thành | `100%` | `ModelController.php`, `model_registry.php`, `POST /v1/models/reload`, `dataset_sample` |
| 11 | **Active Learning Export (JSON & YOLO `.zip`) & Auto-Retrain** | Hoàn thành | `100%` | `exportActiveLearningJson()`, `triggerAutoRetrain()`, `retrainStatus()` |
| 12 | **Huấn luyện YOLOv8n 15 lớp (`NEU-DET + GC10-DET`) & Docker** | Hoàn thành | `100%` | `best.pt` (`mAP50 = 0.697`), `best_gc10.pt` (`mAP50 = 0.663`), `docker-compose.yml` |

> **Kết quả nghiệm thu tổng thể:** `19/19` PHP tests (`PASS`), `8/8` Python FastAPI tests (`passed`), `24/24` form `POST` có CSRF, toàn bộ `15/15` route web trả về `HTTP 200` không lỗi PHP/SQL.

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
4. **Tự động kích hoạt theo ngưỡng (Auto-Trigger):**
   - Khi số mẫu mới đạt ngưỡng (`>= 20` mẫu), `ModelController::maybeAutoTriggerRetrain()` tự động kích hoạt huấn luyện nền.
5. **SAHI Tiled Inference & Motion Gate:**
   - `detector.detect_tiled()` cắt lát ảnh độ phân giải lớn kèm `IoU NMS` để bắt lỗi siêu nhỏ (`crazing`, `rolled_pit`).
   - `live_camera_station.php` dùng **Frame Differencing** (`64×48`) bỏ qua khung hình tĩnh khi chạy `Auto-Scan`.
