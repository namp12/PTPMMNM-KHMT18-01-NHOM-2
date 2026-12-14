# Skill: camera-realtime-inspection

## Mô tả
Tích hợp **camera công nghiệp** vào trạm kiểm định QC. Cho phép chụp ảnh / quét real-time, vẽ khoanh vùng lỗi (bounding box) lên livestream và lưu kết quả vào storage riêng biệt.

## Tính năng chính
- Kết nối camera qua RTSP / USB / IP camera
- Quét ảnh đơn lẻ liên tục (auto-scan)
- Vẽ bounding box lên hình ảnh real-time (OpenCV overlay)
- Gửi ảnh sang Python AI (`/v1/inspect`) và hiển thị kết quả ngay
- Lưu ảnh gốc & ảnh kết quả vào `public/storage/uploads/` và `public/storage/results/`

## Cấu trúc gợi ý
```
skills/camera-realtime-inspection/
├── SKILL.md
├── manifest.json
├── src/
│   ├── Services/CameraClient.php      # Kết nối RTSP/USB camera
│   └── Controllers/InspectionCameraController.php
├── public/
│   └── assets/js/camera-stream.js     # Mjpeg/WebSocket livestream
└── configs/
    └── camera.php
```

## Cách cài đặt
```powershell
cd d:\ptpmmnm\service-python
pip install opencv-python-headless>=4.8.1.78 fastapi>=0.104.0 python-multipart>=0.0.6
```

## Route đề xuất (PHP)
| Path | Chức năng |
|------|-----------|
| `index.php?page=inspection_camera` | Trang quét camera real-time |
| `api_camera_live` | API lấy frame livestream |
| `api_camera_scan` | API chụp & gửi AI kiểm định |

## Giấy phép
MIT