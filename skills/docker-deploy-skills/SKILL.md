# Skill: docker-deploy-skills

## Mô tả
Cung cấp **templates triển khai Docker** cho toàn bộ hệ thống PTPMMNM: Nginx gateway, PHP-FPM portal, Python AI FastAPI, MySQL 8. Đánh dấu `required` vì dự án opensource cần dễ cài đặt cho người dùng khác.

## Tính năng chính
- `docker-compose.yml` với 4 container: nginx, php, python-ai, mysql
- Healthcheck cho mỗi service (`curl /health`, `mysqladmin ping`)
- Bảo mật: `no-new-privileges:true`, restart `unless-stopped`
- Volume mappings cho `models/`, `storage/`, `migrations/`
- Script khởi chạy cho WSL2 / Linux / Windows

## Cấu trúc gợi ý
```
skills/docker-deploy-skills/
├── SKILL.md
├── manifest.json
├── docker/
│   ├── nginx/
│   │   ├── Dockerfile
│   │   └── qc-gateway.conf
│   ├── php/
│   │   └── Dockerfile
│   ├── python/
│   │   └── Dockerfile
│   └── compose/
│       └── docker-compose.prod.yml
├── scripts/
│   ├── start_qc.ps1          # Windows PowerShell
│   └── start_qc.sh           # Linux / WSL2
└── .env.example
```

## Cách cài đặt
```powershell
cd d:\ptpmmnm
copy skills\docker-deploy-skills\scripts\start_qc.ps1 .
.\start_qc.ps1
```
Hoặc trên Linux/WSL2:
```bash
cd d:\ptpmmnm
cp skills/docker-deploy-skills/scripts/start_qc.sh .
chmod +x start_qc.sh
./start_qc.sh
```

## Port mặc định
| Service | Port | Mục đích |
|---------|------|----------|
| Nginx Gateway | 8080 | Portal QC web |
| PHP-FPM | 9000 | Backend PHP (vnitřni) |
| Python AI | 8000 | API YOLOv8 |
| MySQL | 3306 | Cơ sở dữ liệu |

## Giấy phép
MIT