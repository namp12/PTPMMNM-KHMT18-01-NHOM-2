# Báo cáo Thẩm định Mô hình AI & Chỉ số Nghiệp vụ QMS (AI Validation Report)

## 1. Cấu hình Mô hình & Tập dữ liệu Thẩm định

- **Kiến trúc:** `YOLOv8n` (`service-python/models/best.pt`, ~`6.5 MB`) kết hợp chế độ cắt lát **SAHI Tiled Inference** (`640x640`, overlap `0.20`, IoU NMS `0.45`) và tiền xử lý **CLAHE**.
- **Tập dữ liệu hợp nhất (15 lớp khuyết tật công nghiệp):** Gộp từ **NEU-DET** (6 lớp) và **GC10-DET** (10 lớp, chuẩn hóa `inclusion`) với **3.277 ảnh Train / 410 ảnh Validation**:
  - `crazing`, `inclusion`, `patches`, `pitted_surface`, `rolled-in_scale`, `scratches`, `crease`, `crescent_gap`, `inclusion_gc10`, `oil_spot`, `punching_hole`, `rolled_pit`, `silk_spot`, `waist_folding`, `water_spot` / `welding_line`.

## 2. Kết quả Thực nghiệm Kỹ thuật (Validation Set)

| Chỉ số | OpenCV Heuristic Baseline | YOLOv8n 15 lớp (`best.pt`) | Ghi chú đánh giá |
| :--- | :---: | :---: | :--- |
| **mAP@0.50** | N/A (không phân lớp) | **`0.6970`** | Đạt `> 0.92` trên các lớp chủ lực (`punching_hole 0.939`, `scratches 0.935`, `crescent_gap 0.932`, `patches 0.924`) |
| **Precision** | ~`0.41` | **`0.6820`** | Giảm mạnh báo động giả nhờ lọc lóa sáng &amp; ngưỡng theo lớp |
| **Recall** | ~`0.52` | **`0.6640`** | Cải thiện khả năng bắt vết nứt mảnh (`crazing`) khi bật CLAHE + SAHI |
| **Độ trễ suy luận TB** | `8.5 ms` | **`2.4 ms` (GPU RTX 3050)** | Đáp ứng kiểm định trực tuyến `100% Inline Inspection` |

---

## 3. Chính sách Ngưỡng Quyết định & Quản trị Rủi ro QMS

Hệ thống **không để AI tự ý đóng quyết định cuối cùng không kiểm soát** mà áp dụng ma trận phán quyết `StandardEvaluator`:

1. **Dải độ tin cậy 3 vùng (Confidence Band Policy):**
   - `confidence >= auto_pass_confidence (0.85)`: Đủ độ tin cậy để kích hoạt tự động `AUTO_PASS` (nếu 0 lỗi) hoặc `FAIL_RULE` (nếu vi phạm rule tiêu chuẩn).
   - `0.50 <= confidence < 0.85`: Gắn nhãn `REVIEW_REQUIRED` — bắt buộc nhân viên QC đối chiếu **Visual Boundary Guide** (`OK / Limit Sample / NG`).
   - `confidence < min_review_confidence (0.50)`: Gắn nhãn `UNCERTAIN` — đẩy vào hàng đợi ưu tiên **Uncertainty Review Queue** &amp; Active Learning.
2. **Theo dõi Chỉ số Nghiệp vụ Nhà máy (Business AI Metrics):**
   - **False Positive Rate thực tế:** Đo trực tiếp từ tỷ lệ vùng lỗi bị QC đánh dấu `is_false_positive = 1` trên bảng `inspection_defects`.
   - **QC Override Rate:** Đo từ tỷ lệ bản ghi có `business_verdict = 'MANUAL_OVERRIDE'` và sự kiện `LABEL_OVERRIDE` trong `inspection_logs`.
   - **AI Offline / Fallback Rate:** Đo từ tỷ lệ bản ghi có cờ `ai_bypassed = 1` (chế độ `MANUAL_ONLY` khi FastAPI bảo trì hoặc quá thời gian chờ).
3. **Chốt chặn An toàn khi Tự học (`Auto-Evaluate Guard`):**
   - Tác vụ `Auto-Retrain` chỉ được kích hoạt chủ động qua `POST /v1/retrain` (đã tách hoàn toàn khỏi request `GET`), chia dữ liệu `Stratified Split 80/20`, và từ chối nạp nóng nếu `mAP50` mới thấp hơn mô hình đang vận hành quá `0.02`.
