# Skill: security-hardening

## Mô tả
Tầng **bảo mật hệ thống** cho portal PHP và microservice Python. Được đánh dấu `required` vì dự án opensource cần bảo vệ trước khi công khai cho nhiều người dùng.

## Tính năng chính
- **CSRF token** cho mọi form POST (login, logout, inspection, retrain)
- **HMAC-SHA256** signing cho request giữa PHP portal và Python AI
- **Rate limiter** sliding window (mặc định 120 request/phút/IP)
- **Brute-force IP lock** sau N lần đăng nhập sai
- **CSP / HSTS headers**, X-Content-Type-Options
- **SSRF protection**: chặn URL nội bộ (127.0.0.1, localhost, metadata cloud) khi gọi webhook
- **Audit log**: ghi lại sự kiện bảo mật vào bảng `security_logs`

## Cấu trúc gợi ý
```
skills/security-hardening/
├── SKILL.md
├── manifest.json
├── src/
│   ├── Services/SecurityHelper.php      # Session, CSRF, HMAC, Rate Limit
│   └── Middleware/SecurityMiddleware.php # Headers, SSRF guard
├── config/
│   └── security.php
└── migrations/
    └── 002_security_logs.sql
```

## Cách cài đặt
```powershell
cd d:\ptpmmnm\app-php
copy skills\security-hardening\src\* src\
# Thêm biến môi trường vào .env:
# AI_API_KEY=<khóa bí mật 256-bit>
# CERT_SIGNING_SECRET=<khóa ký chứng chỉ>
```

## Giấy phép
MIT