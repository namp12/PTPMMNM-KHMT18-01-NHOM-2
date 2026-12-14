# Skill: ai-model-registry

## Mô tả
Quản lý **phiên bản mô hình AI** (YOLOv8 `.pt`) trong dự án mã nguồn opensource. Cho phép:
- Đăng ký nhiều trọng số (`best.pt`, `best_gc10.pt`, v.v.)
- Nạp nóng (hot-reload) mô hình mới không gián đoạn dịch vụ
- Chạy **A/B Model Arena** so sánh hai trọng số trên cùng ảnh bề mặt
- LRU Model Cache (~10 model) để phục vụ nhanh
- Guard mAP50 trước khi thay thế mô hình chính

## Cấu trúc gợi ý
```
skills/ai-model-registry/
├── SKILL.md
├── manifest.json
├── registry/
│   ├── model_registry.py      # Quản lý danh sách .pt và alias lớp
│   └── model_cache.py         # LRU cache cho YOLOv8
├── api/
│   └── model_endpoints.py     # FastAPI: /v1/models/list, /reload, /compare-models
└── configs/
    └── model_registry.yaml
```

## Cách cài đặt (Python / FastAPI)
```powershell
cd d:\ptpmmnm\service-python
pip install ultralytics>=8.0.200 fastapi>=0.104.0 pydantic>=2.5.0
# Copy thư mục registry/ và api/ vào service-python/app/ nếu cần
```

## Endpoints đề xuất
| Method | Path | Chức năng |
|--------|------|-----------|
| GET | `/v1/models/list` | Liệt kê tệp `.pt` trong `models/` |
| POST | `/v1/models/reload` | Nạp nóng trọng số mới (thread-safe) |
| POST | `/v1/compare-models` | Đối chứng A/B hai trọng số trên cùng ảnh |

## Giấy phép
MIT