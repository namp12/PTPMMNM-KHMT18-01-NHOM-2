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

### 1.1. Yêu cầu hệ thống tối thiểu

| Thành phần | Phiên bản tối thiểu | Phiên bản đã kiểm thử | Ghi chú |
| :--- | :--- | :--- | :--- |
| **PHP** | 8.2 | 8.3 – 8.5 | Extensions: `pdo_mysql`, `curl`, `mbstring`, `gd`, `zip`, `fileinfo` |
| **Python** | 3.10 | 3.11 – 3.14 | `fastapi`, `uvicorn`, `ultralytics`, `opencv-python-headless`, `numpy`, `pillow` |
| **MySQL** | 8.0 | 8.0 | Lược đồ `surface_defect_db` |
| **Docker** | 20.10+ | 24.0+ | Docker Compose v2 (khuyến nghị production) |
| **Git** | 2.30+ | 2.40+ | Để clone mã nguồn |
| **RAM** | 4 GB | 8 GB+ | Khuyên dùng 8 GB+ để chạy YOLOv8 mượt mà |
| **DISK** | 10 GB | 20 GB+ | Dùng cho mô hình `.pt`, dataset và logs |

### 1.2. Cài đặt từ đầu (Local / WSL2)

#### Bước 1: Sao chép mã nguồn
```bash
git clone https://github.com/namp12/PTPMMNM-KHMT18-01-NHOM-2.git
cd PTPMMNM-KHMT18-01-NHOM-2
```

#### Bước 2: Cài đặt môi trường Python (dành cho microservice AI)
```bash
python3 -m venv ~/.venvs/surface-defect
~/.venvs/surface-defect/bin/pip install --upgrade pip
~/.venvs/surface-defect/bin/pip install -r service-python/requirements.txt
```

Trên Windows PowerShell:
```powershell
python -m venv ~/.venvs/surface-defect
~/.venvs/surface-defect/Scripts/pip install --upgrade pip
~/.venvs/surface-defect/Scripts/pip install -r service-python/requirements.txt
```

#### Bước 3: Cài đặt PHP (dành cho cổng web QC)
- Cài PHP 8.2+ với các extension: `pdo_mysql`, `curl`, `mbstring`, `gd`, `zip`, `fileinfo`.
- Trên Ubuntu/WSL2:
  ```bash
  sudo apt install -y php8.3 php8.3-mysql php8.3-curl php8.3-mbstring php8.3-gd php8.3-zip php8.3-fileinfo
  ```
- Trên Windows: dùng XAMPP hoặc PHP từ windows.php.net, thêm thư mục PHP vào PATH.

#### Bước 4: Khởi tạo cơ sở dữ liệu MySQL
```bash
# Đảm bảo MySQL đang chạy
sudo service mysql start

# Tạo database (nếu chưa có)
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS surface_defect_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Nếu chưa có user qc_app, tạo trước:
mysql -u root -p -e "CREATE USER 'qc_app'@'localhost' IDENTIFIED BY 'qc_secret_pass'; GRANT ALL PRIVILEGES ON surface_defect_db.* TO 'qc_app'@'localhost'; FLUSH PRIVILEGES;"

# Nạp cấu trúc bảng và dữ liệu mẫu
mysql -u qc_app -p surface_defect_db < database/migrations/001_schema.sql
mysql -u qc_app -p surface_defect_db < database/seed/001_seed.sql
```

### 1.3. Cấu hình biến môi trường (`.env`)

Sao chép file mẫu và chỉnh sửa:
```bash
cp .env .env.local
```

Nội dung file `.env`:
```env
# ===== CƠ SỞ DỮ LIỆU MYSQL (dùng cho app-php) =====
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=surface_defect_db
DB_USER=qc_app
DB_PASS=qc_secret_pass

# ===== CẤU HÌNH ỨNG DỤNG =====
APP_ENV=local
APP_DEBUG=true
MAX_UPLOAD_MB=10

# ===== DỊCH VỤ PYTHON FASTAPI AI =====
PYTHON_API_URL=http://127.0.0.1:8000
PYTHON_SERVICE_HOST=127.0.0.1
PYTHON_SERVICE_PORT=8000
AI_API_KEY=qc_internal_service_key_change_in_prod
ALLOWED_ORIGINS=http://127.0.0.1:8080,http://localhost:8080

# ===== MÔ HÌNH YOLOv8 =====
MODEL_PATH=models/best.pt
CONFIDENCE_THRESHOLD=0.45
IOU_THRESHOLD=0.50
IMAGE_SIZE=640

# ===== BẢO MẬT & CHỨC NANG NÂNG CAO =====
CERT_SIGNING_SECRET=your_256_bit_random_secret_here
HOLD_WEBHOOK_URL=
HOLD_WEBHOOK_SECRET=
RATE_LIMIT_PER_MINUTE=120
```

### 1.4. Chạy trực tiếp (Local / WSL2)

Mở **3 terminal** riêng biệt:

**Terminal 1 — MySQL:**
```bash
sudo service mysql start
```

**Terminal 2 — Microservice Python AI (cổng 8000):**
```bash
cd service-python
~/.venvs/surface-defect/bin/python -m uvicorn app.main:app --host 127.0.0.1 --port 8000 --reload
```

Trên Windows PowerShell:
```powershell
cd service-python
~/.venvs/surface-defect/Scripts/python -m uvicorn app.main:app --host 127.0.0.1 --port 8000 --reload
```

**Terminal 3 — Cổng Web QC PHP (cổng 8080):**
```bash
cd app-php/public
php -S 127.0.0.1:8080
```

Sau khi cả 3 dịch vụ đã chạy, mở trình duyệt tại:
```
http://127.0.0.1:8080/index.php?page=login
```

Tài khoản mặc định (nếu đã nạp seed):
- `admin` / `admin` — vai trò admin
- `qc_lead` / `qc_lead` — vai trò trưởng nhóm
- `qc_operator` / `qc_operator` — vai trò nhân viên QC

### 1.5. Chạy bằng Docker Compose (Khuyến nghị Production)

Đảm bảo đã cài Docker và Docker Compose.

```bash
# Build và khởi động tất cả 4 container
docker compose up -d --build

# Xem trạng thái container
docker compose ps

# Xem log real-time
docker compose logs -f
```

4 container sẽ được khởi động:

| Container | Tên | Port | Mục đích |
| :--- | :--- | :--- | :--- |
| `qc_nginx` | Nginx Gateway | 8080 | Reverse proxy cho portal PHP |
| `qc_php` | PHP-FPM 8.3 | 9000 (vnitřni) | Backend web QC |
| `qc_python_ai` | Python FastAPI | 8000 | Microservice AI YOLOv8 |
| `qc_mysql` | MySQL 8.0 | 3306 | Cơ sở dữ liệu |

Mở trình duyệt tại:
```
http://localhost:8080/index.php?page=login
```

Để dừng hệ thống:
```bash
docker compose down
```

### 1.6. Script khởi động nhanh

Dự án cung cấp sẵn script trong thư mục `scripts/` để tránh nhập lệnh thủ công:

| Hệ điều hành | Script | Mô tả |
| :--- | :--- | :--- |
| Linux / WSL2 | `scripts/start_qc_station.sh` | Khởi động MySQL, Python AI, PHP server |
| Windows | `scripts\run_all.bat` | Khởi động toàn bộ dịch vụ trên Windows |

Cách dùng:

Linux / WSL2:
```bash
chmod +x scripts/start_qc_station.sh
bash scripts/start_qc_station.sh
```

Windows:
```powershell
scripts\run_all.bat
```

### 1.7. Kiểm tra hệ thống sau khi cài đặt

| Kiểm tra | Cách kiểm tra | Kết quả mong đợi |
| :--- | :--- | :--- |
| MySQL | `mysqladmin ping -h 127.0.0.1` | `mysqld is alive` |
| Python AI | `curl http://127.0.0.1:8000/health` | JSON trả về `status: ok` |
| PHP Web | Mở `http://127.0.0.1:8080` | Trang login hiển thị |
| Docker (nếu dùng) | `docker compose ps` | 4 container trạng thái `Up` |

### 1.8. Lỗi thường gặp & cách khắc phục

| Lỗi | Nguyên nhân | Cách khắc phục |
| :--- | :--- | :--- |
| Cổng 8080 đã được sử dụng | Một ứng dụng khác đang chiếm cổng | Đổi cổng PHP sang `8081` hoặc cổng Python AI khác |
| MySQL không kết nối | MySQL chưa chạy hoặc sai mật khẩu | `sudo service mysql start` và kiểm tra file `.env` |
| `ModuleNotFoundError: ultralytics` | Chưa cài requirements Python | `pip install -r service-python/requirements.txt` |
| PHP extension thiếu | Chưa cài `pdo_mysql`, `gd`, v.v. | Cài thêm extension PHP tương ứng |
| Docker build thất bại | Dockerfile không khớp ambiente | Kiểm tra phiên bản Docker và Docker Compose |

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
