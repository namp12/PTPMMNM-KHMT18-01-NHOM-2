# Skill: qc-report-export

## Mô tả
Xuất **báo cáo kiểm định QC** ra CSV UTF-8 BOM (chống Formula Injection) và PDF, kèm chữ ký số xác thực phiếu. Dùng cho portal PHP (MVC).

## Tính năng chính
- Xuất báo cáo CSV UTF-8 BOM cho Excel mở đúng tiếng Việt
- Chống **Formula Injection** trong CSV (dấu `=`, `+`, `-`, `@` ở đầu ô)
- Tạo phiếu QC số kèm chữ ký HMAC-SHA256
- Tra cứu & xác thực chứng chỉ qua `verify_certificate`
- Xuất danh sách Active Learning (JSON / YOLO `.zip`)

## Cấu trúc gợi ý
```
skills/qc-report-export/
├── SKILL.md
├── manifest.json
├── src/
│   ├── Services/ReportExporter.php      # Xuất CSV/PDF
│   └── Services/CertificateSigner.php   # Ký & xác thực phiếu
├── controllers/
│   └── ReportController.php
└── templates/
    └── report_print.html
```

## Cách cài đặt (PHP)
```powershell
cd d:\ptpmmnm\app-php
# Không cần composer package đặc biệt, dùng ext-pdo, ext-gd có sẵn
copy skills\qc-report-export\src\* src\
copy skills\qc-report-export\controllers\* src\Controllers\
```

## Route đề xuất
| Path | Chức năng |
|------|-----------|
| `index.php?page=export_csv` | Xuất báo cáo CSV |
| `index.php?page=verify_certificate` | Xác thực chứng chỉ QC |
| `POST /v1/report/export` | API xuất báo cáo JSON |

## Giấy phép
MIT