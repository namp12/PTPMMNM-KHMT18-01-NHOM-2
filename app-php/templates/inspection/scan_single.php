<?php
$pageTitle = 'Kiểm định đơn lẻ';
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

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-cloud-arrow-up-fill"></i>
            <span>Kiểm định đơn lẻ</span>
        </div>
        <h1 class="page-title">Tải Ảnh Bề Mặt Mới</h1>
        <p class="page-subtitle">Gửi ảnh sản phẩm sang dịch vụ AI FastAPI (YOLOv8 / OpenCV) để tự động khoanh vùng và phân loại 6 nhóm lỗi</p>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php?page=inspection_camera" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-camera-video"></i>
            <span>Dùng Camera</span>
        </a>
        <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Danh sách</span>
        </a>
    </div>
</div>

<?php if (!empty($stationGate) && empty($stationGate['allowed'])): ?>
    <div class="alert alert-warning border-warning shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <i class="bi bi-shield-lock-fill me-1"></i>
            <strong>Cổng kiểm soát Ca sản xuất:</strong> <?= htmlspecialchars((string)$stationGate['reason'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <a href="index.php?page=shifts" class="btn btn-warning btn-sm fw-semibold">Mở Vận hành Ca &amp; Test Golden Sample</a>
    </div>
<?php elseif (!empty($stationGate['shift'])): ?>
    <div class="alert alert-success py-2 small d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <i class="bi bi-check-circle-fill me-1"></i>
            Trạm sẵn sàng (<strong>STATION_READY</strong>) · Ca <code><?= htmlspecialchars((string)$stationGate['shift']['shift_code'], ENT_QUOTES, 'UTF-8') ?></code>
            · Dây chuyền <code><?= htmlspecialchars((string)$stationGate['shift']['production_line'], ENT_QUOTES, 'UTF-8') ?></code> (Đã đạt Golden Sample OK + NG đầu ca)
        </div>
        <a href="index.php?page=shifts" class="small fw-semibold text-decoration-none">Quản lý Ca &rarr;</a>
    </div>
<?php endif; ?>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<!-- HỖ TRỢ SÚNG BẮN MÃ VẠCH USB (BARCODE / QR SCANNER) -->
<div class="qc-card mb-3" style="border-left: 4px solid var(--qc-success);">
    <div class="qc-card-body py-2 px-3 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 small">
            <i class="bi bi-upc-scan text-success fs-5"></i>
            <div>
                <div class="fw-bold">Chế độ Súng Bắn Mã Vạch USB (Barcode / QR)</div>
                <div class="text-muted" style="font-size:0.76rem;">Bắn tem cuộn dạng <code>MÃ-LÔ|MÃ-SP</code> (VD: <code>BATCH-2026-A1|SP-009</code>) hoặc chỉ <code>MÃ-SP</code> rồi nhấn Enter để tự điền nhanh</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2" style="min-width: 280px;">
            <input type="text"
                   id="usbBarcodeInput"
                   class="form-control form-control-sm font-mono"
                   placeholder="Đặt con trỏ vào đây & bắn mã..."
                   autocomplete="off"
                   onkeydown="if(event.key==='Enter'){event.preventDefault(); qcApplyUsbBarcode(this);}">
            <span id="usbBarcodeStatus" class="badge bg-success d-none">Đã nhận mã!</span>
        </div>
    </div>
</div>
<script>
function qcApplyUsbBarcode(el) {
    const raw = (el.value || '').trim();
    if (!raw) return;
    let batchNo = '', prodCode = raw;
    if (raw.includes('|')) {
        const parts = raw.split('|');
        batchNo = (parts[0] || '').trim();
        prodCode = (parts[1] || '').trim();
    } else if (raw.includes(';')) {
        const parts = raw.split(';');
        batchNo = (parts[0] || '').trim();
        prodCode = (parts[1] || '').trim();
    }
    const pInput = document.querySelector('input[name="product_code"]');
    const bInput = document.querySelector('input[name="batch_no"]');
    if (pInput && prodCode) pInput.value = prodCode;
    if (bInput && batchNo) bInput.value = batchNo;
    el.value = '';
    const st = document.getElementById('usbBarcodeStatus');
    if (st) { st.classList.remove('d-none'); setTimeout(() => st.classList.add('d-none'), 2000); }
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (AudioCtx) {
            const ctx = new AudioCtx(); const osc = ctx.createOscillator(); const g = ctx.createGain();
            osc.frequency.setValueAtTime(1200, ctx.currentTime); g.gain.setValueAtTime(0.1, ctx.currentTime);
            osc.connect(g); g.connect(ctx.destination); osc.start(); osc.stop(ctx.currentTime + 0.08);
        }
    } catch (e) {}
}
</script>

<div class="row g-4"
     x-data="{
        threshold: '<?= htmlspecialchars((string)$oldInput['confidence_threshold'], ENT_QUOTES, 'UTF-8') ?>',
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
        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-sliders text-primary"></i>
                    <span>Thông số mẫu kiểm định</span>
                </h2>
            </div>
            <div class="qc-card-body">
                <form method="POST"
                      action="index.php?page=inspection_create"
                      enctype="multipart/form-data"
                      novalidate
                      @submit="submitting = true">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <?php if (!empty($reworkOfId)): ?>
                        <input type="hidden" name="rework_of_inspection_id" value="<?= (int)$reworkOfId ?>">
                        <input type="hidden" name="ncr_id" value="<?= (int)($linkedNcrId ?? 0) ?>">
                        <div class="alert alert-warning py-2 small d-flex align-items-center gap-2 mb-3">
                            <i class="bi bi-arrow-repeat fs-5"></i>
                            <div>
                                <strong>Vòng lặp Rework QMS:</strong> Đang kiểm định lại sản phẩm sau gia công sửa lỗi cho hồ sơ gốc <code>#<?= (int)$reworkOfId ?></code><?= !empty($linkedNcrId) ? (' (NCR #' . (int)$linkedNcrId . ')') : '' ?>. Nếu đạt chuẩn, hệ thống sẽ gắn nhãn <code>PASS_AFTER_REWORK</code>.
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="product_code" class="form-label">Mã sản phẩm <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control font-mono <?= isset($fieldErrors['product_code']) ? 'is-invalid' : '' ?>"
                                   id="product_code"
                                   name="product_code"
                                   value="<?= htmlspecialchars((string)$oldInput['product_code'], ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="VD: STEEL-ROLL-2026-01"
                                   required>
                            <?php if (isset($fieldErrors['product_code'])): ?>
                                <div class="invalid-feedback"><?= htmlspecialchars((string)$fieldErrors['product_code'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label for="batch_no" class="form-label">Mã lô sản xuất</label>
                            <input type="text"
                                   class="form-control font-mono"
                                   id="batch_no"
                                   name="batch_no"
                                   list="activeBatchList"
                                   value="<?= htmlspecialchars((string)$oldInput['batch_no'], ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="VD: BATCH-2026-A1">
                            <datalist id="activeBatchList">
                                <?php foreach (($activeBatches ?? []) as $ab): ?>
                                    <option value="<?= htmlspecialchars((string)$ab['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string)($ab['material_type'] ?? '') . ' (' . ($ab['production_line'] ?? '') . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="surface_image">Ảnh bề mặt cần kiểm tra <span class="text-danger">*</span></label>
                        <div id="dropzone"
                             class="qc-dropzone <?= isset($fieldErrors['surface_image']) ? 'border-danger' : '' ?>"
                             role="button"
                             tabindex="0"
                             onclick="document.getElementById('surface_image').click()"
                             @keydown.enter.prevent="document.getElementById('surface_image').click()"
                             @keydown.space.prevent="document.getElementById('surface_image').click()">
                            <i class="bi bi-cloud-arrow-up fs-1 text-primary d-block mb-2"></i>
                            <div class="fw-semibold">Kéo thả ảnh vào đây hoặc nhấn để chọn tệp</div>
                            <div class="text-muted small mt-1">Định dạng hỗ trợ: <span class="font-mono">JPG, JPEG, PNG, BMP</span></div>

                            <input type="file"
                                   id="surface_image"
                                   name="surface_image"
                                   class="d-none"
                                   accept=".jpg,.jpeg,.png,.bmp"
                                   @change="handleFile($event)"
                                   required>

                            <template x-if="fileName">
                                <div class="mt-3 d-inline-flex align-items-center gap-2 status-pill status-accent font-mono" x-cloak>
                                    <i class="bi bi-file-earmark-image"></i>
                                    <span x-text="fileName"></span>
                                    <span>(<span x-text="fileSizeKb"></span> KB)</span>
                                </div>
                            </template>

                            <div id="previewContainer" class="preview-image-container mt-3">
                                <div class="qc-preview-frame d-inline-block">
                                    <img id="imagePreview" src="#" alt="Xem trước ảnh bề mặt" class="img-fluid rounded" style="max-height: 220px;">
                                </div>
                            </div>
                        </div>
                        <?php if (isset($fieldErrors['surface_image'])): ?>
                            <div class="text-danger small mt-1"><i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars((string)$fieldErrors['surface_image'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="confidence_threshold" class="form-label d-flex justify-content-between">
                                <span>Ngưỡng tin cậy AI</span>
                                <span class="status-pill status-neutral font-mono" x-text="Number(threshold || 0.45).toFixed(2)"></span>
                            </label>
                            <input type="number"
                                   step="0.05"
                                   min="0.05"
                                   max="0.99"
                                   class="form-control font-mono <?= isset($fieldErrors['confidence_threshold']) ? 'is-invalid' : '' ?>"
                                   id="confidence_threshold"
                                   name="confidence_threshold"
                                   x-model="threshold"
                                   value="<?= htmlspecialchars((string)$oldInput['confidence_threshold'], ENT_QUOTES, 'UTF-8') ?>">
                            <div class="text-danger small mt-1" x-show="Number(threshold) < 0.05 || Number(threshold) > 0.99" x-cloak>
                                Ngưỡng hợp lệ phải nằm trong khoảng 0.05 – 0.99.
                            </div>
                            <?php if (isset($fieldErrors['confidence_threshold'])): ?>
                                <div class="invalid-feedback"><?= htmlspecialchars((string)$fieldErrors['confidence_threshold'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php else: ?>
                                <div class="form-text small">Mặc định 0.45. Giảm xuống để bắt các vết xước mảnh.</div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6 d-flex flex-column justify-content-center pt-md-3 gap-2">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="enhance_contrast" name="enhance_contrast" value="1" <?= !empty($oldInput['enhance_contrast']) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="enhance_contrast">Bật tăng cường tương phản (CLAHE)</label>
                                <div class="form-text small">Khuyên dùng với ảnh kim loại thiếu sáng hoặc mờ.</div>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="tiled_inference" name="tiled_inference" value="1" <?= !empty($oldInput['tiled_inference']) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="tiled_inference">Quét siêu chi tiết (Hybrid SAHI + WBF)</label>
                                <div class="form-text small">Kết hợp toàn khung + cắt lát ảnh lớn để bắt lỗi siêu nhỏ (crazing, rolled_pit).</div>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="use_tta" name="use_tta" value="1" <?= !empty($oldInput['use_tta']) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="use_tta">Tăng cường đa góc nhìn (TTA + WBF)</label>
                                <div class="form-text small">Suy luận 3 phép biến đổi hướng + Weighted Box Fusion tăng độ chính xác.</div>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="ensemble" name="ensemble" value="1" <?= !empty($oldInput['ensemble']) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="ensemble">Tổ hợp đa mô hình (Multi-Model Ensemble)</label>
                                <div class="form-text small">Hợp nhất dự đoán từ <code>best.pt</code> + <code>best_gc10.pt</code> để giảm bỏ sót lỗi.</div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="operator_note" class="form-label">Ghi chú của nhân viên QC</label>
                        <textarea class="form-control" id="operator_note" name="operator_note" rows="2" placeholder="Nhập mô tả dây chuyền, ca làm việc hoặc ghi chú thêm..."><?= htmlspecialchars((string)$oldInput['operator_note'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                        <a href="index.php?page=inspection" class="btn btn-outline-secondary px-4">Hủy bỏ</a>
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
        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-info-circle text-primary"></i>
                    <span>Quy trình &amp; 6 Nhóm lỗi chuẩn</span>
                </h2>
            </div>
            <div class="qc-card-body small text-muted">
                <ol class="ps-3 mb-3">
                    <li class="mb-2">Nhập chính xác <strong>Mã sản phẩm</strong> và <strong>Mã lô</strong> để truy xuất nguồn gốc và chống trùng bản ghi Pending.</li>
                    <li class="mb-2">Chọn ảnh chụp bề mặt rõ nét, ít lóa sáng.</li>
                    <li class="mb-2">Nếu dịch vụ AI tạm ngắt, hệ thống vẫn lưu ảnh ở trạng thái <strong>Chưa chấm</strong> để nhấn <strong>Thử lại</strong> sau.</li>
                </ol>
                <div class="pt-2 border-top">
                    <div class="fw-semibold text-body mb-2">6 lớp khuyết tật NEU-DET:</div>
                    <div class="d-flex flex-wrap gap-1 font-mono">
                        <span class="status-pill status-neutral">crazing (Vết rạn)</span>
                        <span class="status-pill status-neutral">inclusion (Tạp chất)</span>
                        <span class="status-pill status-neutral">patches (Mảng bám)</span>
                        <span class="status-pill status-neutral">pitted_surface (Rỗ)</span>
                        <span class="status-pill status-neutral">rolled-in_scale (Vảy cán)</span>
                        <span class="status-pill status-neutral">scratches (Vết xước)</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
