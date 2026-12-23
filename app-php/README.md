# Cổng Quản trị Chất lượng QC (`app-php`)

Phân hệ **Web Portal Quản trị Chất lượng Bề mặt Công nghiệp & Hệ thống Doanh nghiệp (Enterprise QMS / MES / B2B)** xây dựng theo mô hình **MVC thuần trên PHP 8 + PDO MySQL 8**, kết hợp giao diện Swiss Minimalist (**Bootstrap 5 + Alpine.js + Chart.js**), phục vụ chuỗi vận hành 4 vai trò: Nhân viên QC, Trưởng ca QC, Giám đốc Chất lượng (QA Manager) và Quản trị viên.

---

## 1. Cấu trúc Thư mục

```text
app-php/
├── public/
│   ├── index.php               # Điểm vào & bộ định tuyến duy nhất (Front Controller)
│   ├── assets/                 # CSS thiết kế trạm QC (qc-design-system.css) & JS (qc-station.js)
│   ├── storage/
│   │   ├── uploads/            # Ảnh gốc sản phẩm tải lên / chụp từ camera
│   │   ├── results/            # Ảnh kết quả khoanh vùng AI (đã xác thực cấu trúc ảnh)
│   │   └── .htaccess           # Vô hiệu hóa hoàn toàn thực thi script trong thư mục lưu trữ
│   └── .htaccess               # Chặn liệt kê thư mục và tệp nhạy cảm trên Apache
├── src/
│   ├── Config/Database.php     # Singleton PDO MySQL 8 (Prepared Statements, nạp .env)
│   ├── Controllers/
│   │   ├── AuthController.php       # Đăng nhập, đổi mật khẩu, hồ sơ, RBAC & thu hồi phiên
│   │   ├── InspectionController.php # Dashboard, quét đơn/lô/camera, test lại AI, Optical Studio, ký phiếu QC
│   │   ├── BatchController.php      # Vòng đời lô QMS, tách/gộp lô, bản đồ nhiệt theo lô & cổng chặn CoA/CoC
│   │   ├── StandardController.php   # Tiêu chuẩn Business Rules, Visual Guide & Replay Impact Simulation
│   │   ├── NcrController.php        # Hồ sơ NCR, quyết định MRB, CAPA, Rework Loop & xuất báo cáo 8D Report
│   │   ├── ShiftController.php      # Mở ca, Golden Sample Gate, Khóa sổ ca (Shift Lock), Amendment & OCAP
│   │   ├── SupplierController.php   # Danh mục nhà cung cấp AVL & chấm điểm IQC Supplier Scorecard
│   │   ├── OutboxController.php     # Hàng đợi tích hợp ERP / Kho WMS / MES (HMAC-SHA256 & Idempotency)
│   │   ├── MediaController.php      # Cấp phát ảnh bằng chứng qua HMAC Signed URL ngoài Web Root
│   │   ├── ModelController.php      # Quản lý Model Registry, Uncertainty Queue, A/B Arena, Auto-Retrain
│   │   ├── ReportController.php     # Xuất báo cáo CSV UTF-8 BOM chống Formula Injection
│   │   └── UserController.php       # Quản trị nhân sự & xem Nhật ký sự kiện bảo mật
│   ├── Models/                 # ProductModel, BatchModel, StandardModel, NcrModel, ShiftModel, HistoryModel, ModelRegistryModel, UserModel
│   └── Services/
│       ├── ApprovalService.php         # Phân cấp phê duyệt 3 tầng & chữ ký điện tử chuỗi băm E-Signature
│       ├── DefectTranslator.php        # Từ điển dịch tên 15 lớp khuyết tật sang tiếng Việt & khuyến nghị xử lý
│       ├── EvidenceStorage.php         # Lưu trữ ảnh gốc tách biệt ngoài public/, kiểm định SHA-256 & Signed URL
│       ├── ImpactSimulatorService.php  # Mô phỏng Replay tác động Tiêu chuẩn/Ngưỡng mới (Escape Rate & FP)
│       ├── OcapService.php             # Luật dừng chuyền đỏ Andon/OCAP & chống gian lận Anti-Bypass
│       ├── OutboxService.php           # Transactional Outbox tích hợp WMS / SAP ERP / MES PLC
│       ├── PythonAiClient.php          # HTTP Client giao tiếp FastAPI (có retry, timeout & X-API-Key)
│       ├── SecurityHelper.php          # Session, CSP/HSTS, CSRF, Brute-force IP Lock, Rate Limit, SSRF, HMAC
│       └── StandardEvaluator.php       # Động cơ chấm điểm Business Rules, tự động HOLD lô & mở NCR
└── templates/                  # Giao diện theo nghiệp vụ (auth, batch, inspection, models, qms, users)
```

---

## 2. Phân quyền Vai trò 3 Cấp Phê duyệt (RBAC & E-Signature)

| Vai trò | Quyền hạn chức năng |
| :--- | :--- |
| **`qc_operator`** | Mở phiên ca & chạy kiểm chuẩn `Golden Sample`, quét ảnh đơn lẻ / hàng loạt / camera realtime, chạy test lại AI, khoanh vùng lỗi thủ công (`Manual BBox`), sửa nhãn khi ca chưa khóa, lập **Phiếu yêu cầu điều chỉnh (`Amendment Request`)** sau khóa ca, mở NCR & quét lại sau Rework. |
| **`qc_lead`** | Toàn bộ quyền của `qc_operator` + ký số **Khóa sổ cuối ca (`Shift Lock`)**, xác nhận xử lý cảnh báo dừng chuyền **`Andon / OCAP`**, tách/gộp lô, ký giải phóng lô khỏi `HOLD`, quản lý nhà cung cấp IQC, thiết lập bản nháp Tiêu chuẩn & vận hành hàng đợi **`ERP / WMS Outbox`**, kích hoạt **Auto-Retrain**. |
| **`qa_manager`** | Toàn bộ quyền của `qc_lead` + ký số `E-Signature` phê duyệt ban hành/thu hồi **Tiêu chuẩn kiểm tra (`ACTIVE / RETIRED`)**, phê duyệt **Phiếu điều chỉnh sau khóa sổ ca (`Shift Amendment`)**, ra quyết định **MRB cấp cao (`USE_AS_IS`, `SCRAP`, `RETURN_TO_VENDOR`)**, ký đóng hồ sơ **NCR** và đổi trạng thái **Nhà cung cấp (`APPROVED / PROBATION / BLACKLIST`)**. |
| **`admin`** | Toàn bộ quyền của `qa_manager` + tạo/khóa tài khoản nhân sự, phân quyền 4 cấp, đặt lại mật khẩu và tra cứu **Nhật ký Bảo mật Hệ thống (`security_logs`)**. |

---

## 3. Các Tuyến Định tuyến Chính (`index.php?page=...`)

- **Xác thực & Tài khoản:** `login`, `logout` *(POST + CSRF)*, `profile`, `change_password`, `users`, `security_logs`.
- **Vận hành Ca & Cảnh báo Dừng chuyền:** `shifts` *(Mở ca, Golden Sample Gate, Shift Lock, duyệt Amendment & xử lý Andon/OCAP)*, `shift_handover_print` *(Biên bản bàn giao ca)*.
- **Kiểm định, Test lại AI & Quang học:** `dashboard` *(kèm Bản đồ nhiệt theo từng lô)*, `inspection` *(lọc `OK`, `DEFECT`, `PENDING`, `UNCERTAIN`)*, `inspection_create`, `inspection_batch`, `api_batch_scan_item`, `inspection_camera`, `inspection_detail`, `inspection_retry`, `inspection_bulk_retry`, `media` *(Signed URL ảnh bằng chứng)*.
- **Quản trị Lô, Nhà cung cấp & Chứng từ B2B:** `batches`, `batch_detail` *(5 biểu đồ SPC/Pareto, Tách/Gộp Lô, COQ, Audit chuỗi băm)*, `batch_print` *(Giấy chứng nhận **CoA/CoC** có khóa cứng **CoA Gate** & dấu `HMAC-SHA256`)*, `suppliers` *(IQC Supplier Scorecard)*, `inspection_print`, `verify_certificate`, `export_csv`.
- **Tiêu chuẩn, Mô phỏng, NCR/CAPA & Tích hợp ERP/WMS:** `standards` *(Business Rules + **Replay & Impact Simulation**)*, `ncr` *(NCR / MRB / CAPA / Rework Loop)*, `ncr_8d_print` *(Xuất **8D Report** chuẩn B2B)*, `outbox` *(Hàng đợi tích hợp **WMS / SAP ERP / MES PLC**)*.
- **Mô hình AI & Active Learning:** `models`, `storage`, `dataset_sample`, `dataset_inspect`, `export_active_learning`, `export_active_learning_yolo`, `ai_health`, `api_camera_live`, `api_camera_scan`, `api_compare_models`, `api_retrain_start`, `api_retrain_status`.

---

## 4. Khởi chạy Nhanh (Chế độ Phát triển)

```bash
cd app-php/public
php -S 127.0.0.1:8080
```
Truy cập `http://127.0.0.1:8080/index.php?page=login`.
