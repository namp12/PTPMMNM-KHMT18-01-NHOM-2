# Hướng Dẫn Đóng Góp & Quy Trình Làm Việc Nhóm (CONTRIBUTING)

Tài liệu này quy định các nguyên tắc làm việc nhóm trên GitHub cho dự án **Surface Defect Detection (Đề 23 - PTPMMNM)**.

## 1. Quy ước đặt tên nhánh (Branching Strategy)
Nhánh `main` luôn là nhánh ổn định để chạy demo. Không push code trực tiếp lên `main`.
- `feat/<tên-chức-năng>`: Phát triển tính năng mới (VD: `feat/php-export-csv`, `feat/yolo-inference`).
- `fix/<tên-lỗi>`: Sửa lỗi (VD: `fix/db-connection-timeout`).
- `docs/<tên-tài-liệu>`: Cập nhật tài liệu, sơ đồ kiến trúc.

## 2. Quy ước Commit Message
Sử dụng chuẩn Conventional Commits:
- `feat: thêm trang xem chi tiết và sửa nhãn kiểm định`
- `fix: sửa lỗi giải mã ảnh base64 khi tải ảnh PNG`
- `docs: cập nhật hướng dẫn cài đặt trong README.md`
- `test: bổ sung unit test cho endpoint /v1/inspect`

## 3. Quy trình Tạo Issue và Pull Request (PR)
1. Tạo **Issue** mô tả rõ công việc cần làm trước khi bắt đầu code.
2. Tạo nhánh mới từ `main`: `git checkout -b feat/ten-chuc-nang`.
3. Kiểm thử code chạy ổn định tại máy cá nhân (chạy `test_api.py` và `tests/run_tests.php`).
4. Push nhánh lên GitHub và mở **Pull Request** gắn liên kết tới Issue (`Closes #<số-issue>`).
5. Yêu cầu ít nhất 1 thành viên khác review code trước khi **Merge** vào `main`.
