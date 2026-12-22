# Từ điển Dữ liệu (Data Dictionary) — Hệ thống QC/QMS Tích hợp AI

**Cơ sở dữ liệu:** `surface_defect_db` (`MySQL 8.0+`, `utf8mb4_unicode_ci`)  
**Quản lý phiên bản Schema:** `database/migrations/001_schema.sql` &rarr; `004_qms_phase1_foundation.sql` (chạy qua `php scripts/migrate_db.php`, không dùng DDL runtime trong Model).

---

## 1. Nhóm Bảng Hồ sơ Kiểm định & Bằng chứng Ảnh

### 1.1. `inspections` (Bảng chính lưu kết quả kiểm định bề mặt)
| Cột | Kiểu dữ liệu | Ý nghĩa nghiệp vụ |
| :--- | :--- | :--- |
| `id` | `INT PK AUTO_INCREMENT` | Mã định danh hồ sơ kiểm định (`#QC-00001`). |
| `request_id` | `VARCHAR(64) UNIQUE` | Mã idempotency chống gửi trùng request. |
| `product_code` | `VARCHAR(64)` | Mã định danh sản phẩm / tấm / cuộn. |
| `batch_no` | `VARCHAR(64)` | Mã lô sản xuất liên kết `production_batches.batch_no`. |
| `original_image` | `VARCHAR(255)` | Tham chiếu kho ảnh gốc Raw (`evidence/raw/...` ngoài web root). |
| `raw_image_sha256` | `CHAR(64)` | Mã băm SHA-256 bất biến của ảnh gốc Raw ngay tại thời điểm thu thập. |
| `result_image` | `VARCHAR(255)` | Tham chiếu ảnh AI khoanh vùng (`evidence/annotated/...`, tách biệt ảnh Raw). |
| `ai_status` | `ENUM('PENDING','OK','DEFECT','ERROR')` | Kết quả đề xuất thô từ dịch vụ AI. |
| `final_status` | `ENUM('PENDING','OK','DEFECT')` | Kết luận chất lượng hiện hành của sản phẩm. |
| `business_verdict` | `ENUM('AUTO_PASS','REVIEW_REQUIRED','UNCERTAIN','FAIL_RULE','PASS_AFTER_REWORK','MANUAL_OVERRIDE')` | Phán quyết QMS sau khi áp dụng `inspection_standards` &amp; QC Review. |
| `applied_standard_id` | `INT NULL` | Phiên bản tiêu chuẩn `inspection_standards.id` đã áp dụng. |
| `rule_violation_summary` | `VARCHAR(500)` | Tóm tắt điều khoản tiêu chuẩn bị vi phạm hoặc lý do fallback. |
| `rework_of_inspection_id` | `INT NULL` | Liên kết hồ sơ lỗi gốc khi kiểm định lại sau Rework. |
| `ncr_id` | `INT NULL` | Hồ sơ không phù hợp (`nonconformances.id`) được mở từ ca kiểm định này. |
| `defect_count` | `INT` | Tổng số vùng khuyết tật. |
| `confidence_score` | `DECIMAL(6,4)` | Độ tin cậy lớn nhất (`max_confidence`) từ mô hình AI. |
| `model_version` | `VARCHAR(64)` | Phiên bản mô hình AI đã suy luận (`yolov8n-surface-v1`, `best.pt` 15 lớp...). |
| `processing_time_ms` | `DECIMAL(8,2)` | Thời gian suy luận AI (ms). |
| `enhance_contrast` | `TINYINT(1)` | Cờ bật tiền xử lý tăng tương phản CLAHE. |
| `ai_bypassed` | `TINYINT(1)` | `1` khi AI offline/timeout và hệ thống chuyển sang `MANUAL_ONLY` Fallback. |
| `operator_id` / `reviewed_by` | `INT NULL` | Nhân viên vận hành chụp/tải ảnh và người xác nhận/ghi đè nhãn. |

### 1.2. `inspection_defects` (Chi tiết từng vùng khuyết tật `1-N`)
- Lưu tọa độ `bbox_x1, bbox_y1, bbox_x2, bbox_y2`, cột tính toán `area_px`, `defect_code` (tham chiếu `defect_catalog.code`, hỗ trợ đầy đủ **15 lớp lỗi công nghiệp** NEU-DET + GC10-DET), `confidence`, `severity` và cờ `is_false_positive` phục vụ đánh giá False Positive Rate &amp; Active Learning.

### 1.3. `inspection_logs` (Nhật ký kiểm toán từng ca kiểm định)
- Ghi vết toàn bộ sự kiện `UPLOAD_IMAGE`, `REWORK_REINSPECT`, `AI_INFERRED`, `AI_CALL_FAILED`, `MANUAL_BBOX`, `MARK_FALSE_POSITIVE`, `LABEL_OVERRIDE` kèm `previous_status`, `new_status`, `changed_by`, `reason`.

---

## 2. Nhóm Bảng Quản lý Lô Sản xuất & Phả hệ (Lot / Batch QMS)

- **`production_batches`:** Quản lý `batch_no` (khóa sau khi phát sinh kiểm định/CoA), `batch_name`, `material_type`, `po_number`, `material_lot`, `supplier_name`, `production_line`, `shift_code`, `target_quantity`, `standard_id`, `unit_cost_vnd`, `rework_unit_cost_vnd`, vòng đời trạng thái (`DRAFT` &rarr; `IN_INSPECTION` &rarr; `HOLD` / `PARTIAL_RELEASE` &rarr; `RELEASED` &rarr; `CLOSED` &rarr; `ARCHIVED`), `closed_reason`, `reopen_reason`.
- **`batch_lineages`:** Lưu phả hệ tách/gộp lô (`parent_batch_no`, `child_batch_no`, `relation_type` gồm `SPLIT_REWORK`, `SPLIT_HOLD`, `MERGE`, `moved_quantity`, `reason`).
- **`batch_audit_logs`:** Nhật ký bất biến có chuỗi băm SHA-256 (`prev_hash` &rarr; `record_hash`) lưu snapshot `old_value_json` và `new_value_json` khi sửa thông tin lô hoặc chuyển trạng thái vòng đời.
- **`batch_action_plans`:** Kế hoạch xử lý theo lô (`PASS`, `REWORK`, `SCRAP`, `HOLD`, `REINSPECT`).

---

## 3. Nhóm Bảng Tiêu chuẩn Kiểm tra, NCR/CAPA & Chữ ký Điện tử

- **`inspection_standards`:** Quản lý mã tiêu chuẩn (`standard_code`), `product_pattern`, `version`, `status` (`DRAFT`, `ACTIVE`, `RETIRED`), chế độ lấy mẫu (`INLINE_100`, `AQL_LOT`, `TIGHTENED_100`), ngưỡng `max_defect_count`, `max_defect_area_pct`, dải độ tin cậy (`min_review_confidence` .. `auto_pass_confidence`), `hold_defect_rate_pct` và hướng dẫn giới hạn trực quan (`visual_guide_notes`).
- **`inspection_standard_rules`:** Quy tắc chi tiết theo từng lớp lỗi (`defect_code`, `max_allowed_count`, `max_single_area_pct`, `forbidden_zone` gồm `NONE/BORDER/CENTER/LEFT/RIGHT/ANY`, `violation_action` gồm `QC_REVIEW/HOLD_BATCH/OPEN_NCR/SCRAP`).
- **`nonconformances`:** Hồ sơ NCR &amp; quyết định hội đồng MRB (`QUARANTINE`, `REWORK`, `SCRAP`, `USE_AS_IS`, `RETURN_TO_VENDOR`, `REINSPECT`), khu vực cách ly `quarantine_location`, phân tích nguyên nhân `preliminary_cause` / `root_cause`, và liên kết kiểm định lại `rework_inspection_id`.
- **`ncr_actions` &amp; `ncr_history`:** Các hành động CAPA (`CONTAINMENT`, `CORRECTIVE`, `PREVENTIVE`, `VERIFICATION`) và lịch sử chuyển bước `OPEN` &rarr; `UNDER_REVIEW` &rarr; `CONTAINED` &rarr; `ROOT_CAUSE_ANALYSIS` &rarr; `CORRECTIVE_ACTION` &rarr; `VERIFICATION` &rarr; `CLOSED`.
- **`qms_approvals`:** Bảng chữ ký điện tử bất biến có chuỗi băm SHA-256 (`prev_hash` &rarr; `signature_hash`) lưu `entity_type`, `entity_id`, `approval_level` (`QC_OPERATOR`, `QC_LEAD`, `QA_MANAGER`, `ADMIN`), `meaning_of_signature`, `comment`, `ip_address` và thời điểm ký.
- **`users` &amp; `model_registry` &amp; `schema_migrations`:** Phân quyền RBAC 4 vai trò (`qc_operator`, `qc_lead`, `qa_manager`, `admin`), quản lý phiên bản mô hình AI và lịch sử chạy SQL migration.
