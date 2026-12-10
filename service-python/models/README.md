# Thư mục Trọng số Mô hình YOLOv8 (`service-python/models/`)

Thư mục lưu trữ các tệp trọng số PyTorch Ultralytics YOLOv8 (`.pt`) phục vụ suy luận thời gian thực, tổ hợp đa mô hình (**Ensemble**), đối chứng **A/B Model Arena** và lưu phiên bản tự học **Active Learning**.

## 1. Các tệp trọng số đi kèm

| Tệp trọng số | Số lớp | Bộ dữ liệu huấn luyện | Chỉ số `mAP@50` | Vai trò |
| :--- | :-: | :--- | :-: | :--- |
| `best.pt` | `15` | Gộp **NEU-DET** (6 lớp) + **GC10-DET** (10 lớp) | `0.697` | Trọng số mặc định chính (`MODEL_PATH`) |
| `best_gc10.pt` | `10` | **GC10-DET** (thép cán nguội công nghiệp) | `0.663` | Trọng số đối chứng A/B & chạy kết hợp **Ensemble** |
| `best_al_<YYYYMMDD_HHMMSS>.pt` | `6`–`15` | Dữ liệu thực tế đã QC xác thực (**Active Learning**) | Tự động đánh giá | Sinh tự động sau mỗi chu kỳ `POST /v1/retrain` |

## 2. Cơ chế Nạp nóng, Ensemble & Dự phòng

- **Nạp nóng (Hot-Reload):** Có thể chuyển đổi qua lại giữa các tệp `.pt` trong thư mục này ngay trên giao diện Web (**Mô hình AI → Nạp trọng số lên AI**) hoặc gọi `POST /v1/models/reload` mà không cần khởi động lại container.
- **Tổ hợp Đa Mô hình (Ensemble):** Khi bật cờ `ensemble=true`, dịch vụ tự động kết hợp `best.pt` cùng các tệp `.pt` phụ trong thư mục này, chuẩn hóa tên lớp tương đương và hợp nhất bằng **Weighted Box Fusion (WBF)**.
- **Chế độ Dự phòng (Zero-Downtime Fallback):** Nếu chưa có tệp `.pt` hoặc môi trường chưa cài `ultralytics`, `SurfaceDefectDetector` tự động chuyển sang bộ dò **OpenCV Multi-Feature Baseline (6 lớp NEU-DET)** để hệ thống luôn vận hành liên tục.
