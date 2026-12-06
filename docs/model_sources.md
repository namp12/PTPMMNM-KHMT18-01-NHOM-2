# Nguồn Dữ liệu & Trọng số Mô hình AI (`service-python/models/`)

Tài liệu ghi nhận các bộ dữ liệu công nghiệp và trọng số **YOLOv8** đã huấn luyện trong dự án.

---

## 1. Các Bộ Dữ liệu Đã Tích hợp (`data/datasets/` — Local Only)

> *Lưu ý:* Thư mục `data/datasets/` được loại trừ khỏi Git trong `.gitignore` do dung lượng lớn.

1. **NEU-DET (`data/datasets/neu-det-yolo`)**
   - Nguồn: `KeenForgeAI/NEU-DET-corrected` (Hugging Face, `5.399` tệp chuẩn YOLO).
   - 6 lớp: `crazing`, `inclusion`, `patches`, `pitted_surface`, `rolled-in_scale`, `scratches`.
2. **GC10-DET (`data/datasets/gc10-det`)**
   - Nguồn: `dronefreak/GC10-DET` (Hugging Face, `4.609` tệp chuẩn YOLO).
   - 10 lớp: `crease`, `crescent_gap`, `inclusion`, `oil_spot`, `punching_hole`, `rolled_pit`, `silk_spot`, `waist_folding`, `water_spot`, `welding_line`.
3. **Bộ Gộp 15 Lớp (`data/datasets/merged-surface-15`)**
   - Sinh bởi [merge_datasets.py](file:///d:/ptpmmnm/service-python/merge_datasets.py) (gộp chung lớp `inclusion` giữa NEU-DET và GC10-DET).
   - Quy mô: **`3.277` ảnh train + `410` ảnh validation** (`15` lớp).

---

## 2. Trọng số Đã Huấn luyện (`service-python/models/`)

| Tệp trọng số | Tập dữ liệu | Số lớp | Thông số huấn luyện (RTX 3050 6GB) | Kết quả Validation |
| :--- | :--- | :-: | :--- | :--- |
| [best.pt](file:///d:/ptpmmnm/service-python/models/best.pt) *(Mặc định)* | `merged-surface-15` | 15 | `yolov8n.pt`, 35 epochs, `imgsz=640`, `batch=16` | **mAP50 = `0.697`**, P `0.682`, R `0.664`, `2.4 ms/ảnh` |
| [best_gc10.pt](file:///d:/ptpmmnm/service-python/models/best_gc10.pt) | `gc10-det` | 10 | `yolov8n.pt`, 40 epochs, `imgsz=640`, `batch=16` | **mAP50 = `0.663`**, P `0.709`, R `0.620`, `1.8 ms/ảnh` |

---

## 3. Tái Huấn luyện / Fine-tune với Active Learning

1. Trên Web Portal, vào **Mô hình AI & Active Learning** → bấm **Xuất YOLO (.zip)** để tải về gói dữ liệu đã được nhân viên QC xác thực (`data.yaml`, `images/train/`, `labels/train/`).
2. Giải nén và chạy lệnh huấn luyện trên GPU:
   ```bash
   python service-python/train_surface_detector.py \
     --data /path/to/data.yaml \
     --epochs 50 \
     --imgsz 640 \
     --output service-python/models/best.pt
   ```
3. Bấm nút **Nạp trọng số lên AI** trên trang Quản lý Mô hình để cập nhật nóng cho FastAPI.
