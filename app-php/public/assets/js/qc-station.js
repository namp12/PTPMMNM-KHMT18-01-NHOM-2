// Client-side interactions for QC surface inspection

document.addEventListener('DOMContentLoaded', () => {
    // 1. Preview ảnh khi tải lên trong form Create
    const fileInput = document.getElementById('surface_image');
    const previewContainer = document.getElementById('previewContainer');
    const imagePreview = document.getElementById('imagePreview');
    const dropzone = document.getElementById('dropzone');

    if (fileInput && imagePreview) {
        fileInput.addEventListener('change', function () {
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    imagePreview.src = e.target.result;
                    if (previewContainer) previewContainer.style.display = 'block';
                };
                reader.readAsDataURL(file);
            }
        });

        if (dropzone) {
            dropzone.addEventListener('dragover', (e) => {
                e.preventDefault();
                dropzone.classList.add('border-primary');
            });
            dropzone.addEventListener('dragleave', () => {
                dropzone.classList.remove('border-primary');
            });
            dropzone.addEventListener('drop', (e) => {
                e.preventDefault();
                dropzone.classList.remove('border-primary');
                if (e.dataTransfer.files.length) {
                    fileInput.files = e.dataTransfer.files;
                    fileInput.dispatchEvent(new Event('change'));
                }
            });
        }
    }

    // 2. Xác nhận trước khi override trạng thái kiểm định
    const overrideForm = document.getElementById('qcOverrideForm');
    if (overrideForm) {
        overrideForm.addEventListener('submit', function (e) {
            const selectedStatus = document.querySelector('input[name="override_status"]:checked');
            if (!selectedStatus) {
                e.preventDefault();
                alert('Vui lòng chọn trạng thái kiểm định bạn muốn cập nhật.');
                return;
            }
            const confirmMsg = `Bạn có chắc chắn muốn thay đổi trạng thái kiểm định sang [${selectedStatus.value}] không? Thao tác này sẽ được lưu vào lịch sử kiểm toán.`;
            if (!confirm(confirmMsg)) {
                e.preventDefault();
            }
        });
    }
});
