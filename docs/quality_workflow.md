# Quy trình QC/QMS hiện tại và phạm vi pilot

## Luồng nghiệp vụ

```text
Kiểm tra ảnh/camera
  -> AI đề xuất kết quả
  -> QC review / override có lý do
  -> HOLD hoặc phân loại xử lý
  -> Mở NCR
  -> Ghi CAPA action
  -> QA/QC Lead phê duyệt đóng
```

## Đã triển khai trong QMS pilot

- Migration `003_qms_ncr_capa.sql` gồm `inspection_standards`, `nonconformances`, `ncr_history`, `ncr_actions` và `qms_approvals`.
- Route `index.php?page=ncr` có CSRF, RBAC khi chuyển trạng thái, mở NCR từ hồ sơ kiểm định, ghi action CAPA và phê duyệt đóng.
- Khi đóng NCR, hệ thống yêu cầu `meaning_of_signature` và nhận xét phê duyệt, sau đó ghi `qms_approvals` và `ncr_history`.
- `BatchModel` không còn tạo/sửa schema trong constructor; migration phải được chạy trước khi ứng dụng sử dụng QMS.

## Chưa phải production-ready

- Chưa có MFA/e-signature cryptographic hoặc tích hợp SSO.
- Chưa có UI quản trị phiên bản `inspection_standards` và chưa áp dụng rule tiêu chuẩn vào kết quả AI.
- Chưa có MRB nhiều thành viên, quarantine vật lý, file bằng chứng, 8D/CoA/CoC, MES/ERP hay workflow escalation/SLA.
- Vai trò `admin`/`qc_lead` hiện đại diện cho người phê duyệt pilot; doanh nghiệp cần tách `QA Manager` trước khi production.