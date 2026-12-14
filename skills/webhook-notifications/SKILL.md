# Skill: webhook-notifications

## Mô tả
Gửi **webhook & thông báo** khi phát hiện khuyết tật mức cao (`CRITICAL`, `HIGH`). Hỗ trợ Email, Telegram, Slack và webhook generic JSON. Kèm theo ảnh khoanh vùng và metadata kiểm toán.

## Tính năng chính
- Gửi webhook POST JSON khi sự kiện `DEFECT_DETECTED` xảy ra
- Ký webhook bằng HMAC-SHA256 để bên nhận xác thực nguồn gốc
- Hỗ trợ multi-channel: Email (SMTP), Telegram Bot API, Slack Incoming Webhook
- Rate-limit thông báo để không spam (mặc định 1 tin/phút mỗi loại lỗi)
- Log tất cả thông báo đã gửi vào bảng `notification_logs`

## Cấu trúc gợi ý
```
skills/webhook-notifications/
├── SKILL.md
├── manifest.json
├── src/
│   ├── Services/WebhookSender.php      # Gửi webhook JSON kèm HMAC
│   ├── Services/NotificationChannel.php # Email / Telegram / Slack
│   └── Controllers/WebhookController.php
├── config/
│   └── notifications.php
└── migrations/
    └── 003_notification_logs.sql
```

## Cách cài đặt (PHP)
```powershell
cd d:\ptpmmnm\app-php
composer require guzzlehttp/guzzle   # nếu chưa có
copy skills\webhook-notifications\src\* src\
```

## Biến môi trường đề xuất (.env)
```
WEBHOOK_URL=https://your-server.com/qc-webhook
WEBHOOK_SECRET=<khóa HMAC 256-bit>
TELEGRAM_BOT_TOKEN=<token>
TELEGRAM_CHAT_ID=<chat_id>
SLACK_WEBHOOK_URL=<slack url>
SMTP_HOST=smtp.example.com
SMTP_PORT=587
SMTP_USER=alerts@example.com
SMTP_PASS=<password>
```

## Giấy phép
MIT