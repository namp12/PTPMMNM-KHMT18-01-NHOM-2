# Thư mục chứa trọng số mô hình YOLOv8 (models/best.pt)

File trọng số được huấn luyện trên bộ dữ liệu bề mặt NEU Surface Defect Database.
Khi triển khai môi trường thực tế:
- Tải file trọng số `best.pt` (khoảng 6MB đối với YOLOv8n hoặc 22MB đối với YOLOv8s) và đặt tại đây: `service-python/models/best.pt`.
- Nếu chưa có file `best.pt`, dịch vụ AI sẽ tự động kích hoạt bộ dò tìm Heuristic/Baseline để phục vụ phát triển giao diện và kiểm thử luồng dữ liệu mà không bị crash.
