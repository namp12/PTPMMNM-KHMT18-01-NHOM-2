# Quy trình Kiểm soát Chất lượng Sản xuất (QC/QMS tích hợp AI — Giai đoạn 1)

## 1. Luồng nghiệp vụ khép kín (End-to-End QMS Flow)

```text
Sản xuất / Lấy mẫu theo Lô (DRAFT -> IN_INSPECTION)
  -> Thu thập ảnh đơn lẻ / hàng loạt / Camera (Lưu Raw ngoài web root + Băm SHA-256)
  -> AI YOLOv8n (15 lớp) phát hiện bất thường (hoặc Fallback MANUAL_ONLY khi AI offline)
  -> StandardEvaluator áp dụng Tiêu chuẩn kiểm tra & Business Rules (inspection_standards)
       ├── Đạt chuẩn: AUTO_PASS (hoặc PASS_AFTER_REWORK nếu là ca kiểm tra lại)
       ├── Vùng lưỡng lự: UNCERTAIN / REVIEW_REQUIRED -> Bắt buộc QC đối chiếu Visual Limit Guide
       └── Vi phạm tiêu chuẩn: FAIL_RULE -> Tự động HOLD Lô / Siết AQL sang TIGHTENED_100 / Mở NCR
  -> Cách ly & Tách lô lỗi (Split Lot -> BATCH-xxx-RW) để giải phóng phần đạt chuẩn (PARTIAL_RELEASE)
  -> Hội đồng MRB quyết định (Quarantine / Rework / Scrap / Use-As-Is / RTV)
  -> Thực hiện Rework Loop (bắt buộc quét lại đạt PASS_AFTER_REWORK) + Hoàn tất CAPA
  -> Phê duyệt nhiều cấp + Chữ ký điện tử xác thực lại mật khẩu (Hash-Chained E-Signature)
  -> Đóng NCR, Gộp lô / Phát hành CoA & Khóa sổ Lô (RELEASED -> CLOSED -> ARCHIVED)
```

---

## 2. Các phân hệ Giai đoạn 1 đã triển khai

1. **Bảo vệ toàn vẹn bằng chứng ảnh (`EvidenceStorage` + `MediaController`):**
   - Tách biệt hoàn toàn ảnh gốc (`app-php/storage/evidence/raw/`) và ảnh AI vẽ đè (`app-php/storage/evidence/annotated/`) nằm ngoài `public/`.
   - Khóa truy cập HTTP trực tiếp vào `/storage/` (`.htaccess` + Nginx `403`); mọi ảnh chỉ được phục vụ qua `index.php?page=media` có kiểm tra phiên đăng nhập và chữ ký HMAC-SHA256 có thời hạn.
   - Lưu `raw_image_sha256` khi thu thập và đối chiếu trực tiếp trên màn hình review (`VERIFIED` / `TAMPERED`).
2. **Tiêu chuẩn kiểm tra & Business Rules (`index.php?page=standards`):**
   - Quản lý phiên bản tiêu chuẩn (`DRAFT` &rarr; `ACTIVE` &rarr; `RETIRED`), chế độ lấy mẫu (`INLINE_100`, `AQL_LOT`, `TIGHTENED_100`), ngưỡng số lỗi, diện tích %, vùng cấm (`ANY`, `CENTER`, `BORDER`, `LEFT`, `RIGHT`) và Visual Boundary Guide (`OK / Limit Sample / NG`).
   - Tự động đánh giá sau mỗi lần suy luận AI qua `StandardEvaluator::evaluateAndApply()`.
3. **Quản lý Lô nâng cao (`index.php?page=batches` & `index.php?page=batch_detail`):**
   - Sửa thông tin lô có kiểm soát (khóa `batch_no` khi đã có dữ liệu, ghi snapshot JSON cũ/mới vào `batch_audit_logs` chuỗi băm SHA-256).
   - Vòng đời đầy đủ, bắt buộc lý do khi mở lại lô đã đóng, bắt buộc E-Signature khi giải phóng lô `HOLD`.
   - Tách lô lỗi (`SPLIT_REWORK`) và Gộp lô (`MERGE`) lưu bảng phả hệ `batch_lineages`.
   - So sánh 2 lô (`Batch Comparison`), ước tính chi phí chất lượng COQ (`HOLD Value`, `Rework`, `Scrap`) và **5 biểu đồ ngay trong từng lô** (Pareto 80/20, SPC Run Chart, Breakdown phán quyết, Histogram diện tích lỗi, Heatmap Lô vs Toàn nhà máy).
4. **NCR, MRB, Rework Loop & Phê duyệt 3 cấp (`index.php?page=ncr`):**
   - Phân quyền 3 tầng nghiệp vụ: `qc_operator` &rarr; `qc_lead` &rarr; `qa_manager` (cùng `admin`).
   - Bắt buộc hoàn tất vòng lặp Rework (`PASS_AFTER_REWORK`) và đóng toàn bộ hành động CAPA trước khi `QA Manager` ký số E-Signature đóng NCR.

---

## 3. Lộ trình Giai đoạn 2 & 3 tiếp theo

- **Giai đoạn 2:** Model Governance đầy đủ (Shadow Mode, Replay/Simulation trên tập lịch sử, Canary Rollback), Golden Sample đầu ca, Anti-Bypass nâng cao, Shift Lock cuối ca và xuất tự động 8D Report PDF.
- **Giai đoạn 3:** Tích hợp MES/ERP/WMS/PLC qua Webhook queue có Dead-Letter Queue, Supplier Scorecard IQC và SSO/OIDC + MFA phần cứng.
