# Surface Defect Detection QC System — FIT4111 (Đề tài 23)

**Phiên bản:** `v1.2.0` · **Giấy phép:** [MIT License](LICENSE) · **Đóng góp:** [CONTRIBUTING.md](CONTRIBUTING.md)

Hệ thống **Kiểm định Khuyết tật Bề mặt Sản phẩm Công nghiệp** sử dụng thị giác máy tính & học sâu (**YOLOv8 + Weighted Box Fusion + OpenCV**) kết hợp nền tảng quản trị chất lượng & tự học khép kín (**PHP 8 + MySQL 8 + Bootstrap 5 + Alpine.js + Chart.js**).

> **Tài liệu từng phân hệ:**
> - Microservice AI Python: [service-python/README.md](service-python/README.md) · Trọng số mô hình: [service-python/models/README.md](service-python/models/README.md)
> - Cổng thông tin Web QC PHP: [app-php/README.md](app-php/README.md)
> - Đặc tả API & Thiết kế: [docs/api_spec.md](docs/api_spec.md) · [docs/system_requirements.md](docs/system_requirements.md) · [docs/deployment_guide.md](docs/deployment_guide.md) · [docs/model_sources.md](docs/model_sources.md)

---

## 2. Kiến trúc Tổng thể & Cấu trúc Thư mục

```text
PTPMMNM-KHMT18-01-NHOM-2/
├── app-php/                    # Cổng quản trị chất lượng QC (PHP 8 MVC + Bootstrap 5 + Alpine.js)
│   ├── public/                 # Front-controller duy nhất (index.php) & storage ảnh kiểm định
│   ├── src/                    # Config, Controllers, Models, Services (PythonAiClient, SecurityHelper)
│   └── templates/              # Giao diện Dashboard, Optical Studio, Camera Realtime, Model Registry
├── service-python/             # Microservice AI Suy luận & Tự học (FastAPI + YOLOv8 + OpenCV)
│   ├── app/                    # detector.py (WBF/TTA/SAHI/Ensemble), preprocess.py, main.py, schemas.py
│   ├── models/                 # Trọng số best.pt (15 lớp NEU+GC10), best_gc10.pt (10 lớp), best_al_*.pt
│   ├── train/                  # Kịch bản gộp dataset, chia tập chống data leakage & huấn luyện YOLOv8
│   └── tests/                  # Bộ unit test API, thuật toán Detector, Tính năng AI & Bảo mật
├── docker/                     # Cấu hình đóng gói Nginx Gateway, PHP-FPM 8.3 & Python 3.11 non-root
├── docs/                       # Đặc tả API, yêu cầu hệ thống, nguồn mô hình & hướng dẫn triển khai
├── scripts/                    # Script khởi động nhanh trạm QC trên Windows / Linux / WSL2
└── docker-compose.yml          # Điều phối 4 container: qc_nginx, qc_php, qc_python_ai, qc_mysql
```

---

## 3. Môi trường đã kiểm thử

| Thành phần | Phiên bản hỗ trợ | Ghi chú kỹ thuật |
| :--- | :--- | :--- |
| **PHP** | `>= 8.2` (đã test `8.3` – `8.5`) | Extensions: `pdo_mysql`, `curl`, `mbstring`, `gd`, `zip`, `fileinfo` |
| **Python** | `>= 3.10` (đã test `3.11` – `3.14`) | `fastapi`, `uvicorn`, `ultralytics`, `opencv-python-headless`, `numpy`, `pillow` |
| **CSDL** | `MySQL 8.0` | Lược đồ `surface_defect_db` (7 bảng, 3 Views, 2 Stored Procedures) |
| **Mô hình AI** | `YOLOv8n` (`best.pt`, `best_gc10.pt`) | `best.pt` (~`6.5 MB`, 15 lớp NEU-DET + GC10-DET) & `best_gc10.pt` (10 lớp GC10-DET) |

---

---

## 1. Cài đặt & Khởi động Hệ thống

### 1.1. Cài đặt từ đầu
```bash
# 1. Sao chép mã nguồn
git clone https://github.com/namp12/PTPMMNM-KHMT18-01-NHOM-2.git
cd PTPMMNM-KHMT18-01-NHOM-2

# 2. Cài đặt môi trường ảo Python
python3 -m venv ~/.venvs/surface-defect
~/.venvs/surface-defect/bin/pip install -r service-python/requirements.txt

# 3. Khởi tạo cơ sở dữ liệu MySQL
mysql -u qc_app -p surface_defect_db < database/migrations/001_schema.sql
mysql -u qc_app -p surface_defect_db < database/seed/001_seed.sql
```

### 1.2. Biến môi trường cấu hình (`.env`)

| Biến môi trường | Mặc định | Mô tả |
| :--- | :--- | :--- |
| `DB_HOST` / `DB_PORT` / `DB_NAME` | `127.0.0.1` / `3306` / `surface_defect_db` | Kết nối MySQL 8 cho ứng dụng PHP |
| `DB_USER` / `DB_PASS` | `root` / *(trống)* | Tài khoản truy cập MySQL |
| `PYTHON_API_URL` | `http://127.0.0.1:8000` | Địa chỉ nội bộ của dịch vụ Python FastAPI |
| `AI_API_KEY` | *(tùy chọn, bật sẵn trên Docker)* | Khóa xác thực nội bộ qua header `X-API-Key` |
| `CONFIDENCE_THRESHOLD` / `IOU_THRESHOLD` | `0.45` / `0.50` | Ngưỡng tin cậy và ngưỡng gộp hộp mặc định |
| `RATE_LIMIT_PER_MINUTE` | `120` | Giới hạn request/phút theo IP trên dịch vụ AI |
| `MAX_UPLOAD_MB` / `MAX_IMAGE_PIXELS` | `10` / `25000000` | Chống DoS tải tệp lớn & Image Decompression Bomb (25 MP) |
| `CERT_SIGNING_SECRET` | *(tự sinh khóa 256-bit nếu trống)* | Khóa bí mật ký số `HMAC-SHA256` trên Phiếu kiểm định QC |
| `HOLD_WEBHOOK_URL` / `HOLD_WEBHOOK_SECRET` | *(tùy chọn)* | Webhook cảnh báo khi lô vượt ngưỡng lỗi (có chống SSRF + chữ ký HMAC) |

### 1.3. Chạy trực tiếp (Local / WSL2) hoặc Docker Compose

**Cách A — Chạy trực tiếp:**
```bash
# Terminal 1: Khởi động MySQL
sudo service mysql start

# Terminal 2: Khởi động Microservice Python AI
cd service-python
~/.venvs/surface-defect/bin/python -m uvicorn app.main:app --host 127.0.0.1 --port 8000

# Terminal 3: Khởi động Cổng Web QC PHP
cd app-php/public
php -S 127.0.0.1:8080
```
*(Hoặc dùng script tự động: `bash scripts/start_qc_station.sh` trên Linux/WSL2 hoặc `scripts\run_all.bat` trên Windows.)*

**Cách B — Triển khai bằng Docker Compose (Khuyến nghị Production):**
```bash
docker compose up -d --build
docker compose ps
```
Mở trình duyệt tại **`http://127.0.0.1:8080/index.php?page=login`**.

---

---


## 4. Điểm nhấn Thuật toán AI & Thị giác Máy tính (`service-python`)

1. **Weighted Box Fusion (WBF) + Containment Merging (`IOS`):**
   - Hợp nhất tọa độ hộp dự đoán theo trọng số độ tin cậy kết hợp chỉ số *Intersection-over-Smaller-Area* (`IOS >= 0.82`) để ghép khít các mảnh lỗi bị cắt qua biên tile và cộng thưởng độ đồng thuận (`consensus_boost`).
2. **Test-Time Augmentation 3 Góc nhìn (`use_tta=true`):**
   - Suy luận gom batch trên `[Ảnh gốc, Lật ngang, Lật dọc]` trong 1 lượt forward duy nhất, ánh xạ ngược tọa độ và gộp WBF giúp tăng mạnh Recall cho các vết nứt mảnh bất biến hướng (`crazing`, `scratches`).
3. **Multi-Model Ensemble (`ensemble=true`):**
   - Tổ hợp đồng thời `best.pt` (15 lớp) + `best_gc10.pt` (10 lớp) với bộ đồng nhất tên lớp tự động và bộ nhớ đệm **LRU Model Cache** (tăng tốc ~10×).
4. **Hybrid Full-Frame + Sliced Tiles SAHI (`tiled_inference=true`):**
   - Kết hợp ngữ cảnh toàn ảnh với các lát cắt 640×640 chồng lấn theo batch để bắt đồng thời lỗi mảng lớn (`patches`, `welding_line`) và lỗi siêu nhỏ (`rolled_pit`, `crazing`).
5. **Ngưỡng nhạy Thích ứng theo Lớp & Lọc Lóa Gương (Specular Glare Filter):**
   - Tự động hạ ngưỡng nhạy cho nhóm lỗi vi mô khó phát hiện (`crazing: 0.78×`, `rolled_pit: 0.76×`) và giảm trọng số các đốm lóa đèn xưởng phản chiếu gương (`V > 246`, `S < 14`, biên nội vùng phẳng).
6. **Cổng Chất lượng Ảnh Đầu vào (Image Quality Gate) & Explainable AI (XAI):**
   - Tự động đo độ sắc nét Laplacian (cảnh báo mờ chuyển động + khử mờ `unsharp_micro_detail`), phẳng hóa ánh sáng xiên (`normalize_uneven_illumination`), tự động bật **CLAHE** khi ảnh thiếu sáng, phân hạng **`PASS / REWORK / SCRAP`** và xuất **Saliency Attention Heatmap** (`/v1/explain-heatmap`).
7. **Bộ dò Dự phòng OpenCV Đa Đặc Trưng 6 Lớp:**
   - Khi chạy trên môi trường chưa có GPU/PyTorch, hệ thống dùng **Multi-Scale Top-Hat / Black-Hat + mật độ biên Canny + độ đặc Convex Hull + tỷ lệ trục `minAreaRect`** để phân loại đủ 6 lớp NEU-DET.

---

## 5. Vòng lặp Tự học Khép kín (Closed-Loop Active Learning) & Quản trị Công nghiệp

- **Uncertainty Sampling (Margin + Shannon Entropy):** FastAPI chấm điểm bất định kết hợp *Least-Confidence Margin* và *Binary Shannon Entropy* (`GET /v1/uncertainty-samples`). Trang **Mô hình AI** và **Danh sách kiểm định (`?status=UNCERTAIN`)** hiển thị hàng đợi ưu tiên gán nhãn để QC duyệt 1-Click.
- **A/B Model Arena:** Đối chứng trực tiếp 2 trọng số `.pt` song song trên cùng một ảnh kiểm thử ngay trên giao diện web (`POST /v1/compare-models`).
- **Auto-Retrain có Chốt chặn Chất lượng (`mAP50 Guard`):** Tự động đóng gói ZIP chuẩn YOLO phân tầng 80/20, huấn luyện nền, chỉ nạp nóng (`detector.reload`) khi `mAP50` mới không suy giảm quá `0.02` so với phiên bản trước.
- **Bản đồ Nhiệt Vị trí Lỗi 2D (Spatial Defect Heatmap) & Biểu đồ SPC (`p-Chart 3σ UCL`):** Phát hiện lệch trục con lăn theo vùng tọa độ `(cx, cy)` và cảnh báo sớm khi tỷ lệ lỗi ngày vượt giới hạn kiểm soát thống kê `UCL = p̄ + 3σ`.
- **Phiếu Kiểm định Ký số `HMAC-SHA256`:** Mỗi biên bản in kèm tem ma trận SVG offline và chữ ký số chống chỉnh sửa, xác thực trực tiếp tại `index.php?page=verify_certificate`.

---

## 6. Kiến trúc Bảo mật Đa lớp (Defense-in-Depth)

| Lớp bảo vệ | Cơ chế triển khai | Tệp nguồn minh chứng |
| :--- | :--- | :--- |
| **Xác thực & Chống Brute-Force** | BCRYPT, khóa bền vững theo `IP + Username` có Exponential Backoff, chống Timing Attack bằng dummy hash, thu hồi phiên sau 60s khi khóa tài khoản | `SecurityHelper.php`, `AuthController.php` |
| **Phân quyền RBAC & CSRF** | 3 vai trò (`qc_operator`, `qc_lead`, `admin`), kiểm tra CSRF `hash_equals` trên toàn bộ form & API `POST` (kể cả `logout`) | `AuthController.php`, `UserController.php` |
| **An toàn Tệp tải lên & Chống Bomb** | Kiểm tra Magic Bytes (`finfo` + `getimagesize`), chặn **Image Decompression Bomb > 25 MP** từ header PNG/JPEG/BMP, chặn **Zip Slip & Zip Bomb** khi upload gói retrain | `SecurityHelper.php`, `preprocess.py`, `main.py` |
| **Chống SSRF & Path Traversal** | Kiểm tra DNS chặn toàn bộ IP nội bộ/loopback/cloud metadata (`169.254.169.254`) cho Webhook; phân giải đường dẫn con bằng `resolvePathWithin()` & `os.path.commonpath()` | `SecurityHelper.php`, `BatchController.php`, `main.py` |
| **Rate Limiting & Audit Log** | Giới hạn tần suất Sliding-Window trên cả PHP & FastAPI (`HTTP 429`); nhật ký bảo mật JSONL xoay vòng tự động ngoài `public/` | `SecurityHelper.php`, `security_logs.php`, `main.py` |
| **Gia cố Nginx & Docker** | Chỉ cho phép FastCGI thực thi duy nhất `location = /index.php`, cấm thực thi script trong `/storage/`, chạy Python AI bằng user `qcuser` (non-root), bật `no-new-privileges` | `qc-gateway.conf`, `docker/php/Dockerfile`, `docker/python/Dockerfile` |

---

## 7. Tổng hợp Chức năng (`16 / 16` — `100%`) & Kiểm thử

| STT | Nhóm chức năng | Trạng thái | Tệp nguồn chính |
| :-: | :--- | :---: | :--- |
| 1 | Đăng nhập, RBAC 3 vai trò, Brute-force IP Lock & Nhật ký Bảo mật | Hoàn thành | `AuthController.php`, `SecurityHelper.php`, `security_logs.php` |
| 2 | Kiểm định đơn lẻ (CLAHE, Hybrid SAHI, TTA + WBF, Multi-Model Ensemble) | Hoàn thành | `InspectionController::create()`, `scan_single.php`, `detector.py` |
| 3 | Kiểm định hàng loạt (tối đa 10 ảnh/lượt) & Hàng đợi Retry Pending | Hoàn thành | `batchCreate()`, `retry()`, `bulkRetry()`, `scan_batch.php` |
| 4 | Trạm Camera Realtime (`Live BBox` + `Auto-Scan` + Rate Limit) | Hoàn thành | `apiCameraLive()`, `apiCameraScan()`, `live_camera_station.php` |
| 5 | Optical Studio, Sửa nhãn thủ công & Khoanh vùng `Manual BBox` | Hoàn thành | `InspectionController::detail()`, `inspection_review.php` |
| 6 | Cổng Chất lượng Ảnh (Auto-CLAHE, Blur/Shading) & Phân hạng `PASS/REWORK/SCRAP` | Hoàn thành | `preprocess.py`, `main.py`, `inspection_review.php` |
| 7 | Explainable AI (XAI) Defect Attention Saliency Heatmap | Hoàn thành | `generate_saliency_heatmap()`, `POST /v1/explain-heatmap` |
| 8 | Hàng đợi Ưu tiên Gán nhãn (Uncertainty Sampling + Shannon Entropy) | Hoàn thành | `GET /v1/uncertainty-samples`, `model_registry.php`, `inspection_queue.php` |
| 9 | Phòng Thử nghiệm Đối chứng A/B Model Arena (`Model A vs Model B`) | Hoàn thành | `POST /v1/compare-models`, `apiCompareModels()`, `model_registry.php` |
| 10 | Vòng lặp Tự học Auto-Retrain nền, mAP50 Guard & Hot-Reload `.pt` | Hoàn thành | `POST /v1/retrain`, `triggerAutoRetrain()`, `detector.reload()` |
| 11 | Dashboard KPI, Spatial Defect Heatmap 2D (`8×6`) & Biểu đồ SPC `p-Chart` | Hoàn thành | `ProductModel::getSpatialDefectHeatmap()`, `dashboard.php` |
| 12 | Quản lý Lô sản xuất, Tự động `HOLD`, Webhook chống SSRF & Xuất CSV | Hoàn thành | `BatchController.php`, `ReportController.php` |
| 13 | Phiếu Kiểm định In PDF kèm Chữ ký Số `HMAC-SHA256` & Trang Xác thực | Hoàn thành | `qc_certificate_print.php`, `verify_certificate.php` |
| 14 | Kho Dataset Cục bộ (1-Click Sample Inspect) & Quản lý Dung lượng Storage | Hoàn thành | `ModelController.php`, `storage_manager.php` |
| 15 | Gộp Dataset 15 lớp (`NEU-DET + GC10-DET`) & Chia tập chống Data Leakage | Hoàn thành | `train/merge_datasets.py`, `train/train_yolo.py` |
| 16 | Đóng gói Docker Compose 4 tầng (Nginx + PHP-FPM + FastAPI + MySQL) | Hoàn thành | `docker-compose.yml`, `docker/` |

### Chạy bộ kiểm thử tự động
```bash
# Kiểm thử Microservice AI Python (API, Thuật toán WBF/TTA/SAHI/Ensemble, Dataset Merge & Bảo mật)
cd service-python
pytest tests/ -v

# Kiểm thử Cổng Web PHP
php app-php/tests/run_tests.php
```
