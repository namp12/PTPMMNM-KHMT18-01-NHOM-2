# Hướng dẫn Triển khai & Vận hành (Deployment Guide)

Tài liệu hướng dẫn 2 phương án chạy hệ thống **Surface Defect Detection QC System**: chạy trực tiếp trên **Ubuntu / WSL2** (khuyên dùng cho Demo/Phát triển có GPU) và đóng gói **Docker Compose** (khuyên dùng cho Server/Nhà máy).

---

## 1. Phương án 1: Chạy trên Ubuntu / WSL2

### 1.1. Yêu cầu tiên quyết
- PHP `>= 8.2` (`php-cli`, `php-mysql`, `php-curl`, `php-mbstring`, `php-gd`, `php-zip`).
- MySQL `8.0+` đã import schema & seed (`surface_defect_db`).
- Python `3.10+` trong venv (mặc định `~/.venvs/surface-defect`) đã cài `service-python/requirements.txt`.

### 1.2. Khởi động nhanh bằng 1 lệnh
```bash
bash scripts/start_qc_station.sh
```
- **Web QC Portal:** `http://127.0.0.1:8080`
- **FastAPI Swagger UI:** `http://127.0.0.1:8000/docs`

---

## 2. Phương án 2: Triển khai bằng Docker Compose

### 2.1. Cấu hình biến môi trường (`.env`)
Đảm bảo tệp `.env` ở thư mục gốc có các biến:
```env
APP_ENV=production
APP_DEBUG=false
DB_NAME=surface_defect_db
DB_USER=qc_app
DB_PASS=your_strong_password
MYSQL_ROOT_PASSWORD=your_root_password
AI_API_KEY=your_internal_api_key
```

### 2.2. Build và khởi chạy 4 container
```bash
docker compose up -d --build
```
- `qc_nginx`: Mở cổng `8080`, phục vụ static assets và chuyển tiếp PHP sang `qc_php:9000`.
- `qc_php`: PHP 8.3-FPM kết nối nội bộ tới `mysql:3306` và `http://python-ai:8000`.
- `qc_python_ai`: FastAPI + YOLOv8 (`models/best.pt`).
- `qc_mysql`: MySQL 8.0 lưu dữ liệu bền vững trong volume `mysql_data`.

---

## 3. Kiểm tra Sau Triển khai

1. Mở `http://localhost:8080` và kiểm tra pill trên Topbar hiển thị **AI: Online**.
2. Chạy bộ test kiểm chứng:
   ```bash
   php app-php/tests/run_tests.php
   pytest service-python/tests/test_api.py -v
   ```
