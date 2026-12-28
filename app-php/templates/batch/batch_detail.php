<?php
$pageTitle = 'Chi tiết Lô sản xuất: ' . (string)$batch['batch_no'];
ob_start();
$analytics = $analytics ?? [];
$pareto = $analytics['pareto'] ?? ['labels' => [], 'counts' => [], 'cumulative_pct' => []];
$paretoLabelsVi = array_map(static fn($lbl) => \App\Services\DefectTranslator::toVietnamese((string)$lbl), $pareto['labels'] ?? []);
$spc = $analytics['spc_run'] ?? ['seq_labels' => [], 'defect_counts' => [], 'confidences' => []];
$breakdown = $analytics['verdict_breakdown'] ?? [];
$breakdownMap = [
    'AUTO_PASS'      => 'Tự động đạt',
    'UNCERTAIN'      => 'Cần QC xem lại',
    'QC_OVERRIDE'    => 'QC ghi đè',
    'FALSE_POSITIVE' => 'Báo giả AI',
    'OK'             => 'Đạt chuẩn',
    'DEFECT'         => 'Có lỗi',
    'PENDING'        => 'Chờ kiểm',
    'PASS_RULE'      => 'Đạt tiêu chuẩn',
    'FAIL_RULE'      => 'Vi phạm tiêu chuẩn',
];
$breakdownLabelsVi = array_map(static fn($k) => $breakdownMap[$k] ?? \App\Services\DefectTranslator::statusVi((string)$k), array_keys($breakdown));
$areaHist = $analytics['area_histogram'] ?? [];
$lineages = $analytics['lineages'] ?? [];
$feed = $analytics['activity_feed'] ?? [];
$approvals = $approvals ?? [];
$userRole = (string)($_SESSION['user']['role'] ?? 'qc_operator');
$canManage = in_array($userRole, ['qc_lead', 'qa_manager', 'admin'], true);
$batchNoLocked = ((int)($batch['inspected_count'] ?? 0) > 0) || !empty($batch['coa_issued_at']);
$curStatus = (string)$batch['status'];
$inspectedCnt = (int)($batch['inspected_count'] ?? 0);
$targetQty = max(1, (int)($batch['target_quantity'] ?? 1));
$progressPct = min(100, round(($inspectedCnt / $targetQty) * 100));
?>
<div x-data="{ showEdit: false, showSplit: false }">
    <!-- HEADER GỌN GÀNG, THOÁNG MẮT -->
    <div class="page-header">
        <div>
            <div class="page-eyebrow"><i class="bi bi-boxes"></i><span>Hồ sơ Quản lý Chất lượng Lô sản xuất</span></div>
            <h1 class="page-title d-flex align-items-center flex-wrap gap-2 mt-1">
                <span class="font-mono"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="status-pill <?= in_array($curStatus, ['RELEASED','COMPLETED','CLOSED'], true) ? 'status-ok' : ($curStatus === 'HOLD' ? 'status-defect' : 'status-accent') ?>">
                    <?= htmlspecialchars(\App\Services\DefectTranslator::statusVi($curStatus), ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php if ($batchNoLocked): ?>
                    <span class="badge bg-secondary-subtle text-body border" title="Mã lô đã khóa vì đã phát sinh hồ sơ kiểm định">
                        <i class="bi bi-lock-fill me-1"></i>Mã lô đã khóa
                    </span>
                <?php endif; ?>
            </h1>
            <p class="page-subtitle mb-0">
                <strong><?= htmlspecialchars((string)($batch['batch_name'] ?: $batch['material_type']), ENT_QUOTES, 'UTF-8') ?></strong>
                · Đơn hàng: <code class="font-mono"><?= htmlspecialchars((string)($batch['po_number'] ?: 'Chưa gắn'), ENT_QUOTES, 'UTF-8') ?></code>
                · Cuộn phôi: <code class="font-mono"><?= htmlspecialchars((string)($batch['material_lot'] ?: 'Chưa gắn'), ENT_QUOTES, 'UTF-8') ?></code>
                · Chuyền: <code><?= htmlspecialchars((string)$batch['production_line'], ENT_QUOTES, 'UTF-8') ?></code> (<?= htmlspecialchars((string)$batch['shift_code'], ENT_QUOTES, 'UTF-8') ?>)
            </p>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if (!empty($coaEligibility['eligible'])): ?>
                <a href="index.php?page=batch_print&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="btn btn-success btn-sm fw-semibold px-3">
                    <i class="bi bi-patch-check-fill me-1"></i>Phát hành CoA / CoC
                </a>
            <?php else: ?>
                <a href="index.php?page=batch_print&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="btn btn-outline-danger btn-sm px-3" title="<?= htmlspecialchars(implode(' ', $coaEligibility['reasons'] ?? []), ENT_QUOTES, 'UTF-8') ?>">
                    <i class="bi bi-lock-fill me-1"></i>Khóa CoA (<?= (int)($coaEligibility['open_ncr_count'] ?? 0) ?> NCR mở)
                </a>
            <?php endif; ?>

            <a href="index.php?page=batch_qr_label&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" target="_blank" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-qr-code me-1"></i>In Tem QR
            </a>

            <div class="dropdown">
                <button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-sliders me-1"></i>Thao tác Lô
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                    <?php if ($canManage): ?>
                        <li>
                            <button type="button" class="dropdown-item py-2" @click="showEdit = !showEdit; showSplit = false">
                                <i class="bi bi-pencil-square me-2 text-primary"></i>Sửa thông tin lô có kiểm soát
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item py-2" @click="showSplit = !showSplit; showEdit = false">
                                <i class="bi bi-diagram-2 me-2 text-warning"></i>Tách lô lỗi / Gộp lô con
                            </button>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                    <?php endif; ?>
                    <li>
                        <a class="dropdown-item py-2" href="index.php?page=inspection_batch&batch_no=<?= urlencode((string)$batch['batch_no']) ?>">
                            <i class="bi bi-images me-2 text-success"></i>Quét thêm ảnh vào lô này
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item py-2" href="index.php?page=public_lot_qr&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" target="_blank">
                            <i class="bi bi-phone me-2 text-info"></i>Mở trang QR công khai cho khách
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item py-2" href="index.php?page=complaints&lookup_batch=<?= urlencode((string)$batch['batch_no']) ?>">
                            <i class="bi bi-shield-exclamation me-2 text-danger"></i>Đối chất khiếu nại khách (RMA)
                        </a>
                    </li>
                </ul>
            </div>

            <a href="index.php?page=batches" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Danh sách Lô
            </a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show py-2 small"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show py-2 small"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <!-- 4 THẺ CHỈ SỐ TỔNG QUAN LÔ -->
    <div class="row g-4 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card h-100" style="border-top: 3px solid var(--qc-accent);">
                <div class="kpi-label">Tiến độ kiểm định</div>
                <div class="kpi-value font-mono"><?= $inspectedCnt ?> <span class="fs-6 text-muted fw-normal">/ <?= $targetQty ?></span></div>
                <div class="progress my-2" style="height: 6px;">
                    <div class="progress-bar bg-primary" style="width: <?= $progressPct ?>%;"></div>
                </div>
                <div class="small text-success fw-semibold"><?= (int)$batch['ok_count'] ?> Đạt chuẩn (<?= htmlspecialchars((string)($batch['pass_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%)</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card h-100" style="border-top: 3px solid var(--qc-defect);">
                <div class="kpi-label">Số lỗi &amp; Lỗi phổ biến nhất</div>
                <div class="kpi-value text-danger font-mono"><?= (int)$batch['defect_count'] ?> <span class="fs-6 fw-normal">(<?= htmlspecialchars((string)($batch['defect_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%)</span></div>
                <div class="kpi-meta mt-2">
                    <span class="text-muted">Lỗi chính:</span>
                    <strong class="text-body"><?= htmlspecialchars(\App\Services\DefectTranslator::toVietnamese((string)($batch['top_defect_name'] ?? 'Chưa có lỗi')), ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card h-100" style="border-top: 3px solid var(--qc-pending);">
                <div class="kpi-label">Giá trị hàng đang tạm giữ</div>
                <div class="kpi-value text-warning font-mono" style="font-size: 1.45rem;"><?= number_format((float)($batch['hold_value_vnd'] ?? 0), 0, ',', '.') ?> đ</div>
                <div class="kpi-meta mt-2">Đơn giá: <span class="font-mono"><?= number_format((float)($batch['unit_cost_vnd'] ?? 150000), 0, ',', '.') ?> đ/SP</span></div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card h-100" style="border-top: 3px solid #7c3aed;">
                <div class="kpi-label">Chi phí Sửa lại / Hủy bỏ</div>
                <div class="small mt-2 d-flex justify-content-between">
                    <span class="text-muted">Chi phí sửa lại:</span>
                    <strong class="font-mono"><?= number_format((float)($batch['rework_cost_vnd'] ?? 0), 0, ',', '.') ?> đ</strong>
                </div>
                <div class="small mt-1 d-flex justify-content-between">
                    <span class="text-muted">Thiệt hại hủy bỏ:</span>
                    <strong class="font-mono text-danger"><?= number_format((float)($batch['scrap_cost_vnd'] ?? 0), 0, ',', '.') ?> đ</strong>
                </div>
            </div>
        </div>
    </div>

    <?php if ($canManage): ?>
        <!-- BẢNG SỬA THÔNG TIN LÔ CÓ KIỂM SOÁT -->
        <div class="qc-card mb-4" x-show="showEdit" x-cloak style="border-top: 3px solid var(--qc-accent);">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-pencil-square text-primary"></i><span>Chỉnh sửa thông tin Lô có kiểm soát (Ghi nhật ký kiểm toán)</span></h2>
                <button type="button" class="btn-close" @click="showEdit = false"></button>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="row g-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="edit_batch_metadata" value="1">
                    <div class="col-md-3">
                        <label class="form-label">Mã lô (Đã khóa)</label>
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
                        <label class="form-label">Số Đơn hàng (PO)</label>
                        <input class="form-control font-mono" name="po_number" value="<?= htmlspecialchars((string)($batch['po_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Mã cuộn phôi</label>
                        <input class="form-control font-mono" name="material_lot" value="<?= htmlspecialchars((string)($batch['material_lot'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Nhà cung cấp phôi</label>
                        <input class="form-control" name="supplier_name" list="detailSuppliersList" value="<?= htmlspecialchars((string)($batch['supplier_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <datalist id="detailSuppliersList">
                            <?php foreach (($suppliersList ?? []) as $sup): ?>
                                <option value="<?= htmlspecialchars((string)$sup['supplier_name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$sup['supplier_code'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Dây chuyền</label>
                        <input class="form-control font-mono" name="production_line" value="<?= htmlspecialchars((string)$batch['production_line'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Ca sản xuất</label>
                        <select class="form-select" name="shift_code">
                            <?php foreach (['CA-SANG' => 'Ca sáng', 'CA-CHIEU' => 'Ca chiều', 'CA-DEM' => 'Ca đêm'] as $sc => $slbl): ?>
                                <option value="<?= $sc ?>" <?= $sc === $batch['shift_code'] ? 'selected' : '' ?>><?= $slbl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Sản lượng mục tiêu</label>
                        <input type="number" class="form-control font-mono" name="target_quantity" value="<?= (int)$batch['target_quantity'] ?>" min="1">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tiêu chuẩn áp dụng riêng</label>
                        <select class="form-select" name="standard_id">
                            <option value="">-- Tự động theo mã sản phẩm --</option>
                            <?php foreach (($standards ?? []) as $s): ?>
                                <option value="<?= (int)$s['id'] ?>" <?= (int)($batch['standard_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$s['standard_code'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Đơn giá SP (VNĐ)</label>
                        <input type="number" class="form-control font-mono" name="unit_cost_vnd" value="<?= (float)($batch['unit_cost_vnd'] ?? 150000) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Chi phí sửa lại (VNĐ)</label>
                        <input type="number" class="form-control font-mono" name="rework_unit_cost_vnd" value="<?= (float)($batch['rework_unit_cost_vnd'] ?? 35000) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Ghi chú Lô</label>
                        <input class="form-control" name="notes" value="<?= htmlspecialchars((string)($batch['notes'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-9">
                        <input class="form-control" name="edit_reason" placeholder="Lý do chỉnh sửa thông tin lô (bắt buộc để lưu lịch sử)..." required>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-primary w-100 fw-semibold">Lưu thay đổi</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- TÁCH / GỘP LÔ -->
        <div class="qc-card mb-4" x-show="showSplit" x-cloak style="border-top: 3px solid var(--qc-pending);">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-diagram-2 text-warning"></i><span>Tách Lô hàng lỗi &amp; Gộp Lô con sau sửa</span></h2>
                <button type="button" class="btn-close" @click="showSplit = false"></button>
            </div>
            <div class="qc-card-body">
                <div class="row g-4">
                    <div class="col-md-6 border-end">
                        <h3 class="h6 fw-bold">1. Tách các mẫu lỗi ra lô con riêng</h3>
                        <p class="small text-muted">Tách toàn bộ sản phẩm lỗi sang lô con (VD: <code><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?>-RW</code>) để giải phóng xuất phần đạt chuẩn.</p>
                        <form method="POST" action="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>">
                            <?= \App\Services\SecurityHelper::csrfField() ?>
                            <input type="hidden" name="split_batch" value="1">
                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text font-mono"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?>-</span>
                                <input class="form-control font-mono" name="child_suffix" value="RW" required>
                            </div>
                            <input class="form-control form-control-sm mb-2" name="split_reason" placeholder="Lý do tách lô (VD: Đưa đi đánh bóng sửa lại ca chiều)..." required>
                            <button class="btn btn-warning btn-sm fw-semibold">Tách lô lỗi &amp; Xuất một phần</button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <h3 class="h6 fw-bold">2. Gộp lô con đã sửa đạt chuẩn vào lô này</h3>
                        <p class="small text-muted">Chỉ cho phép gộp khi lô con không còn sản phẩm lỗi hoặc chờ kiểm.</p>
                        <form method="POST" action="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>">
                            <?= \App\Services\SecurityHelper::csrfField() ?>
                            <input type="hidden" name="merge_batch" value="1">
                            <select class="form-select form-select-sm mb-2" name="source_child_batch" required>
                                <option value="">-- Chọn lô nguồn cần gộp --</option>
                                <?php foreach (($allBatches ?? []) as $ab): ?>
                                    <?php if ((string)$ab['batch_no'] !== (string)$batch['batch_no']): ?>
                                        <option value="<?= htmlspecialchars((string)$ab['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars((string)$ab['batch_no'] . " ({$ab['ok_count']} Đạt / {$ab['defect_count']} Lỗi)", ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            <input class="form-control form-control-sm mb-2" name="merge_reason" placeholder="Lý do gộp lô sau khi sửa xong..." required>
                            <button class="btn btn-outline-success btn-sm fw-semibold">Gộp vào lô hiện tại</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- THANH CHUYỂN TRẠNG THÁI VÒNG ĐỜI LÔ -->
        <div class="qc-card mb-4">
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="row g-3 align-items-end">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="lifecycle_transition" value="1">
                    <div class="col-md-3">
                        <label class="form-label mb-1">Chuyển trạng thái Lô</label>
                        <select class="form-select form-select-sm" name="target_status">
                            <?php foreach (\App\Models\BatchModel::VALID_STATUSES as $stOpt): ?>
                                <option value="<?= $stOpt ?>" <?= $stOpt === $curStatus ? 'selected' : '' ?>>
                                    <?= htmlspecialchars(\App\Services\DefectTranslator::statusVi($stOpt), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Lý do / Nhận xét phê duyệt *</label>
                        <input class="form-control form-control-sm" name="transition_reason" placeholder="Nhập lý do chuyển trạng thái lô..." required>
                    </div>
                    <?php if ($curStatus === 'HOLD'): ?>
                        <div class="col-md-3">
                            <label class="form-label text-danger mb-1"><i class="bi bi-pen me-1"></i>Mật khẩu ký số (Gỡ Tạm giữ)</label>
                            <input type="password" class="form-control form-control-sm" name="esign_password" placeholder="Nhập mật khẩu xác nhận...">
                            <input type="hidden" name="meaning_of_signature" value="Tôi xác nhận đã kiểm tra hồ sơ chất lượng và phê duyệt giải phóng lô khỏi trạng thái Tạm giữ.">
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-success btn-sm w-100 fw-semibold">Ký &amp; Chuyển</button>
                        </div>
                    <?php else: ?>
                        <div class="col-md-2">
                            <button class="btn btn-primary btn-sm w-100 fw-semibold">Cập nhật trạng thái</button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- SO SÁNH 2 LÔ SẢN XUẤT -->
    <div class="qc-card mb-4">
        <div class="qc-card-header flex-wrap gap-2">
            <h2 class="qc-card-title"><i class="bi bi-arrow-left-right text-primary"></i><span>So sánh 2 Lô sản xuất</span></h2>
            <form method="GET" action="index.php" class="d-flex gap-2 align-items-center m-0">
                <input type="hidden" name="page" value="batch_detail">
                <input type="hidden" name="batch_no" value="<?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                <select class="form-select form-select-sm" style="min-width: 260px;" name="compare_with" onchange="this.form.submit()">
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
            <div class="table-responsive">
                <table class="table table-modern mb-0">
                    <thead>
                        <tr>
                            <th>Chỉ tiêu đối chiếu</th>
                            <th class="font-mono"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?> (Hiện tại)</th>
                            <th class="font-mono"><?= htmlspecialchars((string)$compareBatch['batch_no'], ENT_QUOTES, 'UTF-8') ?> (Đối chiếu)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>Dây chuyền / Ca</td><td class="font-mono"><?= htmlspecialchars((string)$batch['production_line'] . ' / ' . $batch['shift_code'], ENT_QUOTES, 'UTF-8') ?></td><td class="font-mono"><?= htmlspecialchars((string)$compareBatch['production_line'] . ' / ' . $compareBatch['shift_code'], ENT_QUOTES, 'UTF-8') ?></td></tr>
                        <tr><td>Phiên bản Mô hình AI</td><td class="font-mono"><?= htmlspecialchars((string)($batch['dominant_model_version'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td><td class="font-mono"><?= htmlspecialchars((string)($compareBatch['dominant_model_version'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td></tr>
                        <tr><td>Tỷ lệ lỗi (%)</td><td class="text-danger fw-bold font-mono"><?= htmlspecialchars((string)($batch['defect_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td><td class="text-danger fw-bold font-mono"><?= htmlspecialchars((string)($compareBatch['defect_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td></tr>
                        <tr><td>Tỷ lệ đạt (%)</td><td class="text-success fw-bold font-mono"><?= htmlspecialchars((string)($batch['pass_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td><td class="text-success fw-bold font-mono"><?= htmlspecialchars((string)($compareBatch['pass_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</td></tr>
                        <tr><td>Lỗi phổ biến nhất</td><td><?= htmlspecialchars(\App\Services\DefectTranslator::toVietnamese((string)($batch['top_defect_name'] ?? 'Chưa có lỗi')), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars(\App\Services\DefectTranslator::toVietnamese((string)($compareBatch['top_defect_name'] ?? 'Chưa có lỗi')), ENT_QUOTES, 'UTF-8') ?></td></tr>
                        <tr><td>Thiệt hại hủy bỏ ước tính</td><td class="font-mono"><?= number_format((float)($batch['scrap_cost_vnd'] ?? 0), 0, ',', '.') ?> đ</td><td class="font-mono"><?= number_format((float)($compareBatch['scrap_cost_vnd'] ?? 0), 0, ',', '.') ?> đ</td></tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- 5 BIỂU ĐỒ PHÂN TÍCH TRONG LÔ (CÂN ĐỐI, CỐ ĐỊNH CHIỀU CAO SẮC NÉT) -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-bar-chart-line text-danger"></i><span>1. Biểu đồ Pareto Lỗi trong Lô (80/20)</span></h2></div>
                <div class="qc-card-body"><div style="position: relative; height: 250px;"><canvas id="batchParetoChart"></canvas></div></div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-activity text-primary"></i><span>2. Diễn biến Lỗi theo Thứ tự Kiểm tra (SPC)</span></h2></div>
                <div class="qc-card-body"><div style="position: relative; height: 250px;"><canvas id="batchSpcChart"></canvas></div></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-pie-chart text-success"></i><span>3. Cơ cấu Kết quả Phán quyết</span></h2></div>
                <div class="qc-card-body"><div style="position: relative; height: 240px;"><canvas id="batchBreakdownChart"></canvas></div></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-distribute-vertical text-warning"></i><span>4. Phân bổ Diện tích Vết lỗi (%)</span></h2></div>
                <div class="qc-card-body"><div style="position: relative; height: 240px;"><canvas id="batchAreaHistChart"></canvas></div></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-grid-3x3-gap text-danger"></i><span>5. Bản đồ Nhiệt Vị trí Lỗi</span></h2></div>
                <div class="qc-card-body small">
                    <div class="mb-1">Điểm nóng Lô: <strong class="text-danger"><?= htmlspecialchars((string)($batchHeatmap['hotspot_label'] ?? 'Chưa có'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <div class="mb-3 text-muted">Điểm nóng TB nhà máy: <strong><?= htmlspecialchars((string)($globalHeatmap['hotspot_label'] ?? 'Chưa có'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <?php foreach (($batchHeatmap['grid'] ?? []) as $rCells): ?>
                        <div class="d-flex gap-1 mb-1">
                            <?php foreach ($rCells as $cnt): ?>
                                <?php $maxC = max(1, (int)($batchHeatmap['max_cell'] ?? 1)); $alpha = $cnt > 0 ? round(0.2 + 0.75 * ($cnt / $maxC), 2) : 0.08; ?>
                                <div class="flex-fill text-center rounded-2 py-1 font-mono" style="font-size:0.74rem; background: <?= $cnt > 0 ? "rgba(220,38,38,{$alpha})" : 'rgba(148,163,184,0.12)' ?>; color: <?= ($cnt / $maxC) >= 0.5 && $cnt > 0 ? '#fff' : 'inherit' ?>;"><?= (int)$cnt ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- PHẢ HỆ LÔ & NHẬT KÝ HOẠT ĐỘNG -->
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-diagram-3 text-primary"></i><span>Phả hệ Tách / Gộp Lô &amp; Chữ ký Điện tử</span></h2></div>
                <div class="qc-card-body small">
                    <?php if (empty($lineages)): ?>
                        <p class="text-muted mb-3">Chưa có giao dịch tách hoặc gộp lô.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush mb-3">
                            <?php foreach ($lineages as $ln): ?>
                                <li class="list-group-item px-0 py-2">
                                    <span class="badge bg-warning-subtle text-warning-emphasis border"><?= htmlspecialchars((string)$ln['relation_type'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$ln['parent_batch_no']) ?>" class="font-mono fw-semibold"><?= htmlspecialchars((string)$ln['parent_batch_no'], ENT_QUOTES, 'UTF-8') ?></a>
                                    &rarr;
                                    <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$ln['child_batch_no']) ?>" class="font-mono fw-semibold"><?= htmlspecialchars((string)$ln['child_batch_no'], ENT_QUOTES, 'UTF-8') ?></a>
                                    (<?= (int)$ln['moved_quantity'] ?> mẫu)
                                    <div class="text-muted mt-1"><?= htmlspecialchars((string)$ln['reason'], ENT_QUOTES, 'UTF-8') ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if (!empty($approvals)): ?>
                        <div class="fw-semibold mb-2"><i class="bi bi-pen-fill text-success me-1"></i>Chữ ký điện tử đã phê duyệt:</div>
                        <?php foreach ($approvals as $ap): ?>
                            <div class="p-2 px-3 border rounded-3 mb-2" style="background: var(--qc-surface-subtle);">
                                <div class="fw-semibold"><?= htmlspecialchars((string)$ap['approval_type'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string)($ap['approver_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-muted"><?= htmlspecialchars((string)$ap['meaning_of_signature'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="font-mono text-muted mt-1" style="font-size:0.72rem;">Mã băm: <?= htmlspecialchars(substr((string)$ap['signature_hash'], 0, 24), ENT_QUOTES, 'UTF-8') ?>...</div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="qc-card h-100">
                <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-clock-history text-secondary"></i><span>Nhật ký Hoạt động Lô (Chuỗi băm Bất biến)</span></h2></div>
                <div class="qc-card-body small" style="max-height: 380px; overflow-y: auto;">
                    <?php if (empty($feed)): ?>
                        <p class="text-muted mb-0">Chưa có sự kiện nào trong nhật ký lô.</p>
                    <?php else: ?>
                        <?php foreach ($feed as $ev): ?>
                            <div class="d-flex justify-content-between border-bottom py-2 gap-3">
                                <div>
                                    <span class="badge bg-secondary-subtle text-body border"><?= htmlspecialchars((string)$ev['type'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <strong class="ms-1"><?= htmlspecialchars((string)$ev['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span class="text-muted">bởi <?= htmlspecialchars((string)$ev['actor'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <div class="text-muted mt-1"><?= htmlspecialchars((string)$ev['note'], ENT_QUOTES, 'UTF-8') ?></div>
                                </div>
                                <div class="text-end font-mono text-muted" style="min-width: 130px; font-size: 0.74rem;">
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
    Chart.defaults.font.family = '"Be Vietnam Pro", "Segoe UI", system-ui, sans-serif';

    const paretoLabels = <?= json_encode($paretoLabelsVi, JSON_UNESCAPED_UNICODE) ?>;
    const paretoCounts = <?= json_encode($pareto['counts'] ?? []) ?>;
    const paretoCum = <?= json_encode($pareto['cumulative_pct'] ?? []) ?>;

    new Chart(document.getElementById('batchParetoChart'), {
        data: {
            labels: paretoLabels.length ? paretoLabels : ['Chưa có lỗi'],
            datasets: [
                { type: 'bar', label: 'Số lượng lỗi', data: paretoCounts.length ? paretoCounts : [0], backgroundColor: '#ef4444', borderRadius: 6, yAxisID: 'y' },
                { type: 'line', label: 'Tích lũy (%)', data: paretoCum.length ? paretoCum : [0], borderColor: '#2563eb', tension: 0.25, yAxisID: 'y1' }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } },
                y1: { position: 'right', min: 0, max: 100, grid: { drawOnChartArea: false } }
            }
        }
    });

    new Chart(document.getElementById('batchSpcChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode($spc['seq_labels'] ?: ['#1'], JSON_UNESCAPED_UNICODE) ?>,
            datasets: [
                { label: 'Số vùng lỗi / sản phẩm', data: <?= json_encode($spc['defect_counts'] ?: [0]) ?>, borderColor: '#dc2626', backgroundColor: 'rgba(220,38,38,0.1)', fill: true, tension: 0.25 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });

    const bdLabels = <?= json_encode($breakdownLabelsVi, JSON_UNESCAPED_UNICODE) ?>;
    const bdVals = <?= json_encode(array_values($breakdown)) ?>;
    new Chart(document.getElementById('batchBreakdownChart'), {
        type: 'doughnut',
        data: {
            labels: bdLabels.length ? bdLabels : ['Chưa có dữ liệu'],
            datasets: [{ data: bdVals.length ? bdVals : [1], backgroundColor: ['#16a34a', '#f59e0b', '#2563eb', '#9333ea', '#dc2626', '#0d9488'], borderWidth: 0 }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: { legend: { position: 'bottom' } }
        }
    });

    const histLabels = <?= json_encode(array_keys($areaHist), JSON_UNESCAPED_UNICODE) ?>;
    const histVals = <?= json_encode(array_values($areaHist)) ?>;
    new Chart(document.getElementById('batchAreaHistChart'), {
        type: 'bar',
        data: {
            labels: histLabels.length ? histLabels : ['0%'],
            datasets: [{ label: 'Số sản phẩm', data: histVals.length ? histVals : [0], backgroundColor: '#f59e0b', borderRadius: 6 }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
});
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
