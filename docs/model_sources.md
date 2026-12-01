# Nguồn Dữ Liệu Huấn Luyện, Cách Chia Tập & Mô Hình AI

## 1. Bộ dữ liệu bề mặt (NEU Surface Defect Database - NEU-DET)
- **Tên bộ dữ liệu:** NEU Surface Defect Database (Northeastern University).
- **Mục đích sử dụng:** Huấn luyện và đánh giá mô hình nhận diện khuyết tật bề mặt thép cán nóng trong công nghiệp.
- **Quy mô:** 1,800 ảnh grayscale (kích thước `200x200` pixels), chia đều thành 6 lớp khuyết tật (300 ảnh/lớp) cùng nhãn bounding box chuẩn Pascal VOC / YOLO.
- **6 Lớp khuyết tật chuẩn:**
  1. `crazing`: Vết rạn, nứt chân chim.
  2. `inclusion`: Tạp chất, đốm lạ lẫn trên bề mặt.
  3. `patches`: Mảng bám, đốm biến màu bề mặt.
  4. `pitted_surface`: Rỗ khí, lỗ li ti bề mặt.
  5. `rolled-in_scale`: Vảy cán oxit ép dính vào bề mặt.
  6. `scratches`: Vết cào, vết xước tuyến tính.
- **Nguồn tải:** http://faculty.neu.edu.cn/songkechen/zh/zdylm/263270/list/index.htm (hoặc bản mirror chuẩn YOLO trên Kaggle / Roboflow Universe).
- **Giấy phép bộ dữ liệu:** Sử dụng cho mục đích nghiên cứu học thuật và giảng dạy (Academic / Research Use).

## 2. Quy tắc chia tập Train / Validation / Test
- Áp dụng hàm `group_split_by_object()` trong `service-python/train/train_yolo.py`: các ảnh chụp từ **cùng một vật thể / tấm bề mặt** được nhóm vào **cùng một tập** (`train` 70%, `val` 15%, `test` 15%), tránh rò rỉ dữ liệu (data leakage) khi cùng một bề mặt xuất hiện ở cả tập huấn luyện và tập kiểm thử.
- Hàm tiền xử lý ảnh (`service-python/app/preprocess.py`) được dùng thống nhất cho cả quá trình thử mô hình và khi nhận yêu cầu từ ứng dụng PHP.

## 3. Kiến trúc Mô hình, Thư viện & Giấy phép
- **Mô hình chính:** Ultralytics YOLOv8 (`yolov8n.pt` / `yolov8s.pt`) — Giấy phép **AGPL-3.0**.
- **Framework Web & API:**
  - FastAPI, Uvicorn, Pydantic — Giấy phép **MIT**.
  - OpenCV (`opencv-python-headless`) — Giấy phép **Apache 2.0**.
  - Bootstrap 5 (CDN) cho giao diện PHP — Giấy phép **MIT**.
- **Cơ chế Fallback (OpenCV Baseline):** Khi chưa đặt file trọng số `service-python/models/best.pt`, `SurfaceDefectDetector` tự động chuyển sang bộ dò tìm OpenCV (Gaussian Blur Background Subtraction + Otsu Thresholding + Morphology Contour Analysis) và gắn nhãn `model_version` tương ứng (`yolov8n-surface-v1-opencv-baseline`) để kiểm thử toàn bộ luồng tích hợp PHP – Python – MySQL.
