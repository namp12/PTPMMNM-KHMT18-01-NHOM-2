# Cổng Quản trị Chất lượng QC (`app-php`)

Phân hệ **Web Portal Quản trị Chất lượng Bề mặt Công nghiệp** xây dựng theo mô hình **MVC thuần trên PHP 8 + PDO MySQL 8**, kết hợp giao diện Swiss Minimalist (**Bootstrap 5 + Alpine.js + Chart.js**), đóng vai trò trạm làm việc cho nhân viên QC, trưởng nhóm duyệt và quản trị viên hệ thống.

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
│   │   ├── InspectionController.php # Dashboard, quét đơn/lô/camera, Optical Studio, ký & xác thực phiếu
│   │   ├── BatchController.php      # Quản lý lô sản xuất, đánh giá HOLD tự động & Webhook an toàn
│   │   ├── ModelController.php      # Quản lý Model Registry, Uncertainty Queue, A/B Arena, Auto-Retrain
│   │   ├── ReportController.php     # Xuất báo cáo CSV UTF-8 BOM chống Formula Injection
│   │   └── UserController.php       # Quản trị nhân sự & xem Nhật ký sự kiện bảo mật
│   ├── Models/                 # ProductModel, BatchModel, HistoryModel, ModelRegistryModel, UserModel
│   └── Services/
│       ├── PythonAiClient.php  # HTTP Client giao tiếp FastAPI (có retry, timeout & X-API-Key)
│       └── SecurityHelper.php  # Session, CSP/HSTS, CSRF, Brute-force IP Lock, Rate Limit, SSRF, HMAC
└── templates/                  # Giao diện phân tách theo nghiệp vụ (auth, batch, inspection, models, users)
```

---

## 2. Phân quyền Vai trò (RBAC)

| Vai trò | Quyền hạn chức năng |
| :--- | :--- |
| **`qc_operator`** | Quét ảnh đơn lẻ / hàng loạt / camera realtime, xem Dashboard, khoanh vùng lỗi thủ công (`Manual BBox`), đánh dấu dương tính giả, sửa nhãn kèm lý do kiểm toán, in & xác thực phiếu QC, xuất CSV. |
| **`qc_lead`** | Toàn bộ quyền của `qc_operator` + đổi trạng thái/cô lập lô (`HOLD`), đăng ký/nạp nóng trọng số AI, chạy **A/B Model Arena**, xuất dữ liệu Active Learning (JSON/YOLO `.zip`) & kích hoạt **Auto-Retrain**, dọn dẹp Storage. |
| **`admin`** | Toàn bộ quyền của `qc_lead` + tạo/khóa tài khoản nhân sự, đặt lại mật khẩu và tra cứu **Nhật ký Bảo mật Hệ thống (`security_logs`)**. |

---

## 3. Các Tuyến Định tuyến Chính (`index.php?page=...`)

- **Xác thực & Tài khoản:** `login`, `logout` *(POST + CSRF)*, `profile`, `change_password`, `users`, `security_logs`.
- **Kiểm định & Quang học:** `dashboard`, `inspection` *(hỗ trợ lọc `OK`, `DEFECT`, `PENDING`, `UNCERTAIN`)*, `inspection_create`, `inspection_batch`, `inspection_camera`, `inspection_detail`, `inspection_retry`, `inspection_bulk_retry`.
- **Biên bản & Xác thực Chữ ký số:** `inspection_print`, `verify_certificate`, `batch_print`, `export_csv`.
- **Lô sản xuất & Mô hình AI:** `batches`, `models`, `storage`, `dataset_sample`, `dataset_inspect`, `export_active_learning`, `export_active_learning_yolo`.
- **QMS:** `ncr` — mở NCR, theo dõi trạng thái, ghi CAPA action và phê duyệt đóng có ý nghĩa chữ ký.
- **API JSON Nội bộ:** `ai_health`, `api_camera_live`, `api_camera_scan`, `api_compare_models`, `api_retrain_start`, `api_retrain_status`.

---

## 4. Khởi chạy Nhanh (Chế độ Phát triển)

```bash
cd app-php/public
php -S 127.0.0.1:8080
```
Truy cập `http://127.0.0.1:8080/index.php?page=login`.
