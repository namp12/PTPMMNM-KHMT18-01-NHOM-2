# Đặc tả Yêu cầu Hệ thống (System Requirements Specification)
**Dự án:** Hệ thống Kiểm định Khuyết tật Bề mặt Sản phẩm (**Surface Defect Detection QC System**)  
**Mã đề tài:** BTL FIT4111 – Đề tài 23 (Nhóm 2)

---

## 1. Yêu cầu Chức năng (Functional Requirements)

| Mã | Tên chức năng | Mô tả chi tiết | Vai trò sử dụng |
| :--- | :--- | :--- | :--- |
| **FR-01** | **Xác thực & Phân quyền** | Đăng nhập bằng tài khoản/mật khẩu (BCRYPT), duy trì phiên làm việc an toàn, đăng xuất qua `POST` kèm CSRF, phân quyền 3 cấp (`qc_operator`, `qc_lead`, `admin`). | Tất cả |
| **FR-02** | **Kiểm định ảnh đơn lẻ** | Tải lên 1 ảnh bề mặt (`.jpg`, `.jpeg`, `.png`, `.bmp`), nhập mã sản phẩm, mã lô, tùy chỉnh ngưỡng tin cậy (`0.05–0.99`), bật/tắt tăng cường tương phản **CLAHE** và nhận kết quả từ FastAPI YOLOv8. | Operator, Lead, Admin |
| **FR-03** | **Kiểm định hàng loạt** | Tải lên tối đa 10 ảnh trong một lượt với tiền tố mã sản phẩm tự động đánh số, quét tuần tự qua AI và hiển thị bảng tổng hợp kết quả. | Operator, Lead, Admin |
| **FR-04** | **Quét Camera Realtime** | Kết nối webcam/camera trạm QC trên trình duyệt, hỗ trợ chụp thủ công hoặc **Auto-Scan** theo chu kỳ (`2s`, `3s`, `5s`), phát âm báo khi gặp lỗi (`DEFECT`) và lưu lịch sử 5 mẫu gần nhất trong phiên. | Operator, Lead, Admin |
| **FR-05** | **Đối chiếu & Sửa nhãn QC** | Xem ảnh gốc và ảnh AI ở 4 chế độ (Song song, Thanh kéo Trước/Sau, Chỉ ảnh AI, Chỉ ảnh gốc) kèm zoom; đánh dấu lỗi dương tính giả (*False Positive*); ghi đè kết luận (`OK`/`DEFECT`) kèm lý do bắt buộc vào Audit Log. | Operator, Lead, Admin |
| **FR-06** | **Xử lý hàng đợi Pending** | Khi AI Service tạm ngắt, bản ghi vẫn lưu trạng thái `PENDING`; cho phép **Thử lại** từng bản ghi hoặc **Thử lại hàng loạt** (tối đa 10 bản ghi/lượt). | Operator, Lead, Admin |
| **FR-07** | **Quản lý Lô & HOLD** | Tạo lô sản xuất mới, theo dõi tiến độ quét, lọc theo trạng thái (`IN_PROGRESS`, `COMPLETED`, `HOLD`), gọi Stored Procedure `sp_evaluate_batch_hold` để tự động tạm giữ lô nếu vượt ngưỡng lỗi. | Operator, Lead, Admin |
| **FR-08** | **Thống kê & In ấn** | Dashboard KPI + 3 biểu đồ Chart.js (theo lô, 6 loại khuyết tật, xu hướng 14 ngày); xuất CSV; in phiếu kiểm định từng sản phẩm và in biên bản nghiệm thu cả lô. | Operator, Lead, Admin |
| **FR-09** | **Mô hình AI & Dataset** | Đăng ký/cấu hình ngưỡng mô hình trong `model_registry`; quét & xem trước ảnh mẫu từ kho dataset cục bộ (`data/datasets/`); xuất dữ liệu đã duyệt ra JSON và gói **YOLO `.zip`** (`data.yaml`, `images/`, `labels/`). | Lead, Admin *(xem: Operator)* |
| **FR-10** | **Quản trị Nhân sự** | Tạo tài khoản mới, phân quyền vai trò, khóa/mở khóa tài khoản và đặt lại mật khẩu. | Admin |

---

## 2. Yêu cầu Phi chức năng (Non-Functional Requirements)

### 2.1. Hiệu năng & Tài nguyên
- **Thời gian suy luận AI:** Tốc độ xử lý ảnh trên GPU (`RTX 3050 6GB`) đạt ~`2.8 ms/ảnh` (YOLOv8n, `imgsz=640`); chấp nhận fallback CPU khi không có GPU.
- **Giới hạn tải lên:** Nginx cho phép `client_max_body_size 25M`; FastAPI giới hạn `MAX_UPLOAD_MB=10` cho mỗi ảnh đơn.

### 2.2. Độ tin cậy & Khả năng chịu lỗi
- **Graceful Degradation:** Nếu không tìm thấy `best.pt` hoặc thiếu `ultralytics`, AI Service tự động chuyển sang chế độ `OpenCV baseline heuristic` để không làm gián đoạn hệ thống.
- **Không mất dữ liệu khi AI offline:** Ảnh tải lên vẫn được lưu vào `storage/uploads/` và CSDL với trạng thái `PENDING` để xử lý lại sau.

### 2.3. An toàn & Bảo mật
- **Chống CSRF:** 100% biểu mẫu `POST` (18/18 form) sử dụng token CSRF đồng bộ phiên.
- **Chống SQL Injection & XSS:** Toàn bộ truy vấn dùng PDO Prepared Statements; dữ liệu hiển thị thoát ký tự bằng `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- **Chống CSV Formula Injection:** Làm sạch dữ liệu xuất CSV qua `SecurityHelper::sanitizeCsvCell()`.
- **Bảo vệ tệp tin & bí mật:** Kiểm tra MIME thực tế (`finfo`), chặn Path Traversal bằng `realpath()`, thiết lập HTTP Security Headers & CSP, loại trừ `.env`, `database/`, `data/datasets/` khỏi Git.

### 2.4. Trải nghiệm người dùng (UI/UX)
- Giao diện Responsive (từ `375px` mobile đến `1440px+` desktop), hỗ trợ **Light / Dark mode**, hỗ trợ `prefers-reduced-motion`, điều hướng bàn phím (`Esc` đóng modal/drawer) và tối ưu hóa trang in (`@media print`).

---

## 3. Yêu cầu Môi trường Phần cứng & Phần mềm

### 3.1. Phần cứng tối thiểu & khuyến nghị
- **Tối thiểu (CPU):** CPU 4 nhân, RAM 8 GB, 10 GB trống ổ cứng.
- **Khuyến nghị (AI GPU):** RAM 16 GB, GPU NVIDIA hỗ trợ CUDA (ví dụ: RTX 3050 6GB trở lên) để suy luận và huấn luyện YOLOv8 tốc độ cao.

### 3.2. Phần mềm
- **Hệ điều hành:** Ubuntu 22.04/24.04 (hoặc Windows 10/11 kèm WSL2 Ubuntu).
- **Web & CSDL:** PHP `>= 8.2` (extensions: `pdo_mysql`, `curl`, `mbstring`, `gd`, `zip`, `fileinfo`), MySQL `8.0+`.
- **AI Service:** Python `3.10+` (`fastapi`, `uvicorn`, `pydantic`, `ultralytics`, `opencv-python-headless`, `numpy`, `pillow`).
- **Triển khai Container (tùy chọn):** Docker Engine + Docker Compose v2.
