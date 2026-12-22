<?php
$pageTitle = 'Truy xuất Nhà cung cấp & IQC Supplier Scorecard';
ob_start();
$scorecards = $scorecards ?? [];
$userRole = (string)($_SESSION['user']['role'] ?? 'qc_operator');
$canEdit = in_array($userRole, ['qc_lead', 'qa_manager', 'admin'], true);
$canQa = in_array($userRole, ['qa_manager', 'admin'], true);
?>
<div x-data="{ showAdd: false }">
    <div class="page-header">
        <div>
            <div class="page-eyebrow"><i class="bi bi-truck"></i><span>Incoming Quality Control (IQC) &amp; Supplier Traceability</span></div>
            <h1 class="page-title">Đánh Giá Nhà Cung Cấp Phôi (Supplier Scorecard)</h1>
            <p class="page-subtitle">Truy xuất ngược tỷ lệ lỗi thành phẩm, số lô bị <code>HOLD</code> và số vụ trả hàng <code>RTV</code> về từng Nhà cung cấp nguyên liệu</p>
        </div>
        <?php if ($canEdit): ?>
            <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" @click="showAdd = !showAdd"><i class="bi bi-plus-circle me-1"></i>Thêm Nhà cung cấp</button>
        <?php endif; ?>
    </div>

    <?php if (!empty($message)): ?><div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

    <?php if ($canEdit): ?>
        <div class="qc-card mb-4" x-show="showAdd" x-cloak style="border-top: 3px solid var(--qc-accent);">
            <div class="qc-card-header"><h2 class="qc-card-title">Đăng ký Nhà cung cấp nguyên liệu đầu vào (AVL)</h2><button type="button" class="btn-close" @click="showAdd = false"></button></div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=suppliers" class="row g-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_supplier" value="1">
                    <div class="col-md-3"><label class="form-label">Mã NCC *</label><input name="supplier_code" class="form-control font-mono" placeholder="SUP-POSCO" required></div>
                    <div class="col-md-4"><label class="form-label">Tên Nhà cung cấp *</label><input name="supplier_name" class="form-control" placeholder="POSCO Vietnam Steel" required></div>
                    <div class="col-md-3"><label class="form-label">Nhóm vật tư</label><input name="material_category" class="form-control" value="Thép cuộn cán nguội"></div>
                    <div class="col-md-2"><label class="form-label">Lead time (ngày)</label><input type="number" name="lead_time_days" class="form-control font-mono" value="7"></div>
                    <div class="col-md-4"><label class="form-label">Email IQC Claim</label><input type="email" name="contact_email" class="form-control" placeholder="qa@supplier.com"></div>
                    <div class="col-md-5"><label class="form-label">Ghi chú</label><input name="notes" class="form-control"></div>
                    <div class="col-md-3 pt-4"><button class="btn btn-primary w-100 fw-semibold">Lưu Nhà cung cấp</button></div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="qc-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-modern align-middle mb-0">
                <thead>
                    <tr>
                        <th>Nhà cung cấp &amp; Vật tư</th>
                        <th>Số Lô / Sản lượng quét</th>
                        <th>Tỷ lệ lỗi phôi</th>
                        <th>Lô HOLD / Vụ RTV</th>
                        <th>Điểm IQC &amp; Hạng tự động</th>
                        <th>Trạng thái Mua hàng</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($scorecards as $sc): ?>
                        <?php $gr = (string)$sc['auto_grade']; ?>
                        <tr>
                            <td>
                                <div class="fw-bold"><?= htmlspecialchars((string)$sc['supplier_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="small font-mono text-muted"><?= htmlspecialchars((string)$sc['supplier_code'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)$sc['material_category'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td class="small font-mono">
                                <strong><?= (int)$sc['total_batches'] ?></strong> lô · <strong><?= (int)$sc['total_inspected'] ?></strong> mẫu
                            </td>
                            <td class="small font-mono">
                                <span class="<?= (float)$sc['defect_rate_pct'] > 15 ? 'text-danger fw-bold' : 'text-body' ?>"><?= number_format((float)$sc['defect_rate_pct'], 2) ?>%</span>
                                (<?= (int)$sc['defect_items'] ?> lỗi)
                            </td>
                            <td class="small font-mono">
                                HOLD: <strong class="text-warning"><?= (int)$sc['hold_batches'] ?></strong> · RTV: <strong class="text-danger"><?= (int)$sc['rtv_ncr_count'] ?></strong>
                            </td>
                            <td>
                                <span class="font-mono fw-bold me-1"><?= number_format((float)$sc['quality_score'], 1) ?>/100</span>
                                <span class="status-pill font-mono <?= $gr === 'A' ? 'status-ok' : ($gr === 'BLACKLIST' ? 'status-defect' : 'status-pending') ?>">Grade <?= htmlspecialchars($gr, ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td>
                                <?php if ($canQa): ?>
                                    <form method="POST" action="index.php?page=suppliers" class="d-inline-flex gap-1">
                                        <?= \App\Services\SecurityHelper::csrfField() ?>
                                        <input type="hidden" name="update_supplier_status" value="1">
                                        <input type="hidden" name="supplier_id" value="<?= (int)$sc['id'] ?>">
                                        <select name="manual_status" class="form-select form-select-sm font-mono">
                                            <?php foreach (['APPROVED', 'PROBATION', 'BLACKLIST'] as $ms): ?>
                                                <option value="<?= $ms ?>" <?= $ms === $sc['manual_status'] ? 'selected' : '' ?>><?= $ms ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="btn btn-outline-primary btn-sm">Lưu</button>
                                    </form>
                                <?php else: ?>
                                    <span class="font-mono small"><?= htmlspecialchars((string)$sc['manual_status'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
