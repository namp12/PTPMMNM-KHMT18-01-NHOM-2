<?php
$pageTitle = 'Kiểm định hàng loạt';
ob_start();
$activeBatches = $activeBatches ?? [];
$batchResults = $batchResults ?? [];
?>

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-images"></i>
            <span>Xử lý đa ảnh</span>
        </div>
        <h1 class="page-title">Kiểm Định Hàng Loạt (Batch Upload)</h1>
        <p class="page-subtitle">Tải lên tối đa 10 ảnh bề mặt trong một lượt để AI quét tuần tự và tổng hợp kết quả</p>
    </div>
    <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
        <i class="bi bi-arrow-left"></i>
        <span>Danh sách kiểm định</span>
    </a>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if (!empty($batchResults)): ?>
    <div class="qc-card mb-4 overflow-hidden" style="border-top: 3px solid var(--qc-ok);">
        <div class="qc-card-header">
            <h2 class="qc-card-title">
                <i class="bi bi-check2-all text-success"></i>
                <span>Kết quả xử lý lô ảnh (<?= count($batchResults) ?> tệp)</span>
            </h2>
            <a href="index.php?page=inspection" class="btn btn-sm btn-outline-primary">Xem toàn bộ danh sách</a>
        </div>
        <div class="table-responsive">
            <table class="table table-modern mb-0">
                <thead>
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
                            <td class="small font-mono"><?= htmlspecialchars((string)($r['filename'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="fw-semibold font-mono"><?= htmlspecialchars((string)($r['product_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <?php if (($r['status'] ?? '') === 'OK'): ?>
                                    <span class="status-pill status-ok">Đạt (OK)</span>
                                <?php elseif (($r['status'] ?? '') === 'DEFECT'): ?>
                                    <span class="status-pill status-defect">Lỗi (DEFECT)</span>
                                <?php elseif (($r['status'] ?? '') === 'PENDING'): ?>
                                    <span class="status-pill status-pending">Chưa chấm</span>
                                <?php else: ?>
                                    <span class="status-pill status-neutral"><?= htmlspecialchars((string)($r['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if (!empty($r['defect_names_vi']) && is_array($r['defect_names_vi'])): ?>
                                    <div class="d-flex flex-wrap gap-1 mb-1">
                                        <?php foreach ($r['defect_names_vi'] as $vName): ?>
                                            <span class="status-pill status-defect" style="font-size: 0.74rem;"><?= htmlspecialchars((string)$vName, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <span class="text-muted"><?= htmlspecialchars((string)($r['note'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td class="text-end">
                                <?php if (!empty($r['id'])): ?>
                                    <div class="d-inline-flex gap-1">
                                        <form method="POST" action="index.php?page=inspection_retry" class="m-0">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-info" title="Chạy test lại mẫu này">
                                                <i class="bi bi-arrow-repeat"></i> Test lại
                                            </button>
                                        </form>
                                        <a href="index.php?page=inspection_detail&id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary">Mở</a>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="qc-card"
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
    <div class="qc-card-header">
        <h2 class="qc-card-title">
            <i class="bi bi-upload text-primary"></i>
            <span>Cấu hình lô ảnh tải lên</span>
        </h2>
    </div>
    <div class="qc-card-body">
        <form method="POST" action="index.php?page=inspection_batch" enctype="multipart/form-data" @submit="submitting = true">
            <?= \App\Services\SecurityHelper::csrfField() ?>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label" for="code_prefix">Tiền tố mã sản phẩm <span class="text-danger">*</span></label>
                    <input type="text" id="code_prefix" name="code_prefix" class="form-control font-mono" value="STEEL-LOT" required>
                    <div class="form-text small">Tự đánh số <code class="small">TIỀN_TỐ-HHMMSS-01..10</code></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="batch_no_input">Lô sản xuất</label>
                    <input type="text" id="batch_no_input" name="batch_no" class="form-control font-mono" list="batchSuggestions" placeholder="VD: BATCH-2026-A1">
                    <datalist id="batchSuggestions">
                        <?php foreach ($activeBatches as $ab): ?>
                            <option value="<?= htmlspecialchars((string)$ab['batch_no'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)($ab['material_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="batch_threshold">Ngưỡng tin cậy AI</label>
                    <input type="number" id="batch_threshold" step="0.05" min="0.05" max="0.99" name="confidence_threshold" class="form-control font-mono" value="<?= htmlspecialchars((string)($defaultThreshold ?? '0.45'), ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="surface_images">Chọn nhiều ảnh bề mặt (tối đa 10 ảnh/lần) <span class="text-danger">*</span></label>
                <input type="file"
                       id="surface_images"
                       name="surface_images[]"
                       class="form-control"
                       accept=".jpg,.jpeg,.png,.bmp"
                       multiple
                       required
                       @change="onPick($event)">
            </div>

            <div class="mb-3 p-3 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);" x-show="files.length > 0" x-cloak>
                <div class="small fw-semibold mb-2 d-flex align-items-center gap-2">
                    <span>Đã chọn</span>
                    <span class="status-pill status-accent font-mono" x-text="files.length + ' tệp'"></span>
                    <span class="text-danger" x-show="files.length > 10">Vượt quá giới hạn 10 ảnh!</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <template x-for="f in files" :key="f.name">
                        <span class="status-pill status-neutral font-mono">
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
