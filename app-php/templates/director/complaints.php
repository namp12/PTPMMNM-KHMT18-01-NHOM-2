<?php
$pageTitle = 'Sổ Khiếu Nại Khách Hàng (RMA)';
ob_start();
$complaints = $complaints ?? [];
$batches = $batches ?? [];
$evidence = $evidence ?? null;
$lookupBatch = $lookupBatch ?? '';
$lookupProduct = $lookupProduct ?? '';
$fmtVnd = static fn($v) => \App\Services\CompanySettingsService::formatVnd((float)$v);
$attrLabels = [
    'UNDER_INVESTIGATION' => 'Đang đối chất',
    'FACTORY_FAULT'       => 'Lỗi tại xưởng sản xuất',
    'SHIPPING_FAULT'      => 'Lỗi do đơn vị vận chuyển',
    'CUSTOMER_MISUSE'     => 'Khách bảo quản/dùng sai',
    'REJECTED'            => 'Từ chối đền bù (Có ảnh sạch)',
];
?>

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-shield-exclamation"></i>
            <span>Hậu kiểm &amp; Đối chất khách hàng (RMA)</span>
        </div>
        <h1 class="page-title">Sổ Khiếu Nại Khách Hàng &amp; Đối Chất Ảnh Gốc</h1>
        <p class="page-subtitle">Gõ Mã Lô để lôi ra ngay <strong>ảnh chụp gốc lúc xuất xưởng, người kiểm tra, ca sản xuất và nhà cung cấp phôi</strong></p>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-success alert-dismissible fade show py-2 small"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show py-2 small"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<!-- KHỐI 1: TRA CỨU ĐỐI CHẤT TỨC THÌ BẰNG ẢNH GỐC XUẤT XƯỞNG -->
<div class="qc-card mb-4" style="border-left: 4px solid var(--qc-primary);">
    <div class="qc-card-header">
        <h2 class="qc-card-title">
            <i class="bi bi-search text-primary"></i>
            <span>Đối Chất Nhanh Bằng Ảnh Gốc Lúc Xuất Xưởng</span>
        </h2>
    </div>
    <div class="qc-card-body">
        <form method="GET" action="index.php" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="page" value="complaints">
            <div class="col-md-4">
                <label class="form-label small mb-1">Nhập Mã Lô khách khiếu nại</label>
                <input type="text" name="lookup_batch" list="rmaBatches" class="form-control form-control-sm font-mono" value="<?= htmlspecialchars($lookupBatch, ENT_QUOTES, 'UTF-8') ?>" placeholder="VD: BATCH-2026-A1" required>
                <datalist id="rmaBatches">
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= htmlspecialchars((string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Mã sản phẩm cụ thể (tuỳ chọn)</label>
                <input type="text" name="lookup_product" class="form-control form-control-sm font-mono" value="<?= htmlspecialchars($lookupProduct, ENT_QUOTES, 'UTF-8') ?>" placeholder="VD: STEEL-001">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">
                    <i class="bi bi-camera-fill me-1"></i>Lôi Bằng Chứng Xuất Xưởng
                </button>
            </div>
        </form>

        <?php if ($evidence !== null): ?>
            <?php $evBatch = $evidence['batch'] ?? null; $evSamples = $evidence['samples'] ?? []; ?>
            <div class="p-3 rounded-3 border" style="background: var(--qc-surface-subtle);">
                <?php if ($evBatch): ?>
                    <div class="row g-2 small mb-3">
                        <div class="col-md-3"><span class="text-muted">Mã Lô:</span> <strong class="font-mono"><?= htmlspecialchars($evBatch['batch_no'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="col-md-3"><span class="text-muted">Chuyền / Ca:</span> <strong><?= htmlspecialchars(($evBatch['production_line'] ?? 'N/A') . ' · ' . ($evBatch['shift_code'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="col-md-3"><span class="text-muted">Nhà cung cấp phôi:</span> <strong><?= htmlspecialchars((string)($evBatch['supplier_name'] ?: 'Chưa gắn NCC'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="col-md-3"><span class="text-muted">Trạng thái Lô:</span> <span class="badge bg-primary"><?= htmlspecialchars((string)$evBatch['status'], ENT_QUOTES, 'UTF-8') ?></span></div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning py-2 small mb-2">Không tìm thấy thông tin lô <strong><?= htmlspecialchars($lookupBatch, ENT_QUOTES, 'UTF-8') ?></strong> trong bảng quản lý lô.</div>
                <?php endif; ?>

                <?php if (empty($evSamples)): ?>
                    <div class="small text-muted">Không có ảnh kiểm định lưu trữ nào khớp với mã này.</div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($evSamples as $s): ?>
                            <div class="col-6 col-md-4 col-lg-3">
                                <div class="border rounded-3 p-2 bg-white h-100">
                                    <a href="index.php?page=inspection_detail&id=<?= (int)$s['id'] ?>" target="_blank">
                                        <img src="<?= htmlspecialchars((string)($s['result_image'] ?: $s['original_image']), ENT_QUOTES, 'UTF-8') ?>" alt="Bằng chứng" class="w-100 rounded mb-2" style="height:120px; object-fit:cover;">
                                    </a>
                                    <div class="font-mono fw-bold" style="font-size:0.78rem;"><?= htmlspecialchars((string)$s['product_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <div class="d-flex justify-content-between align-items-center mt-1">
                                        <span class="status-pill <?= $s['final_status'] === 'OK' ? 'status-ok' : 'status-defect' ?>" style="font-size:0.7rem;"><?= htmlspecialchars((string)$s['final_status'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="text-muted" style="font-size:0.7rem;"><?= htmlspecialchars((string)($s['operator_name'] ?? 'QC'), ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <div class="text-muted font-mono mt-1" style="font-size:0.68rem;">SHA: <?= htmlspecialchars(substr((string)($s['raw_image_sha256'] ?? 'N/A'), 0, 12), ENT_QUOTES, 'UTF-8') ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- KHỐI 2: TẠO & THEO DÕI HỒ SƠ KHIẾU NẠI -->
<div class="row g-4">
    <div class="col-lg-4">
        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-plus-circle-fill text-danger"></i><span>Ghi Nhận Khiếu Nại Mới</span></h2>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=complaints" class="d-grid gap-2">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_complaint" value="1">
                    <div>
                        <label class="form-label small mb-1">Khách hàng *</label>
                        <input type="text" name="customer_name" class="form-control form-control-sm" placeholder="VD: Toyota Motor Vietnam" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1">Mã Lô *</label>
                            <input type="text" name="batch_no" list="rmaBatches" class="form-control form-control-sm font-mono" value="<?= htmlspecialchars($lookupBatch, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Số PO</label>
                            <input type="text" name="po_number" class="form-control form-control-sm font-mono" placeholder="PO-...">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1">Số lượng trả về</label>
                            <input type="number" name="claimed_qty" class="form-control form-control-sm" value="10" min="1">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Yêu cầu đền (VNĐ)</label>
                            <input type="number" name="claim_amount_vnd" class="form-control form-control-sm" value="3500000" min="0">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small mb-1">Nội dung khách phản ánh *</label>
                        <textarea name="complaint_desc" class="form-control form-control-sm" rows="3" placeholder="VD: Khách báo lô giao tuần trước bị xước 10 tấm ở góc mép..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger btn-sm fw-semibold mt-1">Mở Hồ Sơ Khiếu Nại</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-journal-text text-primary"></i><span>Danh Sách Hồ Sơ Khiếu Nại Khách Hàng</span></h2>
            </div>
            <div class="table-responsive">
                <table class="table table-modern mb-0">
                    <thead>
                        <tr>
                            <th>Mã &amp; Khách hàng</th>
                            <th>Lô / Yêu cầu đền</th>
                            <th>Kết luận đối chất</th>
                            <th>Cập nhật</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($complaints)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">Chưa có hồ sơ khiếu nại nào.</td></tr>
                        <?php else: ?>
                            <?php foreach ($complaints as $c): ?>
                                <tr>
                                    <td class="small">
                                        <div class="fw-bold font-mono"><?= htmlspecialchars($c['complaint_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="fw-semibold"><?= htmlspecialchars($c['customer_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-muted"><?= htmlspecialchars($c['complaint_desc'], ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="small font-mono">
                                        <a href="index.php?page=complaints&lookup_batch=<?= urlencode((string)$c['batch_no']) ?>" class="fw-bold"><?= htmlspecialchars($c['batch_no'], ENT_QUOTES, 'UTF-8') ?></a>
                                        <div><?= (int)$c['claimed_qty'] ?> tấm · <span class="text-danger"><?= $fmtVnd($c['claim_amount_vnd']) ?></span></div>
                                    </td>
                                    <td class="small">
                                        <span class="status-pill <?= $c['fault_attribution'] === 'FACTORY_FAULT' ? 'status-defect' : ($c['fault_attribution'] === 'REJECTED' || $c['fault_attribution'] === 'SHIPPING_FAULT' ? 'status-ok' : 'status-pending') ?>">
                                            <?= htmlspecialchars($attrLabels[$c['fault_attribution']] ?? $c['fault_attribution'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                        <div class="text-muted mt-1" style="font-size:0.74rem;"><?= htmlspecialchars((string)($c['resolution_note'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td>
                                        <form method="POST" action="index.php?page=complaints" class="d-grid gap-1">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="resolve_complaint" value="1">
                                            <input type="hidden" name="complaint_id" value="<?= (int)$c['id'] ?>">
                                            <select name="fault_attribution" class="form-select form-select-sm" style="font-size:0.75rem;">
                                                <?php foreach ($attrLabels as $k => $lbl): ?>
                                                    <option value="<?= $k ?>" <?= $c['fault_attribution'] === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <select name="status" class="form-select form-select-sm" style="font-size:0.75rem;">
                                                <option value="INVESTIGATING" <?= $c['status'] === 'INVESTIGATING' ? 'selected' : '' ?>>Đang xử lý</option>
                                                <option value="RESOLVED" <?= $c['status'] === 'RESOLVED' ? 'selected' : '' ?>>Đã chốt phương án</option>
                                                <option value="CLOSED" <?= $c['status'] === 'CLOSED' ? 'selected' : '' ?>>Đóng hồ sơ</option>
                                            </select>
                                            <input type="text" name="resolution_note" class="form-control form-control-sm" style="font-size:0.75rem;" value="<?= htmlspecialchars((string)($c['resolution_note'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Ghi chú đối chất...">
                                            <button type="submit" class="btn btn-outline-primary btn-sm py-0">Lưu</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
