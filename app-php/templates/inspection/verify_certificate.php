<?php
$pageTitle = 'Xác Thực Chữ Ký Phiếu Kiểm Định QC';
ob_start();
$id = (int)($id ?? 0);
$sig = (string)($sig ?? '');
?>

<div class="mx-auto" style="max-width: 760px;">
    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-shield-lock-fill"></i>
                <span>Cryptographic Document Integrity</span>
            </div>
            <h1 class="page-title">Xác Thực Phiếu Kiểm Định QC (HMAC-SHA256)</h1>
            <p class="page-subtitle">Đối chiếu chữ ký số in trên biên bản giấy với dữ liệu gốc trong cơ sở dữ liệu MySQL</p>
        </div>
    </div>

    <div class="qc-card mb-4">
        <div class="qc-card-body">
            <form method="GET" action="index.php" class="row g-3 align-items-end">
                <input type="hidden" name="page" value="verify_certificate">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold" for="verify_id">Mã số Hồ sơ (ID)</label>
                    <input type="number" min="1" id="verify_id" name="id" class="form-control form-control-sm font-mono" value="<?= $id > 0 ? $id : '' ?>" placeholder="Ví dụ: 12" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold" for="verify_sig">Chữ ký HMAC (24 ký tự hex)</label>
                    <input type="text" id="verify_sig" name="sig" maxlength="64" class="form-control form-control-sm font-mono" value="<?= htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') ?>" placeholder="a1b2c3d4e5f6..." required>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                        <i class="bi bi-patch-check me-1"></i>Kiểm tra chữ ký
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($id > 0 && $sig !== ''): ?>
        <?php if ($isValid === true && !empty($inspection)): ?>
            <div class="qc-card p-4" style="border-left: 5px solid var(--qc-ok);">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-patch-check-fill fs-3 text-success"></i>
                    <div>
                        <h2 class="h5 fw-bold mb-0 text-success">CHỮ KÝ HỢP LỆ — BIÊN BẢN NGUYÊN VẸN</h2>
                        <div class="small text-muted font-mono">Phiếu #QC-<?= str_pad((string)$inspection['id'], 5, '0', STR_PAD_LEFT) ?> khớp 100% với bản ghi gốc.</div>
                    </div>
                </div>
                <div class="row g-3 small font-mono border-top pt-3">
                    <div class="col-6 col-md-3"><span class="text-muted d-block">Mã sản phẩm</span><strong><?= htmlspecialchars((string)$inspection['product_code'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <div class="col-6 col-md-3"><span class="text-muted d-block">Lô sản xuất</span><strong><?= htmlspecialchars((string)($inspection['batch_no'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <div class="col-6 col-md-3"><span class="text-muted d-block">Kết luận QC</span><strong><?= htmlspecialchars((string)$inspection['final_status'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <div class="col-6 col-md-3"><span class="text-muted d-block">Số lỗi ghi nhận</span><strong><?= (int)$inspection['defect_count'] ?></strong></div>
                </div>
                <div class="mt-3 pt-2">
                    <a href="index.php?page=inspection_detail&id=<?= (int)$inspection['id'] ?>" class="btn btn-outline-primary btn-sm">Mở hồ sơ gốc trong Optical Studio &rarr;</a>
                </div>
            </div>
        <?php else: ?>
            <div class="qc-card p-4" style="border-left: 5px solid var(--qc-defect);">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-shield-x fs-3 text-danger"></i>
                    <div>
                        <h2 class="h5 fw-bold mb-1 text-danger">XÁC THỰC THẤT BẠI — CHỮ KÝ KHÔNG KHỚP HOẶC HỒ SƠ KHÔNG TỒN TẠI</h2>
                        <div class="small text-muted">Nội dung trên biên bản có thể đã bị sửa đổi trái phép hoặc mã chữ ký nhập sai. Sự kiện đã được ghi vào Nhật ký Bảo mật.</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
