# Skill: active-learning-queue

## Mô tả
Hàng đợi **Active Learning** lấy mẫu dự đoán bất định cao nhất để ưu tiên gán nhãn nhân sự QC, sau đó xuất dữ liệu định dạng YOLO (`.zip`) để huấn luyện lại mô hình.

## Tính năng chính
- Tính **Margin Confidence** và **Binary Shannon Entropy** cho mỗi dự đoán
- Hàng đợi ưu tiên: các ảnh có độ bất định cao nhất lên đầu
- Trạng thái mẫu: `PENDING`, `LABELING`, `LABELED`, `REJECTED`
- Xuất tập dữ liệu Active Learning thành `.zip` định dạng YOLO
- Kích hoạt **Auto-Retrain** khi đủ số lượng mẫu mới (mặc định 50 ảnh)

## Cấu trúc gợi ý
```
skills/active-learning-queue/
├── SKILL.md
├── manifest.json
├── queue/
│   ├── uncertainty_scorer.py    # Tính margin + entropy
│   └── sample_queue.py          # Hàng đợi ưu tiên
├── export/
│   └── yolo_exporter.py         # Xuất .zip định dạng YOLO
└── api/
    └── uncertainty_endpoints.py # GET /v1/uncertainty-samples
```

## Cách cài đặt
```powershell
cd d:\ptpmmnm\service-python
pip install numpy>=1.26.0 fastapi>=0.104.0 python-multipart>=0.0.6
```

## Endpoint đề xuất
| Method | Path | Chức năng |
|--------|------|-----------|
| GET | `/v1/uncertainty-samples` | Lấy danh sách mẫu bất định cao nhất để gán nhãn |

## Giấy phép
MIT