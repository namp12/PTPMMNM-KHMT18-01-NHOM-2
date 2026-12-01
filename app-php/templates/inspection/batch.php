<?php
$pageTitle = "Kiểm định hàng loạt nhiều ảnh";
ob_start();
$activeBatches = $activeBatches ?? [];
$batchResults = $batchResults ?? [];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-images text-primary me-2"></i>Kiểm định hàng loạt (Batch Upload)</h4>
        <p class="text-muted small mb-0">Tải lên tối đa 10 ảnh bề mặt trong một lượt để AI quét tuần tự và tổng hợp kết quả</p>
    </div>
    <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Danh sách kiểm định
    </a>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (!empty($batchResults)): ?>
    <div class="card shadow-sm border-0 mb-4 border-top border-success border-4">
        <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center">
            <span><i class="bi bi-check2-all text-success me-1"></i> Kết quả xử lý lô ảnh (<?= count($batchResults) ?> tệp)</span>
            <a href="index.php?page=inspection" class="btn btn-sm btn-outline-primary">Xem toàn bộ danh sách</a>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Tên tệp gốc</th>
                        <th>Mã sản phẩm</th>
                        <th>Kết luận</th>
                        <th>Ghi chú</th>
                        <th class="text-end">Chi tiết</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($batchResults as $r): ?>
                        <tr>
                            <td class="small"><?= htmlspecialchars($r['filename']) ?></td>
                            <td class="fw-bold"><?= htmlspecialchars($r['product_code']) ?></td>
                            <td>
                                <?php if ($r['status'] === 'OK'): ?>
                                    <span class="badge bg-success-subtle text-success">ĐẠT (OK)</span>
                                <?php elseif ($r['status'] === 'DEFECT'): ?>
                                    <span class="badge bg-danger-subtle text-danger">LỖI (DEFECT)</span>
                                <?php elseif ($r['status'] === 'PENDING'): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis">Chưa chấm</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($r['status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= htmlspecialchars($r['note'] ?? '') ?></td>
                            <td class="text-end">
                                <?php if (!empty($r['id'])): ?>
                                    <a href="index.php?page=inspection_detail&id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary">Mở</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="card shadow-sm border-0"
     x-data="{
        files: [],
        submitting: false,
        onPick(e) {
            this.files = Array.from(e.target.files).map(f => ({
                name: f.name,
                kb: Math.round(f.size / 1024)
            }));
        }
     }">
    <div class="card-body p-4">
        <form method="POST" action="index.php?page=inspection_batch" enctype="multipart/form-data" @submit="submitting = true">
            <?= \App\Services\SecurityHelper::csrfField() ?>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Tiền tố mã sản phẩm <span class="text-danger">*</span></label>
                    <input type="text" name="code_prefix" class="form-control" value="STEEL-LOT" required>
                    <div class="form-text small">Hệ thống tự đánh số <code>TIỀN_TỐ-HHMMSS-01..10</code>.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Lô sản xuất</label>
                    <input type="text" name="batch_no" class="form-control" list="batchSuggestions" placeholder="VD: BATCH-2026-A1">
                    <datalist id="batchSuggestions">
                        <?php foreach ($activeBatches as $ab): ?>
                            <option value="<?= htmlspecialchars($ab['batch_no']) ?>"><?= htmlspecialchars($ab['material_type']) ?></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Ngưỡng tin cậy AI</label>
                    <input type="number" step="0.05" min="0.05" max="0.99" name="confidence_threshold" class="form-control" value="<?= htmlspecialchars((string)($defaultThreshold ?? '0.45')) ?>">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Chọn nhiều ảnh bề mặt (tối đa 10 ảnh/lần) <span class="text-danger">*</span></label>
                <input type="file"
                       name="surface_images[]"
                       class="form-control"
                       accept=".jpg,.jpeg,.png,.bmp"
                       multiple
                       required
                       @change="onPick($event)">
            </div>

            <div class="mb-3" x-show="files.length > 0" x-cloak>
                <div class="small fw-semibold mb-1">
                    Đã chọn <span class="badge bg-primary" x-text="files.length"></span> tệp:
                    <span class="text-danger ms-2" x-show="files.length > 10">Vượt quá 10 ảnh cho phép!</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <template x-for="f in files" :key="f.name">
                        <span class="badge bg-light text-dark border">
                            <span x-text="f.name"></span> (<span x-text="f.kb"></span> KB)
                        </span>
                    </template>
                </div>
            </div>

            <div class="form-check form-switch mb-4">
                <input class="form-check-input" type="checkbox" id="batch_clahe" name="enhance_contrast" value="1">
                <label class="form-check-label fw-semibold" for="batch_clahe">Bật tăng cường tương phản (CLAHE) cho toàn bộ ảnh</label>
            </div>

            <button type="submit" class="btn btn-primary px-4 fw-semibold" :disabled="submitting || files.length === 0 || files.length > 10">
                <span x-show="!submitting"><i class="bi bi-play-fill me-1"></i> Bắt đầu kiểm định hàng loạt</span>
                <span x-show="submitting" x-cloak>
                    <span class="spinner-border spinner-border-sm me-1"></span> Đang gửi lần lượt sang Python AI...
                </span>
            </button>
        </form>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
