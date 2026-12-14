# Skill: developing-with-streamlit (Skill cũ của bạn)

## Mô tả
Hỗ trợ xây dựng **dashboard Streamlit** chạy song song với portal PHP. Dùng để theo dõi mô hình YOLOv8, xem heatmap giải thích AI (XAI), quản lý hàng đợi active learning và so sánh A/B model arena mà không cần viết lại frontend PHP.

## Ví dụ cấu trúc
```
skills/developing-with-streamlit/
├── SKILL.md
├── manifest.json
└── app/
    └── streamlit_app.py
```

## Cách cài đặt
1. Thêm `streamlit`, `pandas`, `plotly` vào `service-python/requirements.txt`.
2. Tạo file `streamlit_app.py` trong `skills/developing-with-streamlit/app/`.
3. Chạy: `streamlit run skills/developing-with-streamlit/app/streamlit_app.py --server.port 8501`.

## Dependencies
- streamlit>=1.28.0
- pandas>=2.0.0
- plotly>=5.0.0
- requests>=2.31.0

## Giấy phép
MIT