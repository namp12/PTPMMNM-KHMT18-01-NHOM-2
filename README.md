# Surface Defect Detection QC System — FIT4111 (Đề tài 23)

**Phiên bản:** `v1.0.0` · **Giấy phép:** [MIT License](LICENSE) · **Đóng góp:** [CONTRIBUTING.md](CONTRIBUTING.md)

Hệ thống **Kiểm định Khuyết tật Bề mặt Sản phẩm Công nghiệp & Quản trị Chất lượng Doanh nghiệp (Enterprise QMS / MES / B2B)** sử dụng thị giác máy tính (**YOLOv8 + OpenCV + WBF/TTA + Hybrid SAHI**) kết hợp nền tảng điều hành sản xuất (**PHP 8 MVC + MySQL 8 / MariaDB + Bootstrap 5 + Alpine.js + Chart.js**).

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

### Bước 4: Khởi tạo cơ sở dữ liệu & chạy SQL Migrations (`001` → `006`)
Tạo database trống `surface_defect_db`, sau đó chạy trình quản lý migration tự động (nạp đầy đủ schema gốc + toàn bộ phân hệ QMS/MES Giai đoạn 1 & 2):
```bash
php scripts/migrate_db.php
```
*(Hoặc nạp thủ công từng tệp SQL trong `database/migrations/001_schema.sql` → `006_qms_phase2_complete.sql` và dữ liệu mẫu `database/seed/001_seed.sql` nếu cần.)*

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
- [7. Kiến trúc Hệ thống Doanh nghiệp (Enterprise QMS / MES / B2B)](#7-kiến-trúc-hệ-thống-doanh-nghiệp-enterprise-qms--mes--b2b)
- [8. Tổng hợp Chức năng & Mức độ Hoàn thiện](#8-tổng-hợp-chức-năng--mức-độ-hoàn-thiện)
- [9. Vòng lặp Tự học AI & Tối ưu Thuật toán](#9-vòng-lặp-tự-học-ai--tối-ưu-thuật-toán)

---

## 3. Thử một luồng End-to-End

1. **Đăng nhập Web:** Mở `http://127.0.0.1:8080/index.php?page=login`, dùng tài khoản mẫu (mật khẩu chung `password`):
   - `qc_operator` (Nhân viên QC) · `qc_lead` (Trưởng ca QC) · `qa_manager` (Giám đốc Chất lượng — ký số E-Signature cấp cao) · `admin` (Quản trị hệ thống).
2. **Mở Ca & Kiểm chuẩn Golden Sample đầu ca:** Vào **Vận hành Ca & Andon** (`?page=shifts`) → mở phiên ca mới → bấm **Test Golden Sample** (kiểm chuẩn 1 mẫu `OK` + 1 mẫu `NG`) để chuyển trạm sang `STATION_READY`.
3. **Kiểm định ảnh mẫu & Dịch tên lỗi tiếng Việt:** Vào **Kiểm định đơn lẻ** → nhập mã sản phẩm `DEMO-023`, chọn ảnh `data/sample/sample_defect_01.jpg` → bấm **Gửi AI phân tích & Lưu kết quả**.
   - **Kết quả trên màn hình:** Trạng thái `DEFECT`, tự động dịch tên lỗi sang tiếng Việt, đánh giá phán quyết theo `Business Rules`, kiểm tra toàn vẹn ảnh gốc `SHA-256`, hỗ trợ **Chạy test lại AI** (tùy chỉnh `CLAHE` / `SAHI` / `TTA` / `Ensemble`) và xem **Bản đồ nhiệt `8×6` theo từng lô**.
4. **Thử nghiệm luồng Doanh nghiệp B2B:**
   - Vào **Tiêu chuẩn & Mô phỏng** (`?page=standards`) để chạy **Replay & Impact Simulation** đo biến động `Escape Rate` / `False Positive` trước khi ký số ban hành.
   - Vào **Lô sản xuất & CoA** (`?page=batches` → `QMS Lô`) để tách/gộp lô, ký giải phóng lô `RELEASED` và kiểm chứng cổng chặn **CoA / CoC Release Gate** + hàng đợi **Tích hợp ERP / WMS** (`?page=outbox`).
5. **Thử gọi API Python trực tiếp từ PowerShell:**
   ```powershell
   curl.exe -F "product_code=DEMO-023" -F "confidence_threshold=0.45" -F "file=@data/sample/sample_defect_01.jpg" http://127.0.0.1:8000/v1/inspect
   ```
6. **Xuất & kiểm tra chứng từ (CSV / CoA / 8D Report / Bàn giao ca):** Xuất CSV chống Formula Injection, in chứng nhận `CoA/CoC` có dấu `HMAC-SHA256`, xuất `8D Problem Solving Report` từ hồ sơ NCR hoặc biên bản bàn giao ca cuối ngày.

---

## 4. Môi trường đã kiểm thử & Cấu trúc thư mục

| Thành phần | Phiên bản đã chạy thử | Ghi chú |
| :--- | :--- | :--- |
| **PHP** | `8.3` – `8.5.4` (hỗ trợ `>= 8.2`) | Extensions: `pdo_mysql`, `curl`, `mbstring`, `gd`, `zip`, `fileinfo` |
| **Python** | `3.12` – `3.14.4` (hỗ trợ `>= 3.10`) | `fastapi`, `uvicorn`, `ultralytics`, `torch`, `opencv-python-headless` |
| **CSDL** | `MySQL 8.0` / `MariaDB 11.4` | Lược đồ `surface_defect_db` (18+ bảng nghiệp vụ QC/QMS/MES, 3 Views, Migrations `001`→`006`) |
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
- **Chạy Migration có phiên bản:** `php scripts/migrate_db.php` (`001_schema.sql` &rarr; `006_qms_phase2_complete.sql`).
- **PHP & Enterprise QMS Tests:** `php app-php/tests/run_tests.php` (kiểm thử toàn vẹn `EvidenceStorage` SHA-256, RBAC 3 tầng, E-Signature chuỗi băm, `StandardEvaluator`, Rework Loop, `CoA Release Gate`, `ImpactSimulatorService` & `OutboxService` HMAC).
- **Python AI Tests:** `pytest service-python/tests/ -v` (**`27 passed`**, bao gồm WBF/TTA, SAHI, dịch tên lỗi tiếng Việt tự động & Active Learning).
- **Tài liệu chi tiết:** [data_dictionary.md](docs/data_dictionary.md) · [quality_workflow.md](docs/quality_workflow.md) · [ai_validation_report.md](docs/ai_validation_report.md) · [service-python/README.md](service-python/README.md) · [app-php/README.md](app-php/README.md) · [api_spec.md](docs/api_spec.md) · [deployment_guide.md](docs/deployment_guide.md).

---

## 7. Kiến trúc Hệ thống Doanh nghiệp (Enterprise QMS / MES / B2B)

Khác với đồ án chỉ dừng ở mức nhận diện ảnh AI, hệ thống định vị **AI là cảm biến gợi ý**, đặt dưới sự kiểm soát chặt chẽ của các cổng quản trị chất lượng nhà máy:

1. **Quản lý Ca sản xuất, Golden Sample đầu ca & Khóa sổ ca (`?page=shifts`, `?page=shift_handover_print`):**
   - **Golden Sample Gate:** Đầu ca bắt buộc test đạt 1 mẫu chuẩn `OK` và 1 mẫu chuẩn `NG` mới mở khóa trạm sang `STATION_READY` cho phép quét sản phẩm.
   - **Shift Lock & Biên bản bàn giao ca:** Cuối ca Trưởng ca ký số `E-Signature` chốt sổ, tổng hợp các lô `HOLD`, `NCR` mở và cảnh báo `OCAP` để in biên bản bàn giao ca sau.
   - **Đóng băng dữ liệu & Phiếu điều chỉnh (`Amendment Request`):** Hồ sơ thuộc ca đã `LOCKED` bị khóa mọi thao tác sửa trực tiếp / test lại AI; muốn điều chỉnh bắt buộc lập phiếu `Amendment Request` để **QA Manager** ký số phê duyệt.
2. **Luật Cảnh báo Dừng chuyền (`Andon / OCAP`) & Chống gian lận (`Anti-Bypass`):**
   - **OCAP & Đèn đỏ Andon toàn hệ thống:** Tự động kích hoạt `ANDON_STOP` (khóa quét tiếp trên lô vi phạm và bật thanh cảnh báo đỏ toàn cục) khi phát hiện **3 sản phẩm lỗi liên tiếp** hoặc **lỗi lặp lại cùng 1 tọa độ không gian `≥ 5` lần** (mẻ trục cán / dị vật ống kính).
   - **Anti-Bypass:** Tự động **chặn cứng** hành vi tải lại ảnh cũ trùng khớp mã băm `SHA-256` trong 24h để lấy kết quả Đạt giả (`DUPLICATE_SHA256_SPOOF`), đồng thời cảnh báo hành vi bấm ghi đè sang `OK` hàng loạt quá nhanh trong 25 giây (`RUBBER_STAMP_OVERRIDE`).
3. **Truy xuất Nhà cung cấp (`Supplier IQC Scorecard`) & Bộ Chứng từ B2B (`CoA/CoC` + `8D Report`):**
   - **Supplier Scorecard (`?page=suppliers`):** Liên kết từng lô với nhà cung cấp phôi (`supplier_id`, `material_lot`), tự động chấm điểm `/100` và xếp hạng `Grade A / B / C / BLACKLIST` theo tỷ lệ lỗi thực tế, số lô `HOLD` và số vụ trả hàng `RTV`.
   - **Cổng chặn Chứng nhận chất lượng (`CoA / CoC Gate` — `?page=batch_print`):** Khóa cứng nút phát hành giấy chứng nhận **CoA/CoC** xuất xưởng nếu Lô chưa được duyệt `RELEASED` hoặc còn bất kỳ hồ sơ `NCR` nào chưa đóng (`> 0 Open NCR`). Khi hợp lệ, chứng nhận được đóng dấu `HMAC-SHA256`.
   - **Báo cáo 8D chuẩn quốc tế (`?page=ncr_8d_print`):** Sinh biểu mẫu **8D Problem Solving Report (`D1 → D8`)** chuẩn B2B trực tiếp từ hồ sơ `NCR / CAPA`.
4. **Mô phỏng Tác động trước khi đổi Tiêu chuẩn / Ngưỡng AI (`Replay & Impact Simulation` — `?page=standards`):**
   - Cho phép chạy thử bộ tiêu chuẩn nháp hoặc ngưỡng cắt AI mới trên tập dữ liệu lịch sử đã có QC duyệt mà không làm thay đổi CSDL thực.
   - Đo lường tức thì số sản phẩm đảo phán quyết (**Đạt $\rightarrow$ Lỗi**, **Lỗi $\rightarrow$ Đạt**), biến thiên **Tỷ lệ lọt lỗi (`Escape Rate`)** và **Tỷ lệ báo giả (`False Positive`)** trước khi QA Manager ký duyệt áp dụng.
5. **Hàng đợi Tích hợp ERP / Kho WMS / MES (`Enterprise Integration Outbox` — `?page=outbox`):**
   - Áp dụng mẫu **Transactional Outbox** sinh bản tin sự kiện JSON chuẩn có `idempotency_key` và chữ ký `HMAC-SHA256` gửi tới `WMS_WAREHOUSE` (khóa/mở xuất kho), `SAP_ERP` (trừ tồn kho `SCRAP`, khiếu nại `RTV`, cấp `CoA`) và `MES_PLC` (tín hiệu đèn đỏ `Andon`), hỗ trợ theo dõi `PENDING / DELIVERED / FAILED_RETRY / DEAD_LETTER` và retry chống mất gói tin.
6. **Chạy Test lại AI đa chế độ, Dịch tên lỗi tiếng Việt & Bản đồ nhiệt theo từng Lô:**
   - Hỗ trợ **Chạy test lại AI** cho bất kỳ mẫu đơn lẻ hoặc loạt mẫu đã quét với tùy chọn `CLAHE`, `Hybrid SAHI`, `TTA + WBF`, `Ensemble`; tự động dịch toàn bộ 15 lớp khuyết tật sang tiếng Việt (`DefectTranslator`) và trực quan hóa **Bản đồ nhiệt vị trí lỗi `8×6`** riêng cho từng lô sản xuất.

---

## 8. Tổng hợp Chức năng & Mức độ Hoàn thiện

| STT | Nhóm chức năng | Trạng thái | Mức độ hoàn thiện | Minh chứng kiểm thử / tệp nguồn |
| :-: | :--- | :---: | :---: | :--- |
| 1 | **Đăng nhập, Đăng xuất, RBAC 4 vai trò & E-Signature 3 cấp** | Hoàn thành | `100%` | `AuthController.php`, `ApprovalService.php` (`qc_operator` &rarr; `qc_lead` &rarr; `qa_manager` / `admin`) |
| 2 | **Kiểm định đơn lẻ, Hàng loạt (Đa ảnh / `.ZIP`) & Camera Realtime** | Hoàn thành | `100%` | `InspectionController.php`, `scan_single.php`, `scan_batch.php`, `live_camera_station.php` |
| 3 | **Chạy test lại AI (Đơn lẻ/Loạt) & Dịch tên 15 lớp lỗi tiếng Việt** | Hoàn thành | `100%` | `retry()`, `bulkRetry()`, `DefectTranslator.php`, `schemas.py` (`defect_type_vi`) |
| 4 | **Optical Studio, Sửa nhãn thủ công, Manual BBox & Khóa ảnh SHA-256** | Hoàn thành | `100%` | `inspection_review.php`, `EvidenceStorage.php`, `MediaController.php` (Signed URL HMAC) |
| 5 | **Dashboard Thống kê, Bản đồ nhiệt `8×6` theo từng Lô & Xuất CSV** | Hoàn thành | `100%` | `dashboard.php`, `ProductModel::getSpatialDefectHeatmap()`, `ReportController::exportCsv()` |
| 6 | **Quản lý Lô QMS, Tách/Gộp Lô (`Lineage`), Chi phí `COQ` & So sánh 2 Lô** | Hoàn thành | `100%` | `BatchController.php`, `BatchModel.php`, `batch_detail.php`, `batch_monitor.php` |
| 7 | **Tiêu chuẩn `Business Rules`, `Visual Guide` & `Replay Impact Simulation`** | Hoàn thành | `100%` | `StandardController.php`, `StandardEvaluator.php`, `ImpactSimulatorService.php`, `standards.php` |
| 8 | **Hồ sơ `NCR / MRB / CAPA`, Vòng lặp `Rework Loop` & Xuất `8D Report`** | Hoàn thành | `100%` | `NcrController.php`, `NcrModel.php`, `ncr.php`, `ncr_8d_print.php` |
| 9 | **Quản lý Ca, `Golden Sample Gate`, `Shift Lock` & `Amendment Request`** | Hoàn thành | `100%` | `ShiftController.php`, `ShiftModel.php`, `shifts.php`, `shift_handover_print.php` |
| 10 | **Luật dừng chuyền đỏ `Andon / OCAP` & Chống gian lận `Anti-Bypass`** | Hoàn thành | `100%` | `OcapService.php`, `layouts/main.php` (Andon Banner, SHA-256 Spoof Block, Rubber-Stamp Alert) |
| 11 | **Đánh giá Nhà cung cấp (`Supplier IQC Scorecard`) & Cổng chặn `CoA/CoC`** | Hoàn thành | `100%` | `SupplierController.php`, `suppliers.php`, `BatchModel::checkCoaEligibility()`, `batch_print.php` |
| 12 | **Hàng đợi tích hợp Doanh nghiệp `ERP / Kho WMS / MES Outbox`** | Hoàn thành | `100%` | `OutboxController.php`, `OutboxService.php`, `outbox.php` (`idempotency_key` + `HMAC-SHA256`) |
| 13 | **Model Registry, A/B Arena, Active Learning & Auto-Retrain YOLOv8n 15 lớp** | Hoàn thành | `100%` | `ModelController.php`, `best.pt` (`mAP50 = 0.697`), `best_gc10.pt`, `docker-compose.yml` |

---

## 9. Vòng lặp Tự học AI & Tối ưu Thuật toán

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
