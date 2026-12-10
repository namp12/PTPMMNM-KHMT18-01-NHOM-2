# Microservice AI Phát hiện Khuyết tật Bề mặt (`service-python`)

Phân hệ **AI Inference & Closed-Loop Retraining Microservice** xây dựng trên **FastAPI + Ultralytics YOLOv8 + OpenCV + NumPy**, cung cấp các API suy luận thời gian thực, giải thích mô hình (Explainable AI), chọn mẫu bất định (Active Learning) và tự huấn luyện lại ở chế độ nền.

---

## 1. Cấu trúc Phân hệ

```text
service-python/
├── app/
│   ├── config.py          # Cấu hình biến môi trường, ngưỡng AI, giới hạn bảo mật DoS/Bomb
│   ├── detector.py        # Lõi nhận diện: YOLOv8, WBF+IOS, TTA, Hybrid SAHI, Ensemble, 6-class OpenCV
│   ├── preprocess.py      # Đọc header chống Pixel Bomb, Image Quality Gate, Shading Correction, XAI Heatmap
│   ├── schemas.py         # Pydantic v2 schemas chuẩn hóa request/response
│   └── main.py            # FastAPI endpoints, Rate Limiter, LRU Model Cache, Shannon Entropy, Auto-Retrain
├── models/
│   ├── best.pt            # Trọng số chính YOLOv8n 15 lớp (NEU-DET + GC10-DET, mAP50 = 0.697)
│   ├── best_gc10.pt       # Trọng số phụ YOLOv8n 10 lớp (GC10-DET, mAP50 = 0.663)
│   └── README.md          # Hướng dẫn quản lý & nạp nóng trọng số
├── train/
│   ├── merge_datasets.py  # Công cụ kiểm tra nhãn & gộp nhiều bộ dữ liệu YOLO
│   ├── train_yolo.py      # Chia tập theo nhóm vật thể (chống data leakage) & huấn luyện YOLOv8
│   └── evaluate_baseline.py # Báo cáo đối chiếu OpenCV Baseline vs YOLOv8
├── tests/
│   ├── test_api.py        # Kiểm thử tích hợp các REST API endpoints
│   ├── test_detector.py   # Kiểm thử thuật toán NMS, WBF+IOS, Batched SAHI, TTA, Ensemble
│   ├── test_features.py   # Kiểm thử Image Quality Gate & phân hạng PASS/REWORK/SCRAP
│   ├── test_security.py   # Kiểm thử chặn Decompression Bomb, Zip Slip, Zip Bomb
│   └── test_dataset_merge.py # Kiểm thử hợp lệ nhãn YOLO & group split
├── train_surface_detector.py # Script huấn luyện đầy đủ / sinh dữ liệu tổng hợp kim loại
└── requirements.txt       # Danh sách thư viện Python
```

---

## 2. Đường ống Thị giác Máy tính & Học sâu (AI Vision Pipeline)

1. **Bảo vệ Đầu vào (Pixel Bomb Guard):** Đọc trực tiếp header nhị phân PNG (`IHDR`), JPEG (`SOF`), BMP (`DIB`) để từ chối ảnh vượt `MAX_IMAGE_PIXELS` (`25 MP`) trước khi giải mã vào RAM.
2. **Cổng Chất lượng Quang học (`assess_image_quality`):**
   - Tính độ sắc nét bằng phương sai Laplacian (`sharpness_score`), phát hiện nhòe chuyển động (`is_blurry`) và tự kích hoạt `unsharp_micro_detail()`.
   - Phát hiện gradient chiếu sáng xiên giữa 4 góc ảnh (`uneven_illumination`) để phẳng hóa trường sáng bằng `normalize_uneven_illumination()` (Flat-field + Bilateral filter).
   - Tự động kích hoạt **CLAHE** trên không gian màu `CIELAB` khi ảnh thiếu sáng (`UNDEREXPOSED`) hoặc độ tương phản thấp (`LOW_CONTRAST`).
3. **4 Chế độ Suy luận Thông minh (`_execute_smart_detection`):**
   - `standard`: YOLOv8 đơn khung với ngưỡng nhạy thích ứng từng lớp (`crazing: 0.78×`, `rolled_pit: 0.76×`) + bộ lọc đốm lóa gương (`_is_specular_glare_artifact`).
   - `tta` (`use_tta=true`): Gom batch 3 góc nhìn `[Gốc, Lật ngang, Lật dọc]` + **Weighted Box Fusion (WBF)**.
   - `hybrid-sahi` (`tiled_inference=true` hoặc tự động khi ảnh `> 1280px`): Kết hợp suy luận toàn khung + cắt lát chồng lấn theo batch + gộp **WBF & IOS Containment**.
   - `ensemble` (`ensemble=true`): Kết hợp đa mô hình `.pt` qua bộ đệm LRU + chuẩn hóa alias lớp + gộp **WBF**.
4. **Hậu xử lý Công nghiệp & Giải thích AI:**
   - Tính `%` diện tích bề mặt lỗi, xếp hạng `NONE / LOW / MEDIUM / HIGH / CRITICAL` và đề xuất `PASS / REWORK / SCRAP`.
   - Sinh bản đồ nhiệt chú ý khuyết tật (**XAI Saliency Heatmap**) và lưu điểm bất định **Margin + Binary Shannon Entropy** cho Active Learning.

---

## 3. Khởi chạy & Kiểm thử

```bash
# Cài đặt phụ thuộc
pip install -r requirements.txt

# Khởi chạy máy chủ phát triển
python -m uvicorn app.main:app --host 127.0.0.1 --port 8000 --reload

# Chạy toàn bộ bộ kiểm thử
pytest tests/ -v
```

---

## 4. Danh mục API Endpoints Tóm tắt

| Phương thức & Đường dẫn | Chức năng chính |
| :--- | :--- |
| `GET /health` · `GET /` | Kiểm tra sức khỏe dịch vụ, trạng thái nạp YOLOv8 & danh sách lớp |
| `GET /v1/classes` | Danh mục các lớp khuyết tật đang hoạt động |
| `GET /v1/stats` | Thống kê tổng lượt gọi, tổng lỗi theo lớp và độ trễ trung bình (`ms`) |
| `POST /v1/inspect` | Kiểm định ảnh Multipart (hỗ trợ `enhance_contrast`, `tiled_inference`, `use_tta`, `ensemble`, `include_heatmap`) |
| `POST /v1/inspect-base64` | Kiểm định ảnh qua JSON Base64 với đầy đủ tham số tương đương `/v1/inspect` |
| `POST /v1/inspect-batch` | Kiểm định hàng loạt tối đa 10 ảnh trong 1 request |
| `POST /v1/analyze-severity` | Phân tích chuyên sâu tỷ lệ diện tích lỗi & phân hạng `PASS / REWORK / SCRAP` |
| `POST /v1/explain-heatmap` | Sinh ảnh bản đồ nhiệt giải thích vùng chú ý AI (XAI Saliency Overlay) |
| `GET /v1/uncertainty-samples` | Lấy danh sách mẫu dự đoán bất định cao nhất ưu tiên gán nhãn Active Learning |
| `GET /v1/models/list` | Liệt kê các tệp trọng số `.pt` khả dụng trong `models/` |
| `POST /v1/models/reload` | Nạp nóng trọng số `.pt` mới không gián đoạn dịch vụ (thread-safe) |
| `POST /v1/compare-models` | Đối chứng song song A/B hai trọng số `.pt` trên cùng một ảnh bề mặt |
| `POST /v1/retrain` · `GET /v1/retrain/status` | Huấn luyện lại YOLOv8 ở chế độ nền từ gói `.zip` (có chống Zip Bomb & mAP50 Guard) |
