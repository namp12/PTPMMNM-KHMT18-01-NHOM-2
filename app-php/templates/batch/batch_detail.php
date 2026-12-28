<?php
$pageTitle = 'QMS Lô sản xuất: ' . (string)$batch['batch_no'];
ob_start();
$analytics = $analytics ?? [];
$pareto = $analytics['pareto'] ?? ['labels' => [], 'counts' => [], 'cumulative_pct' => []];
$spc = $analytics['spc_run'] ?? ['seq_labels' => [], 'defect_counts' => [], 'confidences' => []];
$breakdown = $analytics['verdict_breakdown'] ?? [];
$areaHist = $analytics['area_histogram'] ?? [];
$lineages = $analytics['lineages'] ?? [];
$feed = $analytics['activity_feed'] ?? [];
$approvals = $approvals ?? [];
$userRole = (string)($_SESSION['user']['role'] ?? 'qc_operator');
$canManage = in_array($userRole, ['qc_lead', 'qa_manager', 'admin'], true);
$batchNoLocked = ((int)($batch['inspected_count'] ?? 0) > 0) || !empty($batch['coa_issued_at']);
$curStatus = (string)$batch['status'];
?>
<div x-data="{ showEdit: false, showSplit: false }">
    <div class="page-header">
        <div>
            <div class="page-eyebrow"><i class="bi bi-boxes"></i><span>QMS Lot Lifecycle, Lineage &amp; SPC Analytics</span></div>
            <h1 class="page-title d-flex align-items-center flex-wrap gap-2">
                <span class="font-mono"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="status-pill <?= in_array($curStatus, ['RELEASED','COMPLETED','CLOSED'], true) ? 'status-ok' : ($curStatus === 'HOLD' ? 'status-defect' : 'status-accent') ?> font-mono">
                    <?= htmlspecialchars($curStatus, ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php if ($batchNoLocked): ?>
                    <span class="badge bg-secondary-subtle text-body border font-mono" title="Mã lô đã khóa vì đã phát sinh hồ sơ kiểm định">
                        <i class="bi bi-lock-fill"></i> Mã lô đã khóa
                    </span>
                <?php endif; ?>
            </h1>
            <p class="page-subtitle">
                <?= htmlspecialchars((string)($batch['batch_name'] ?: $batch['material_type']), ENT_QUOTES, 'UTF-8') ?>
                · PO: <code class="font-mono"><?= htmlspecialchars((string)($batch['po_number'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></code>
                · Phôi/Material Lot: <code class="font-mono"><?= htmlspecialchars((string)($batch['material_lot'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></code>
                · Dây chuyền: <code><?= htmlspecialchars((string)$batch['production_line'], ENT_QUOTES, 'UTF-8') ?></code> (<?= htmlspecialchars((string)$batch['shift_code'], ENT_QUOTES, 'UTF-8') ?>)
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-outline-primary btn-sm" @click="showEdit = !showEdit"><i class="bi bi-pencil-square"></i> Sửa có kiểm soát</button>
                <button type="button" class="btn btn-outline-warning btn-sm" @click="showSplit = !showSplit"><i class="bi bi-diagram-2"></i> Tách / Gộp Lô</button>
            <?php endif; ?>
            <?php if (!empty($coaEligibility['eligible'])): ?>
                <a href="index.php?page=batch_print&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="btn btn-success btn-sm fw-semibold"><i class="bi bi-patch-check-fill"></i> Phát hành CoA / CoC</a>
            <?php else: ?>
                <a href="index.php?page=batch_print&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="btn btn-outline-danger btn-sm" title="<?= htmlspecialchars(implode(' ', $coaEligibility['reasons'] ?? []), ENT_QUOTES, 'UTF-8') ?>">
                    <i class="bi bi-lock-fill"></i> CoA Đang Khóa (<?= (int)($coaEligibility['open_ncr_count'] ?? 0) ?> NCR mở)
                </a>
            <?php endif; ?>
            <a href="index.php?page=batch_qr_label&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" target="_blank" class="btn btn-outline-dark btn-sm"><i class="bi bi-qr-code"></i> In Tem QR Dán Kiện</a>
            <a href="index.php?page=public_lot_qr&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" target="_blank" class="btn btn-outline-info btn-sm"><i class="bi bi-phone"></i> Trang QR Khách</a>
            <a href="index.php?page=complaints&lookup_batch=<?= urlencode((string)$batch['batch_no']) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-shield-exclamation"></i> Đối chất RMA</a>
            <a href="index.php?page=batches" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Danh sách Lô</a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <!-- KPI & Cost of Quality (COQ) -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Tiến độ &amp; Tỷ lệ Đạt</div>
                <div class="h4 fw-bold font-mono mb-1"><?= (int)$batch['inspected_count'] ?> / <?= (int)$batch['target_quantity'] ?></div>
                <div class="small font-mono text-success"><?= (int)$batch['ok_count'] ?> OK (<?= htmlspecialchars((string)($batch['pass_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%)</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Tỷ lệ Lỗi &amp; Lỗi chính</div>
                <div class="h4 fw-bold font-mono text-danger mb-1"><?= (int)$batch['defect_count'] ?> Lỗi (<?= htmlspecialchars((string)($batch['defect_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%)</div>
                <div class="small text-muted"><?= htmlspecialchars((string)($batch['top_defect_name'] ?? 'Chưa có lỗi'), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Giá trị tạm giữ (HOLD Value)</div>
                <div class="h5 fw-bold font-mono text-warning mb-1"><?= number_format((float)($batch['hold_value_vnd'] ?? 0), 0, ',', '.') ?> đ</div>
                <div class="small text-muted font-mono">Đơn giá: <?= number_format((float)($batch['unit_cost_vnd'] ?? 150000), 0, ',', '.') ?> đ/SP</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Ước tính Chi phí Rework / Scrap</div>
                <div class="small font-mono mt-1">Rework: <strong><?= number_format((float)($batch['rework_cost_vnd'] ?? 0), 0, ',', '.') ?> đ</strong></div>
                <div class="small font-mono text-danger">Scrap: <strong><?= number_format((float)($batch['scrap_cost_vnd'] ?? 0), 0, ',', '.') ?> đ</strong></div>
            </div>
        </div>
    </div>

    <!-- Controlled Metadata Edit Form -->
    <?php if ($canManage): ?>
        <div class="qc-card mb-4" x-show="showEdit" x-cloak style="border-top: 3px solid var(--qc-accent);">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-pencil-square text-primary"></i><span>Chỉnh sửa thông tin Lô có kiểm soát (Ghi nhận JSON Cũ/Mới vào Audit Log)</span></h2>
                <button type="button" class="btn-close" @click="showEdit = false"></button>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="row g-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="edit_batch_metadata" value="1">
                    <div class="col-md-3">
                        <label class="form-label">Mã lô (Locked)</label>
                        <input class="form-control font-mono" value="<?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?>" disabled>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Tên hiển thị Lô</label>
                        <input class="form-control" name="batch_name" value="<?= htmlspecialchars((string)($batch['batch_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="VD: Lô thép cán nguội xuất Nhật">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Loại vật liệu *</label>
                        <input class="form-control" name="material_type" value="<?= htmlspecialchars((string)$batch['material_type'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Số PO</label>
                        <input class="form-control font-mono" name="po_number" value="<?= htmlspecialchars((string)($batch['po_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Mã phôi (Material Lot)</label>
                        <input class="form-control font-mono" name="material_lot" value="<?= htmlspecialchars((string)($batch['material_lot'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Nhà cung cấp phôi (AVL)</label>
                        <input class="form-control" name="supplier_name" list="detailSuppliersList" value="<?= htmlspecialchars((string)($batch['supplier_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <datalist id="detailSuppliersList">
                            <?php foreach (($suppliersList ?? []) as $sup): ?>
                                <option value="<?= htmlspecialchars((string)$sup['supplier_name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$sup['supplier_code'] . ' · ' . $sup['manual_status'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Dây chuyền</label>
                        <input class="form-control font-mono" name="production_line" value="<?= htmlspecialchars((string)$batch['production_line'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Ca</label>
                        <select class="form-select" name="shift_code">
                            <?php foreach (['CA-SANG', 'CA-CHIEU', 'CA-DEM'] as $sc): ?>
                                <option value="<?= $sc ?>" <?= $sc === $batch['shift_code'] ? 'selected' : '' ?>><?= $sc ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Sản lượng mục tiêu</label>
                        <input type="number" class="form-control font-mono" name="target_quantity" value="<?= (int)$batch['target_quantity'] ?>" min="1">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tiêu chuẩn áp dụng riêng cho Lô</label>
                        <select class="form-select" name="standard_id">
                            <option value="">-- Tự động theo mã sản phẩm --</option>
                            <?php foreach (($standards ?? []) as $s): ?>
                                <option value="<?= (int)$s['id'] ?>" <?= (int)($batch['standard_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$s['standard_code'] . ' (' . $s['status'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Đơn giá SP (VNĐ)</label>
                        <input type="number" class="form-control font-mono" name="unit_cost_vnd" value="<?= (float)($batch['unit_cost_vnd'] ?? 150000) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Đơn giá Rework</label>
                        <input type="number" class="form-control font-mono" name="rework_unit_cost_vnd" value="<?= (float)($batch['rework_unit_cost_vnd'] ?? 35000) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Ghi chú Lô</label>
                        <input class="form-control" name="notes" value="<?= htmlspecialchars((string)($batch['notes'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-9">
                        <input class="form-control" name="edit_reason" placeholder="Lý do chỉnh sửa thông tin lô (bắt buộc để ghi Audit Log)..." required>
                    </div>
                    <div class="col-md-3 text-end">
                        <button class="btn btn-primary w-100 fw-semibold">Lưu thay đổi có kiểm soát</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Split & Merge Panel -->
        <div class="qc-card mb-4" x-show="showSplit" x-cloak style="border-top: 3px solid var(--qc-pending);">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-diagram-2 text-warning"></i><span>Tách Lô lỗi (Split Rework) &amp; Gộp Lô con (Merge Lot)</span></h2>
                <button type="button" class="btn-close" @click="showSplit = false"></button>
            </div>
            <div class="qc-card-body">
                <div class="row g-4">
                    <div class="col-md-6 border-end">
                        <h3 class="h6 fw-bold">1. Tách các mẫu DEFECT ra lô con riêng</h3>
                        <p class="small text-muted">Tách toàn bộ sản phẩm lỗi sang lô con (VD: <code><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?>-RW</code>) để giải phóng phần đạt chuẩn (<code>PARTIAL_RELEASE</code>).</p>
                        <form method="POST" action="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>">
                            <?= \App\Services\SecurityHelper::csrfField() ?>
                            <input type="hidden" name="split_batch" value="1">
                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text font-mono"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?>-</span>
                                <input class="form-control font-mono" name="child_suffix" value="RW" required>
                            </div>
                            <input class="form-control form-control-sm mb-2" name="split_reason" placeholder="Lý do tách lô (VD: Đưa đi đánh bóng Rework ca chiều)..." required>
                            <button class="btn btn-warning btn-sm fw-semibold">Tách lô lỗi &amp; Partial Release</button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <h3 class="h6 fw-bold">2. Gộp lô con đã Rework đạt chuẩn vào lô này</h3>
                        <p class="small text-muted">Chỉ cho phép gộp khi lô con không còn sản phẩm <code>DEFECT</code> hoặc <code>PENDING</code>.</p>
                        <form method="POST" action="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>">
                            <?= \App\Services\SecurityHelper::csrfField() ?>
                            <input type="hidden" name="merge_batch" value="1">
                            <select class="form-select form-select-sm mb-2 font-mono" name="source_child_batch" required>
                                <option value="">-- Chọn lô nguồn cần gộp --</option>
                                <?php foreach (($allBatches ?? []) as $ab): ?>
                                    <?php if ((string)$ab['batch_no'] !== (string)$batch['batch_no']): ?>
                                        <option value="<?= htmlspecialchars((string)$ab['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars((string)$ab['batch_no'] . " ({$ab['ok_count']} OK / {$ab['defect_count']} Lỗi)", ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            <input class="form-control form-control-sm mb-2" name="merge_reason" placeholder="Lý do gộp lô sau Rework..." required>
                            <button class="btn btn-outline-success btn-sm fw-semibold">Gộp vào lô hiện tại</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Lifecycle Transition & E-Signature Release Bar -->
    <?php if ($canManage): ?>
        <div class="qc-card mb-4 p-3">
            <form method="POST" action="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="row g-2 align-items-center">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="lifecycle_transition" value="1">
                <div class="col-md-3">
                    <label class="small fw-semibold text-muted d-block">Chuyển vòng đời Lô QMS</label>
                    <select class="form-select form-select-sm font-mono" name="target_status">
                        <?php foreach (\App\Models\BatchModel::VALID_STATUSES as $stOpt): ?>
                            <option value="<?= $stOpt ?>" <?= $stOpt === $curStatus ? 'selected' : '' ?>><?= $stOpt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="small fw-semibold text-muted d-block">Lý do / Nhận xét phê duyệt *</label>
                    <input class="form-control form-control-sm" name="transition_reason" placeholder="Nhập lý do chuyển trạng thái / mở lại lô..." required>
                </div>
                <?php if ($curStatus === 'HOLD'): ?>
                    <div class="col-md-3">
                        <label class="small fw-semibold text-danger d-block"><i class="bi bi-pen"></i> Mật khẩu E-Signature (khi Release HOLD)</label>
                        <input type="password" class="form-control form-control-sm" name="esign_password" placeholder="Nhập mật khẩu xác nhận...">
                        <input type="hidden" name="meaning_of_signature" value="Tôi xác nhận đã kiểm tra hồ sơ chất lượng và phê duyệt giải phóng lô khỏi HOLD.">
                    </div>
                    <div class="col-md-2 pt-3">
                        <button class="btn btn-success btn-sm w-100 fw-semibold">Ký &amp; Chuyển</button>
                    </div>
                <?php else: ?>
                    <div class="col-md-2 pt-3">
                        <button class="btn btn-primary btn-sm w-100 fw-semibold">Cập nhật vòng đời</button>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    <?php endif; ?>

    <!-- Batch Comparison (So sánh 2 lô) -->
    <div class="qc-card mb-4">
        <div class="qc-card-header flex-wrap gap-2">
            <h2 class="qc-card-title"><i class="bi bi-arrow-left-right text-primary"></i><span>Đối chiếu / So sánh 2 Lô sản xuất (Batch Comparison)</span></h2>
            <form method="GET" action="index.php" class="d-flex gap-2 align-items-center m-0">
                <input type="hidden" name="page" value="batch_detail">
                <input type="hidden" name="batch_no" value="<?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                <select class="form-select form-select-sm font-mono" name="compare_with" onchange="this.form.submit()">
                    <option value="">-- Chọn lô thứ 2 để đối chiếu --</option>
                    <?php foreach (($allBatches ?? []) as $cb): ?>
                        <?php if ((string)$cb['batch_no'] !== (string)$batch['batch_no']): ?>
                            <option value="<?= htmlspecialchars((string)$cb['batch_no'], ENT_QUOTES, 'UTF-8') ?>" <?= $compareNo === (string)$cb['batch_no'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string)$cb['batch_no'] . ' (' . $cb['production_line'] . ' · ' . $cb['shift_code'] . ')', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <?php if (!empty($compareBatch)): ?>
            <div class="qc-card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-modern mb-0">
                        <thead>
                            <tr>
                                <th>Chỉ tiêu đối chiếu</th>
                                <th class="font-mono"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?> (Hiện tại)</th>
                                <th class="font-mono"><?= htmlspecialchars((string)$compareBatch['batch_no'], ENT_QUOTES, 'UTF-8') ?> (Đối chiếu)</th>
                            </tr>
                        </thead>
                        <tbody class="small font-mono">
                            <tr><td>Dây chuyền / Ca</td><td><?= htmlspecialchars((string)$batch['production_line'] . ' / ' . $batch['shift_code'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)$compareBatch['production_line'] . ' / ' . $compareBatch['shift_code'], ENT_QUOTES, 'UTF-8') ?></td></tr>
                            <tr><td>Phiên bản Model AI chính</td><td><?= htmlspecialchars((string)($batch['dominant_model_version'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)($compareBatch['dominant_model_version'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td></tr>
                            <tr><td>Tỷ lệ lỗi (%)</td><td class="text-danger fw-bold"><?= htmlspecialchars((string)($batch['defect_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td><td class="text-danger fw-bold"><?= htmlspecialchars((string)($compareBatch['defect_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td></tr>
                            <tr><td>Tỷ lệ đạt (%)</td><td class="text-success fw-bold"><?= htmlspecialchars((string)($batch['pass_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td><td class="text-success fw-bold"><?= htmlspecialchars((string)($compareBatch['pass_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td></tr>
                            <tr><td>Lỗi phổ biến nhất</td><td><?= htmlspecialchars((string)($batch['top_defect_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)($compareBatch['top_defect_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td></tr>
                            <tr><td>Chi phí Scrap ước tính</td><td><?= number_format((float)($batch['scrap_cost_vnd'] ?? 0), 0, ',', '.') ?> đ</td><td><?= number_format((float)($compareBatch['scrap_cost_vnd'] ?? 0), 0, ',', '.') ?> đ</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- 5 In-Batch Analytics Charts -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-bar-chart-line text-danger"></i><span>1. Biểu đồ Pareto Lỗi trong Lô (80/20)</span></h2></div>
                <div class="qc-card-body"><canvas id="batchParetoChart" height="210"></canvas></div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-activity text-primary"></i><span>2. Run Chart / SPC theo thứ tự kiểm tra</span></h2></div>
                <div class="qc-card-body"><canvas id="batchSpcChart" height="210"></canvas></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-pie-chart text-success"></i><span>3. Breakdown Phán quyết QMS</span></h2></div>
                <div class="qc-card-body"><canvas id="batchBreakdownChart" height="220"></canvas></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-distribute-vertical text-warning"></i><span>4. Histogram Diện tích lỗi (% bề mặt)</span></h2></div>
                <div class="qc-card-body"><canvas id="batchAreaHistChart" height="220"></canvas></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-grid-3x3-gap text-danger"></i><span>5. Heatmap Lô vs Toàn nhà máy</span></h2></div>
                <div class="qc-card-body small">
                    <div class="mb-2 font-mono">Điểm nóng Lô: <strong class="text-danger"><?= htmlspecialchars((string)($batchHeatmap['hotspot_label'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <div class="mb-3 font-mono text-muted">Điểm nóng TB toàn hệ thống: <strong><?= htmlspecialchars((string)($globalHeatmap['hotspot_label'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <?php foreach (($batchHeatmap['grid'] ?? []) as $rCells): ?>
                        <div class="d-flex gap-1 mb-1">
                            <?php foreach ($rCells as $cnt): ?>
                                <?php $maxC = max(1, (int)($batchHeatmap['max_cell'] ?? 1)); $alpha = $cnt > 0 ? round(0.2 + 0.75 * ($cnt / $maxC), 2) : 0.08; ?>
                                <div class="flex-fill text-center rounded-1 py-1 font-mono" style="font-size:0.72rem; background: <?= $cnt > 0 ? "rgba(220,38,38,{$alpha})" : 'rgba(148,163,184,0.1)' ?>; color: <?= ($cnt / $maxC) >= 0.5 && $cnt > 0 ? '#fff' : 'inherit' ?>;"><?= (int)$cnt ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Lineage & Unified Activity Feed -->
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-diagram-3 text-primary"></i><span>Phả hệ Lô (Split / Merge Lineage) &amp; E-Signature</span></h2></div>
                <div class="qc-card-body small">
                    <?php if (empty($lineages)): ?>
                        <p class="text-muted">Chưa có giao dịch tách hoặc gộp lô.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush mb-3">
                            <?php foreach ($lineages as $ln): ?>
                                <li class="list-group-item px-0">
                                    <span class="badge bg-warning-subtle text-warning-emphasis border font-mono"><?= htmlspecialchars((string)$ln['relation_type'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$ln['parent_batch_no']) ?>" class="font-mono"><?= htmlspecialchars((string)$ln['parent_batch_no'], ENT_QUOTES, 'UTF-8') ?></a>
                                    &rarr;
                                    <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$ln['child_batch_no']) ?>" class="font-mono"><?= htmlspecialchars((string)$ln['child_batch_no'], ENT_QUOTES, 'UTF-8') ?></a>
                                    (<?= (int)$ln['moved_quantity'] ?> mẫu)
                                    <div class="text-muted mt-1"><?= htmlspecialchars((string)$ln['reason'], ENT_QUOTES, 'UTF-8') ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if (!empty($approvals)): ?>
                        <div class="fw-semibold mb-2"><i class="bi bi-pen-fill text-success me-1"></i>Chữ ký điện tử (E-Signatures):</div>
                        <?php foreach ($approvals as $ap): ?>
                            <div class="p-2 border rounded-2 mb-2">
                                <div class="font-mono fw-semibold"><?= htmlspecialchars((string)$ap['approval_type'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string)($ap['approver_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-muted"><?= htmlspecialchars((string)$ap['meaning_of_signature'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="font-mono text-muted" style="font-size:0.7rem;">Chain Hash: <?= htmlspecialchars(substr((string)$ap['signature_hash'], 0, 24), ENT_QUOTES, 'UTF-8') ?>...</div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-clock-history text-secondary"></i><span>Activity Feed Hợp Nhất (Immutable Hash-Chained Audit)</span></h2></div>
                <div class="qc-card-body small" style="max-height: 360px; overflow-y: auto;">
                    <?php if (empty($feed)): ?>
                        <p class="text-muted mb-0">Chưa có sự kiện nào trong nhật ký lô.</p>
                    <?php else: ?>
                        <?php foreach ($feed as $ev): ?>
                            <div class="d-flex justify-content-between border-bottom py-2 gap-2">
                                <div>
                                    <span class="badge bg-secondary-subtle text-body border font-mono"><?= htmlspecialchars((string)$ev['type'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <strong class="font-mono ms-1"><?= htmlspecialchars((string)$ev['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span class="text-muted">bởi <?= htmlspecialchars((string)$ev['actor'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <div class="text-muted mt-1"><?= htmlspecialchars((string)$ev['note'], ENT_QUOTES, 'UTF-8') ?></div>
                                </div>
                                <div class="text-end font-mono text-muted" style="min-width: 125px; font-size: 0.72rem;">
                                    <div><?= htmlspecialchars((string)$ev['time'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php if (!empty($ev['hash'])): ?><div>#<?= htmlspecialchars((string)$ev['hash'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Chart === 'undefined') return;

    new Chart(document.getElementById('batchParetoChart'), {
        data: {
            labels: <?= json_encode($pareto['labels'], JSON_UNESCAPED_UNICODE) ?>,
            datasets: [
                { type: 'bar', label: 'Số lượng lỗi', data: <?= json_encode($pareto['counts']) ?>, backgroundColor: '#ef4444', yAxisID: 'y' },
                { type: 'line', label: 'Tích lũy (%)', data: <?= json_encode($pareto['cumulative_pct']) ?>, borderColor: '#2563eb', tension: 0.25, yAxisID: 'y1' }
            ]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true }, y1: { position: 'right', min: 0, max: 100 } } }
    });

    new Chart(document.getElementById('batchSpcChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode($spc['seq_labels'], JSON_UNESCAPED_UNICODE) ?>,
            datasets: [
                { label: 'Số vùng lỗi / SP', data: <?= json_encode($spc['defect_counts']) ?>, borderColor: '#dc2626', backgroundColor: 'rgba(220,38,38,0.1)', fill: true, tension: 0.2 }
            ]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });

    new Chart(document.getElementById('batchBreakdownChart'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_keys($breakdown)) ?>,
            datasets: [{ data: <?= json_encode(array_values($breakdown)) ?>, backgroundColor: ['#16a34a', '#f59e0b', '#2563eb', '#9333ea', '#dc2626', '#0d9488'] }]
        },
        options: { responsive: true }
    });

    new Chart(document.getElementById('batchAreaHistChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_keys($areaHist), JSON_UNESCAPED_UNICODE) ?>,
            datasets: [{ label: 'Số sản phẩm', data: <?= json_encode(array_values($areaHist)) ?>, backgroundColor: '#f59e0b' }]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });
});
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
