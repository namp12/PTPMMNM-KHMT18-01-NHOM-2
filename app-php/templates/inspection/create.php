<?php
$pageTitle = "Tải ảnh kiểm tra bề mặt mới";
ob_start();
$fieldErrors = $fieldErrors ?? [];
$oldInput = $oldInput ?? [
    'product_code'         => '',
    'batch_no'             => '',
    'confidence_threshold' => '0.45',
    'operator_note'        => '',
    'enhance_contrast'     => false,
];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-cloud-arrow-up text-primary me-2"></i>Kiểm định bề mặt mới</h4>
        <p class="text-muted small mb-0">Tải ảnh sản phẩm để dịch vụ AI (YOLOv8) tự động khoanh vùng và phân loại lỗi</p>
    </div>
    <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Quay lại danh sách
    </a>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-4"
     x-data="{
        threshold: '<?= htmlspecialchars($oldInput['confidence_threshold']) ?>',
        fileName: '',
        fileSizeKb: 0,
        submitting: false,
        handleFile(e) {
            const f = e.target.files[0];
            if (f) {
                this.fileName = f.name;
                this.fileSizeKb = Math.round(f.size / 1024);
            }
        }
     }">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <form method="POST"
                      action="index.php?page=inspection_create"
                      enctype="multipart/form-data"
                      novalidate
                      @submit="submitting = true">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="product_code" class="form-label fw-semibold">Mã sản phẩm <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control <?= isset($fieldErrors['product_code']) ? 'is-invalid' : '' ?>"
                                   id="product_code"
                                   name="product_code"
                                   value="<?= htmlspecialchars($oldInput['product_code']) ?>"
                                   placeholder="VD: STEEL-ROLL-2026-01"
                                   required>
                            <?php if (isset($fieldErrors['product_code'])): ?>
                                <div class="invalid-feedback"><?= htmlspecialchars($fieldErrors['product_code']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label for="batch_no" class="form-label fw-semibold">Mã lô sản xuất</label>
                            <input type="text"
                                   class="form-control"
                                   id="batch_no"
                                   name="batch_no"
                                   list="activeBatchList"
                                   value="<?= htmlspecialchars($oldInput['batch_no']) ?>"
                                   placeholder="VD: BATCH-2026-A1">
                            <datalist id="activeBatchList">
                                <?php foreach (($activeBatches ?? []) as $ab): ?>
                                    <option value="<?= htmlspecialchars($ab['batch_no']) ?>"><?= htmlspecialchars($ab['material_type'] . ' (' . $ab['production_line'] . ')') ?></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Ảnh bề mặt cần kiểm tra <span class="text-danger">*</span></label>
                        <div id="dropzone"
                             class="preview-dropzone <?= isset($fieldErrors['surface_image']) ? 'border-danger bg-danger-subtle' : '' ?>"
                             onclick="document.getElementById('surface_image').click()">
                            <i class="bi bi-image fs-1 text-primary d-block mb-2"></i>
                            <div class="fw-semibold">Kéo thả ảnh vào đây hoặc nhấn để chọn tệp</div>
                            <div class="text-muted small">Hỗ trợ định dạng: JPG, JPEG, PNG, BMP</div>
                            <input type="file"
                                   id="surface_image"
                                   name="surface_image"
                                   class="d-none"
                                   accept=".jpg,.jpeg,.png,.bmp"
                                   @change="handleFile($event)"
                                   required>

                            <template x-if="fileName">
                                <div class="mt-2 badge bg-primary-subtle text-primary px-3 py-2" x-cloak>
                                    <i class="bi bi-file-earmark-image me-1"></i>
                                    <span x-text="fileName"></span> (<span x-text="fileSizeKb"></span> KB)
                                </div>
                            </template>

                            <div id="previewContainer" class="preview-image-container">
                                <img id="imagePreview" src="#" alt="Xem trước ảnh" class="img-fluid rounded border shadow-sm" style="max-height: 220px;">
                            </div>
                        </div>
                        <?php if (isset($fieldErrors['surface_image'])): ?>
                            <div class="text-danger small mt-1"><i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($fieldErrors['surface_image']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="confidence_threshold" class="form-label fw-semibold">
                                Ngưỡng tin cậy AI: <span class="badge bg-secondary" x-text="Number(threshold || 0.45).toFixed(2)"></span>
                            </label>
                            <input type="number"
                                   step="0.05"
                                   min="0.05"
                                   max="0.99"
                                   class="form-control <?= isset($fieldErrors['confidence_threshold']) ? 'is-invalid' : '' ?>"
                                   id="confidence_threshold"
                                   name="confidence_threshold"
                                   x-model="threshold"
                                   value="<?= htmlspecialchars($oldInput['confidence_threshold']) ?>">
                            <div class="text-danger small mt-1" x-show="Number(threshold) < 0.05 || Number(threshold) > 0.99" x-cloak>
                                Ngưỡng hợp lệ phải nằm trong khoảng 0.05 – 0.99.
                            </div>
                            <?php if (isset($fieldErrors['confidence_threshold'])): ?>
                                <div class="invalid-feedback"><?= htmlspecialchars($fieldErrors['confidence_threshold']) ?></div>
                            <?php else: ?>
                                <div class="form-text small">Mặc định: 0.45 (khoảng hợp lệ 0.05 - 0.99). Giảm xuống nếu muốn bắt cả các vết xước mờ.</div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6 d-flex align-items-center pt-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="enhance_contrast" name="enhance_contrast" value="1" <?= !empty($oldInput['enhance_contrast']) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="enhance_contrast">Bật tăng cường tương phản (CLAHE)</label>
                                <div class="form-text small">Khuyên dùng với ảnh kim loại thiếu sáng hoặc mờ.</div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="operator_note" class="form-label fw-semibold">Ghi chú của nhân viên QC</label>
                        <textarea class="form-control" id="operator_note" name="operator_note" rows="2" placeholder="Nhập mô tả dây chuyền, ca làm việc hoặc ghi chú thêm..."><?= htmlspecialchars($oldInput['operator_note']) ?></textarea>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <a href="index.php?page=inspection" class="btn btn-light px-4">Hủy bỏ</a>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold" :disabled="submitting">
                            <span x-show="!submitting"><i class="bi bi-cpu me-1"></i> Gửi AI phân tích &amp; Lưu kết quả</span>
                            <span x-show="submitting" x-cloak>
                                <span class="spinner-border spinner-border-sm me-1"></span> Đang gửi ảnh sang FastAPI AI...
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-info-circle text-primary me-1"></i> Hướng dẫn kiểm định
            </div>
            <div class="card-body small text-muted">
                <ol class="ps-3 mb-0">
                    <li class="mb-2">Nhập chính xác <strong>Mã sản phẩm</strong> và <strong>Mã lô</strong> để phục vụ truy xuất nguồn gốc và tránh tạo bản ghi trùng nếu gửi lại khi đơn đang Chưa chấm.</li>
                    <li class="mb-2">Chọn ảnh chụp bề mặt rõ nét (không bị rung nhòe).</li>
                    <li class="mb-2">Hệ thống sẽ chuyển tiếp ảnh qua <strong>FastAPI Service (Python)</strong> để nhận diện 6 loại khuyết tật theo chuẩn NEU-DET:
                        <ul class="mt-1">
                            <li><code>crazing</code> (Vết rạn)</li>
                            <li><code>inclusion</code> (Tạp chất)</li>
                            <li><code>patches</code> (Mảng bám/biến màu)</li>
                            <li><code>pitted_surface</code> (Rỗ bề mặt)</li>
                            <li><code>rolled-in_scale</code> (Vảy cán)</li>
                            <li><code>scratches</code> (Vết xước)</li>
                        </ul>
                    </li>
                    <li>Nếu dịch vụ Python đang tắt hoặc quá thời gian chờ, ảnh vẫn được lưu ở trạng thái <strong>Chưa chấm</strong> để bạn bấm <strong>Thử lại</strong> sau.</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
