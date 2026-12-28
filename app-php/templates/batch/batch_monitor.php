<?php
$pageTitle = 'Trung tâm Quản lý Lô Sản Xuất & Danh mục Khuyết tật';
ob_start();
$batches = $batches ?? [];
$defectCatalog = $defectCatalog ?? [];
$batchHeatmaps = $batchHeatmaps ?? [];
$unassignedStats = $unassignedStats ?? ['count' => 0, 'recent' => []];
$assignableUsers = $assignableUsers ?? [];
$defaultHeatmapBatch = !empty($batches[0]['batch_no']) ? (string)$batches[0]['batch_no'] : '';
$userRole = (string)($_SESSION['user']['role'] ?? 'qc_operator');
$canLead = in_array($userRole, ['qc_lead', 'qa_manager', 'admin'], true);

$totalBatches = count($batches);
$runningBatches = 0;
$holdBatches = 0;
$releasedBatches = 0;
foreach ($batches as $bs) {
    $st = (string)($bs['status'] ?? 'IN_INSPECTION');
    if ($st === 'HOLD') $holdBatches++;
    elseif (in_array($st, ['COMPLETED', 'RELEASED', 'CLOSED'], true)) $releasedBatches++;
    elseif ($st !== 'ARCHIVED') $runningBatches++;
}
?>

<div x-data="batchHub()" @keydown.escape.window="editModal = null; cloneModal = null">
    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-boxes"></i>
                <span>Quản trị Lô Sản Xuất (Lot / Batch QMS Hub)</span>
            </div>
            <h1 class="page-title">Trung Tâm Quản Lý Lô Sản Xuất</h1>
            <p class="page-subtitle">Đặt tên &amp; sửa thông tin lô trực tiếp, tự động đồng bộ lô từ quét đa ảnh, gom mẫu lẻ, nhân bản lô mẫu, tách/gộp lô &amp; kiểm soát HOLD</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 px-3 fw-semibold" @click="activeTab = 'batches'; showCreateForm = !showCreateForm">
                <i class="bi bi-plus-circle"></i>
                <span>Tạo lô mới</span>
            </button>
            <a href="index.php?page=inspection_batch" class="btn btn-success btn-sm d-inline-flex align-items-center gap-1 px-3 fw-semibold">
                <i class="bi bi-images"></i>
                <span>Trạm Quét Đa Ảnh / .ZIP</span>
            </a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-check-circle-fill"></i>
            <div><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <!-- KPI Summary Strip -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Tổng số Lô quản lý</div>
                <div class="h4 fw-bold font-mono mb-0"><?= $totalBatches ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Đang chạy / Kiểm định</div>
                <div class="h4 fw-bold font-mono text-primary mb-0"><?= $runningBatches ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Đang tạm giữ (HOLD)</div>
                <div class="h4 fw-bold font-mono text-danger mb-0"><?= $holdBatches ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Mẫu lẻ chưa gán Lô</div>
                <div class="h4 fw-bold font-mono text-warning mb-0"><?= (int)($unassignedStats['count'] ?? 0) ?></div>
            </div>
        </div>
    </div>

    <!-- Quy trình kiểm soát vòng đời Lô chặt chẽ -->
    <div class="qc-card mb-4 px-3 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2 small" style="background: var(--qc-surface-subtle);">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="fw-bold text-primary"><i class="bi bi-diagram-3-fill me-1"></i>Vòng đời kiểm soát Lô chặt chẽ:</span>
            <span class="badge bg-secondary-subtle text-body border">1. Nháp</span>
            <i class="bi bi-arrow-right text-muted"></i>
            <span class="badge bg-primary-subtle text-primary border">2. Đang kiểm định</span>
            <i class="bi bi-arrow-right text-muted"></i>
            <span class="badge bg-danger-subtle text-danger border">3. Tạm giữ (nếu vượt ngưỡng lỗi)</span>
            <i class="bi bi-arrow-right text-muted"></i>
            <span class="badge bg-success-subtle text-success border">4. Đã duyệt xuất (0 NCR mở + Ký số QA)</span>
            <i class="bi bi-arrow-right text-muted"></i>
            <span class="badge bg-dark-subtle text-body border">5. Cấp CoA &amp; Tem QR</span>
        </div>
        <a href="index.php?page=standards" class="small fw-semibold text-decoration-none">Cấu hình tiêu chuẩn &rarr;</a>
    </div>

    <!-- Banner Gom ảnh lẻ chưa có Lô -->
    <?php if ((int)($unassignedStats['count'] ?? 0) > 0): ?>
        <div class="qc-card mb-4 p-3" style="border-left: 4px solid var(--qc-pending);">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small">
                    <i class="bi bi-inbox-fill text-warning me-1"></i>
                    Phát hiện <strong><?= (int)$unassignedStats['count'] ?> ảnh kiểm định lẻ</strong> chưa được gắn vào Lô nào. Bạn có thể gom toàn bộ vào một Lô có sẵn hoặc tạo Lô mới ngay:
                </div>
                <form method="POST" action="index.php?page=batches" class="d-flex flex-wrap gap-2 align-items-center m-0">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="assign_unassigned_batch" value="1">
                    <input type="text" name="target_batch_no" class="form-control form-control-sm font-mono" style="width: 175px;" list="existingBatchCodes" value="BATCH-<?= date('Ymd') ?>-GOM" placeholder="Mã lô đích *" required>
                    <input type="text" name="target_batch_name" class="form-control form-control-sm" style="width: 210px;" placeholder="Tên lô (nếu tạo mới)">
                    <input type="number" name="assign_limit" class="form-control form-control-sm font-mono" style="width: 85px;" value="<?= min(200, (int)$unassignedStats['count']) ?>" min="1" max="500" title="Số mẫu gom">
                    <button class="btn btn-warning btn-sm fw-semibold">Gom vào Lô</button>
                </form>
            </div>
            <datalist id="existingBatchCodes">
                <?php foreach ($batches as $eb): ?>
                    <option value="<?= htmlspecialchars((string)$eb['batch_no'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)($eb['batch_name'] ?: $eb['material_type']), ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </datalist>
        </div>
    <?php endif; ?>

    <!-- Tab Navigation & Search/Filter Toolbar -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
        <div class="qc-filter-pills" role="tablist">
            <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="activeTab === 'batches' ? 'active bg-body' : ''" @click="activeTab = 'batches'">
                <i class="bi bi-box-seam me-1"></i> Danh sách Lô sản xuất (<?= count($batches) ?>)
            </button>
            <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="activeTab === 'heatmap' ? 'active bg-body' : ''" @click="activeTab = 'heatmap'">
                <i class="bi bi-grid-3x3-gap-fill me-1"></i> Bản đồ nhiệt theo Lô
            </button>
            <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="activeTab === 'catalog' ? 'active bg-body' : ''" @click="activeTab = 'catalog'">
                <i class="bi bi-journal-medical me-1"></i> Danh mục Khuyết tật (<?= count($defectCatalog) ?>)
            </button>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2" x-show="activeTab === 'batches'">
            <div class="input-group input-group-sm" style="width: 250px;">
                <span class="input-group-text bg-transparent"><i class="bi bi-search text-muted"></i></span>
                <input type="search" class="form-control" x-model="searchQuery" placeholder="Tìm Tên lô, Mã lô, PO, Vật liệu...">
            </div>
            <select class="form-select form-select-sm" style="width: auto;" x-model="shiftFilter">
                <option value="ALL">Mọi ca</option>
                <option value="CA-SANG">Ca sáng</option>
                <option value="CA-CHIEU">Ca chiều</option>
                <option value="CA-DEM">Ca đêm</option>
            </select>
            <div class="qc-filter-pills">
                <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'ALL_ACTIVE' ? 'active bg-body' : ''" @click="statusFilter = 'ALL_ACTIVE'">Đang quản lý</button>
                <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'RUNNING' ? 'active bg-body' : ''" @click="statusFilter = 'RUNNING'">Đang chạy</button>
                <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'HOLD' ? 'active bg-body' : ''" @click="statusFilter = 'HOLD'">HOLD</button>
                <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'DONE' ? 'active bg-body' : ''" @click="statusFilter = 'DONE'">Hoàn tất / Released</button>
                <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'ARCHIVED' ? 'active bg-body' : ''" @click="statusFilter = 'ARCHIVED'">Lưu trữ</button>
            </div>
        </div>
    </div>

    <!-- TAB 1: Production Batches -->
    <div x-show="activeTab === 'batches'">
        <!-- Create Batch Form -->
        <div class="qc-card mb-4" x-show="showCreateForm" x-cloak style="border-top: 3px solid var(--qc-accent);">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-plus-square text-primary"></i><span>Khai báo Lô sản xuất mới (Đầy đủ Tên hiển thị, PO &amp; Truy xuất)</span></h2>
                <button type="button" class="btn-close" @click="showCreateForm = false"></button>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=batches" class="row g-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_batch" value="1">
                    <div class="col-md-3">
                        <label class="form-label">Mã lô (`batch_no`) *</label>
                        <input type="text" name="batch_no" class="form-control font-mono" value="BATCH-<?= date('Ymd-Hi') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tên hiển thị của Lô (`batch_name`)</label>
                        <input type="text" name="batch_name" class="form-control" placeholder="VD: Lô Thép Cuộn Xuất Nhật Đợt 2">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Loại vật liệu *</label>
                        <input type="text" name="material_type" class="form-control" placeholder="Thép tấm cán nguội SS400" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Trạng thái mở đầu</label>
                        <select name="initial_status" class="form-select font-mono">
                            <option value="IN_INSPECTION">IN_INSPECTION</option>
                            <option value="DRAFT">DRAFT (Nháp)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Số PO / Đơn hàng</label>
                        <input type="text" name="po_number" class="form-control font-mono" placeholder="PO-2026-089">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Mã phôi (Material Lot)</label>
                        <input type="text" name="material_lot" class="form-control font-mono" placeholder="COIL-RAW-77">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Nhà cung cấp (AVL)</label>
                        <input type="text" name="supplier_name" list="avlSuppliersDatalist" class="form-control" placeholder="Chọn hoặc nhập NCC">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Dây chuyền</label>
                        <input type="text" name="production_line" class="form-control font-mono" value="LINE-STEEL-01">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Ca</label>
                        <select name="shift_code" class="form-select">
                            <option value="CA-SANG">Sáng</option>
                            <option value="CA-CHIEU">Chiều</option>
                            <option value="CA-DEM">Đêm</option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Mục tiêu</label>
                        <input type="number" name="target_quantity" class="form-control font-mono" value="100" min="1">
                    </div>
                    <div class="col-12 d-flex justify-content-end gap-2 pt-2 border-top">
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="showCreateForm = false">Đóng</button>
                        <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Tạo Lô sản xuất</button>
                    </div>
                </form>
                <datalist id="avlSuppliersDatalist">
                    <?php foreach (($suppliersList ?? []) as $sup): ?>
                        <option value="<?= htmlspecialchars((string)$sup['supplier_name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$sup['supplier_code'] . ' · ' . $sup['manual_status'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
        </div>

        <!-- Bulk Action Bar (khi tích chọn nhiều Lô) -->
        <?php if ($canLead): ?>
            <div class="qc-card mb-3 p-2 px-3" x-show="selectedIds.length > 0" x-cloak style="border-left: 4px solid var(--qc-accent);">
                <form method="POST" action="index.php?page=batches" class="d-flex flex-wrap align-items-center justify-content-between gap-2 m-0">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="bulk_batch_action" value="1">
                    <template x-for="sid in selectedIds" :key="sid">
                        <input type="hidden" name="batch_ids[]" :value="sid">
                    </template>
                    <div class="small fw-semibold">
                        Đã chọn <span class="badge bg-primary font-mono" x-text="selectedIds.length"></span> lô sản xuất
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <select name="bulk_status" class="form-select form-select-sm font-mono" style="width: auto;">
                            <option value="IN_INSPECTION">Chuyển Đang kiểm định (IN_INSPECTION)</option>
                            <option value="HOLD">Tạm giữ hàng loạt (HOLD)</option>
                            <option value="COMPLETED">Đánh dấu Hoàn tất (COMPLETED)</option>
                            <option value="CLOSED">Khóa sổ lô (CLOSED)</option>
                            <option value="ARCHIVED">Đưa vào Lưu trữ (ARCHIVED)</option>
                        </select>
                        <input type="text" name="bulk_reason" class="form-control form-control-sm" style="width: 240px;" placeholder="Ghi chú thao tác hàng loạt..." required>
                        <button class="btn btn-primary btn-sm fw-semibold">Áp dụng hàng loạt</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="selectedIds = []">Bỏ chọn</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Batches Table -->
        <div class="qc-card overflow-hidden">
            <div class="table-responsive">
                <table class="table table-modern mb-0 align-middle">
                    <thead>
                        <tr>
                            <?php if ($canLead): ?><th style="width: 36px;"></th><?php endif; ?>
                            <th>Tên Lô, Mã Lô &amp; Truy xuất</th>
                            <th>Dây chuyền / Phụ trách</th>
                            <th>Tiến độ quét</th>
                            <th>Kết quả (Đạt / Lỗi)</th>
                            <th>Lỗi chính &amp; Kế hoạch</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Quản lý Lô</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($batches)): ?>
                            <tr><td colspan="8" class="text-center py-4 text-muted">Chưa có lô sản xuất nào.</td></tr>
                        <?php else: ?>
                            <?php foreach ($batches as $b): ?>
                                <?php
                                    $inspected = (int)($b['inspected_count'] ?? 0);
                                    $target = max(1, (int)($b['target_quantity'] ?? 1));
                                    $okCount = (int)($b['ok_count'] ?? 0);
                                    $defCount = (int)($b['defect_count'] ?? 0);
                                    $defRate = $inspected > 0 ? round(($defCount / $inspected) * 100, 1) : 0.0;
                                    $batchStatus = (string)($b['status'] ?? 'IN_INSPECTION');
                                    $displayName = trim((string)($b['batch_name'] ?? ''));
                                    $searchBlob = mb_strtolower(implode(' ', [
                                        $b['batch_no'] ?? '',
                                        $displayName,
                                        $b['material_type'] ?? '',
                                        $b['po_number'] ?? '',
                                        $b['material_lot'] ?? '',
                                        $b['supplier_name'] ?? '',
                                        $b['production_line'] ?? '',
                                        $b['lead_name'] ?? '',
                                    ]), 'UTF-8');
                                    $rowPayload = [
                                        'id'                => (int)$b['id'],
                                        'batch_no'          => (string)$b['batch_no'],
                                        'batch_name'        => $displayName,
                                        'material_type'     => (string)($b['material_type'] ?? ''),
                                        'po_number'         => (string)($b['po_number'] ?? ''),
                                        'material_lot'      => (string)($b['material_lot'] ?? ''),
                                        'supplier_name'     => (string)($b['supplier_name'] ?? ''),
                                        'production_line'   => (string)($b['production_line'] ?? ''),
                                        'shift_code'        => (string)($b['shift_code'] ?? 'CA-SANG'),
                                        'target_quantity'   => (int)($b['target_quantity'] ?? 100),
                                        'inspector_lead_id' => (int)($b['inspector_lead_id'] ?? 0),
                                        'notes'             => (string)($b['notes'] ?? ''),
                                    ];
                                ?>
                                <tr style="<?= $batchStatus === 'HOLD' ? 'border-left: 4px solid var(--qc-defect); background: rgba(220,38,38,0.025);' : '' ?>" x-show="matchesRow(<?= htmlspecialchars(json_encode($batchStatus), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string)($b['shift_code'] ?? '')), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($searchBlob, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                                    <?php if ($canLead): ?>
                                        <td>
                                            <input type="checkbox" class="form-check-input" value="<?= (int)$b['id'] ?>" x-model="selectedIds">
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <div class="d-flex align-items-center gap-1">
                                            <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$b['batch_no']) ?>" class="fw-bold text-decoration-none">
                                                <?= htmlspecialchars($displayName !== '' ? $displayName : (string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?>
                                            </a>
                                            <button type="button"
                                                    class="btn btn-link btn-sm p-0 ms-1 text-primary"
                                                    title="Đổi tên lô & sửa thông tin lô này"
                                                    @click='openEdit(<?= htmlspecialchars(json_encode($rowPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)'>
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                        </div>
                                        <div class="small font-mono text-muted">
                                            Mã: <strong><?= htmlspecialchars((string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <?php if (!empty($b['po_number'])): ?> · PO: <?= htmlspecialchars((string)$b['po_number'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                                        </div>
                                        <div class="small text-muted">
                                            <?= htmlspecialchars((string)($b['material_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                            <?php if (!empty($b['supplier_name'])): ?> · NCC: <?= htmlspecialchars((string)$b['supplier_name'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="small">
                                        <div><code><?= htmlspecialchars((string)($b['production_line'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code> · <?= htmlspecialchars((string)($b['shift_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-muted"><i class="bi bi-person-check"></i> <?= htmlspecialchars((string)($b['lead_name'] ?: 'Chưa gán'), ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="small">
                                        <span class="font-mono fw-semibold"><?= $inspected ?></span> / <span class="font-mono"><?= $target ?></span> mẫu
                                        <div class="progress mt-1" style="height: 6px; width: 115px; background: var(--qc-surface-subtle);">
                                            <div class="progress-bar" style="width: <?= min(100, round(($inspected / $target) * 100)) ?>%; background: var(--qc-accent);"></div>
                                        </div>
                                    </td>
                                    <td class="small font-mono">
                                        <span style="color: var(--qc-ok);" class="fw-semibold"><?= $okCount ?> Đạt</span>
                                        <span class="text-muted">·</span>
                                        <span style="color: var(--qc-defect);" class="fw-semibold"><?= $defCount ?> Lỗi (<?= htmlspecialchars((string)($b['defect_rate_pct'] ?? $defRate), ENT_QUOTES, 'UTF-8') ?>%)</span>
                                        <div class="text-muted mt-1">Tỷ lệ đạt <?= htmlspecialchars((string)($b['pass_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>%</div>
                                    </td>
                                    <td class="small">
                                        <div class="text-muted">Lỗi chính: <strong><?= htmlspecialchars((string)($b['top_defect_name'] ?? 'Chưa có lỗi'), ENT_QUOTES, 'UTF-8') ?></strong> (<?= (int)($b['top_defect_count'] ?? 0) ?>)</div>
                                        <?php if (!empty($b['action_plan_id'])): ?>
                                            <div class="mt-1"><span class="status-pill status-info"><?= htmlspecialchars((string)$b['action_plan_action'], ENT_QUOTES, 'UTF-8') ?></span> <span class="font-mono"><?= htmlspecialchars((string)$b['action_plan_status'], ENT_QUOTES, 'UTF-8') ?></span></div>
                                        <?php else: ?>
                                            <details class="mt-1">
                                                <summary class="text-primary" style="cursor:pointer">+ Kế hoạch xử lý</summary>
                                                <form method="POST" action="index.php?page=batches" class="mt-1">
                                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                                    <input type="hidden" name="create_action_plan" value="1">
                                                    <input type="hidden" name="batch_no" value="<?= htmlspecialchars((string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <?php $suggested = (string)($b['suggested_action'] ?? 'REINSPECT'); ?>
                                                    <select name="recommended_action" class="form-select form-select-sm mb-1">
                                                        <option value="<?= htmlspecialchars($suggested, ENT_QUOTES, 'UTF-8') ?>">Đề xuất: <?= htmlspecialchars($suggested, ENT_QUOTES, 'UTF-8') ?></option>
                                                        <option value="REINSPECT">Kiểm tra lại</option>
                                                        <option value="REWORK">Sửa lại</option>
                                                        <option value="SCRAP">Hủy bỏ</option>
                                                        <option value="HOLD">Tạm giữ</option>
                                                        <option value="PASS">Cho qua</option>
                                                    </select>
                                                    <input type="text" name="reason" class="form-control form-control-sm mb-1" placeholder="Việc cần xử lý..." required>
                                                    <button class="btn btn-primary btn-sm py-0">Lưu</button>
                                                </form>
                                            </details>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (in_array($batchStatus, ['COMPLETED', 'RELEASED', 'CLOSED'], true)): ?>
                                            <span class="status-pill status-ok"><?= htmlspecialchars(\App\Services\DefectTranslator::statusVi($batchStatus), ENT_QUOTES, 'UTF-8') ?></span>
                                            <div class="mt-1"><a href="index.php?page=batch_qr_label&batch_no=<?= urlencode((string)$b['batch_no']) ?>" target="_blank" class="small text-success text-decoration-none"><i class="bi bi-qr-code"></i> Tem QR / CoA</a></div>
                                        <?php elseif ($batchStatus === 'HOLD'): ?>
                                            <span class="status-pill status-defect"><?= htmlspecialchars(\App\Services\DefectTranslator::statusVi($batchStatus), ENT_QUOTES, 'UTF-8') ?></span>
                                            <div class="text-danger mt-1" style="font-size:0.72rem;"><i class="bi bi-lock-fill"></i> Khóa xuất CoA</div>
                                        <?php elseif ($batchStatus === 'PARTIAL_RELEASE'): ?>
                                            <span class="status-pill status-pending"><?= htmlspecialchars(\App\Services\DefectTranslator::statusVi($batchStatus), ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php elseif ($batchStatus === 'ARCHIVED'): ?>
                                            <span class="status-pill status-neutral font-mono">ARCHIVED</span>
                                        <?php else: ?>
                                            <span class="status-pill status-accent font-mono"><?= htmlspecialchars($batchStatus, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                            <a href="index.php?page=inspection_batch&batch_no=<?= urlencode((string)$b['batch_no']) ?>"
                                               class="btn btn-outline-success btn-sm"
                                               title="Tải thêm nhiều ảnh / gói .ZIP vào Lô này">
                                                <i class="bi bi-images"></i> +Ảnh
                                            </a>
                                            <button type="button"
                                                    class="btn btn-outline-primary btn-sm"
                                                    title="Sửa tên hiển thị & thông tin quản lý Lô"
                                                    @click='openEdit(<?= htmlspecialchars(json_encode($rowPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)'>
                                                <i class="bi bi-pencil"></i> Sửa tên
                                            </button>
                                            <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$b['batch_no']) ?>"
                                               class="btn btn-primary btn-sm fw-semibold"
                                               title="Mở trang QMS Lô: 5 Biểu đồ, Tách/Gộp Lô, So sánh 2 Lô & E-Signature">
                                                <i class="bi bi-bar-chart-steps"></i> QMS Lô
                                            </a>
                                            <button type="button"
                                                    class="btn btn-outline-secondary btn-sm"
                                                    title="Nhân bản cấu hình lô này sang mã lô mới"
                                                    @click='openClone(<?= (int)$b['id'] ?>, <?= htmlspecialchars(json_encode((string)$b['batch_no']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($displayName ?: (string)$b['material_type'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)'>
                                                <i class="bi bi-copy"></i>
                                            </button>
                                            <?php if (!empty($b['coa_eligible'])): ?>
                                                <a href="index.php?page=batch_print&batch_no=<?= urlencode((string)$b['batch_no']) ?>" class="btn btn-outline-success btn-sm" title="Lô đã RELEASED & 0 NCR mở — Sẵn sàng cấp Chứng nhận CoA/CoC B2B"><i class="bi bi-patch-check-fill"></i> CoA</a>
                                            <?php else: ?>
                                                <a href="index.php?page=batch_print&batch_no=<?= urlencode((string)$b['batch_no']) ?>" class="btn btn-outline-secondary btn-sm text-danger" title="CoA Gate đang KHÓA (chưa RELEASED hoặc còn <?= (int)($b['open_ncr_count'] ?? 0) ?> NCR mở)"><i class="bi bi-lock-fill"></i></a>
                                            <?php endif; ?>
                                            <a href="index.php?page=export_csv&keyword=<?= urlencode((string)$b['batch_no']) ?>" class="btn btn-outline-secondary btn-sm" title="Xuất CSV lô này"><i class="bi bi-download"></i></a>
                                            <?php if ($canLead && $batchStatus !== 'ARCHIVED'): ?>
                                                <form method="POST" action="index.php?page=batches" class="m-0">
                                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                                    <input type="hidden" name="delete_or_archive_batch" value="1">
                                                    <input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="<?= $inspected === 0 ? 'Xóa lô trống (0 mẫu)' : 'Đưa lô vào Lưu trữ (ARCHIVED)' ?>">
                                                        <i class="bi <?= $inspected === 0 ? 'bi-trash3' : 'bi-archive' ?>"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: Spatial Defect Heatmap per Batch -->
    <div x-show="activeTab === 'heatmap'" x-cloak>
        <?php if (!empty($batches)): ?>
            <div class="qc-card mb-4" style="border-left: 4px solid var(--qc-defect);">
                <div class="qc-card-header flex-wrap gap-2">
                    <h2 class="qc-card-title">
                        <i class="bi bi-grid-3x3-gap-fill text-danger"></i>
                        <span>Bản đồ nhiệt vị trí khuyết tật theo Lô</span>
                        <code class="ms-1 text-primary" x-text="selectedBatchHeatmap"></code>
                    </h2>
                    <select class="form-select form-select-sm font-mono" style="width: auto; min-width: 220px;" x-model="selectedBatchHeatmap">
                        <?php foreach ($batches as $hb): ?>
                            <option value="<?= htmlspecialchars((string)$hb['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars(((string)($hb['batch_name'] ?: $hb['batch_no'])) . ' [' . $hb['batch_no'] . ']', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="qc-card-body">
                    <div class="d-flex justify-content-between small text-muted mb-2 font-mono">
                        <span>&larr; Mép trái băng chuyền</span>
                        <span>Điểm nóng: <strong class="text-danger" x-text="currentHm().hotspot_label"></strong></span>
                        <span>Mép phải &rarr;</span>
                    </div>
                    <div class="p-2 rounded-3 border" style="background: var(--qc-surface-subtle);">
                        <template x-for="(rowCells, rIdx) in currentHm().grid" :key="rIdx">
                            <div class="d-flex gap-1 mb-1">
                                <template x-for="(cnt, cIdx) in rowCells" :key="cIdx">
                                    <div class="flex-fill text-center rounded-2 py-2 font-mono fw-semibold" :style="cellStyle(cnt)" x-text="cnt"></div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- TAB 3: Defect Catalog -->
    <div x-show="activeTab === 'catalog'" x-cloak>
        <div class="row g-3">
            <?php foreach ($defectCatalog as $dc): ?>
                <?php
                    $sev = (string)($dc['severity_level'] ?? 'LOW');
                    $sevPill = ($sev === 'CRITICAL' || $sev === 'HIGH') ? 'status-defect' : ($sev === 'MEDIUM' ? 'status-pending' : 'status-info');
                ?>
                <div class="col-md-6 col-lg-4">
                    <div class="qc-card h-100 p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <span class="status-pill status-neutral font-mono"><?= htmlspecialchars((string)$dc['code'], ENT_QUOTES, 'UTF-8') ?></span>
                                <h2 class="h6 fw-bold mt-2 mb-1"><?= htmlspecialchars((string)$dc['display_name_vi'], ENT_QUOTES, 'UTF-8') ?></h2>
                            </div>
                            <span class="status-pill <?= $sevPill ?> font-mono"><?= htmlspecialchars($sev, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <p class="small text-muted mb-2"><?= htmlspecialchars((string)($dc['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                        <div class="small text-primary fw-semibold"><?= htmlspecialchars((string)($dc['recommended_action'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- MODAL 1: Sửa Tên & Thông tin Quản lý Lô ngay tại chỗ -->
    <template x-if="editModal !== null">
        <div class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center p-3"
             style="background: rgba(15,23,42,0.6); z-index: 1080;"
             @click.self="editModal = null">
            <div class="qc-card w-100 shadow-lg" style="max-width: 720px;">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-pencil-square text-primary"></i>
                        <span>Đổi Tên Hiển Thị &amp; Cập Nhật Lô <code x-text="editModal.batch_no"></code></span>
                    </h2>
                    <button type="button" class="btn-close" @click="editModal = null"></button>
                </div>
                <div class="qc-card-body">
                    <form method="POST" action="index.php?page=batches" class="row g-3">
                        <?= \App\Services\SecurityHelper::csrfField() ?>
                        <input type="hidden" name="quick_edit_batch" value="1">
                        <input type="hidden" name="batch_id" :value="editModal.id">

                        <div class="col-md-7">
                            <label class="form-label fw-semibold">Tên hiển thị của Lô (`batch_name`)</label>
                            <input type="text" name="batch_name" class="form-control" x-model="editModal.batch_name" placeholder="VD: Lô Thép Tấm Khách Hàng Toyota Đợt 1">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Loại vật liệu *</label>
                            <input type="text" name="material_type" class="form-control" x-model="editModal.material_type" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Số PO / Đơn hàng</label>
                            <input type="text" name="po_number" class="form-control font-mono" x-model="editModal.po_number">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Mã phôi (Material Lot)</label>
                            <input type="text" name="material_lot" class="form-control font-mono" x-model="editModal.material_lot">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Nhà cung cấp</label>
                            <input type="text" name="supplier_name" class="form-control" x-model="editModal.supplier_name">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Dây chuyền</label>
                            <input type="text" name="production_line" class="form-control font-mono" x-model="editModal.production_line">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Ca làm việc</label>
                            <select name="shift_code" class="form-select" x-model="editModal.shift_code">
                                <option value="CA-SANG">Ca sáng</option>
                                <option value="CA-CHIEU">Ca chiều</option>
                                <option value="CA-DEM">Ca đêm</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Mục tiêu</label>
                            <input type="number" name="target_quantity" class="form-control font-mono" x-model="editModal.target_quantity" min="1">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">QC Phụ trách</label>
                            <select name="inspector_lead_id" class="form-select" x-model="editModal.inspector_lead_id">
                                <option value="0">-- Chưa gán --</option>
                                <?php foreach ($assignableUsers as $au): ?>
                                    <option value="<?= (int)$au['id'] ?>"><?= htmlspecialchars((string)$au['full_name'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Ghi chú vận hành Lô</label>
                            <input type="text" name="notes" class="form-control" x-model="editModal.notes" placeholder="Ghi chú đặc biệt về lô hàng, khách hàng, yêu cầu đóng gói...">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Lý do cập nhật (ghi Audit Log) *</label>
                            <input type="text" name="edit_reason" class="form-control" value="Cập nhật tên hiển thị & thông tin quản lý lô" required>
                        </div>
                        <div class="col-12 d-flex justify-content-end gap-2 border-top pt-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="editModal = null">Hủy</button>
                            <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Lưu thông tin Lô</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </template>

    <!-- MODAL 2: Nhân bản Lô mẫu (Clone Batch) -->
    <template x-if="cloneModal !== null">
        <div class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center p-3"
             style="background: rgba(15,23,42,0.6); z-index: 1080;"
             @click.self="cloneModal = null">
            <div class="qc-card w-100 shadow-lg" style="max-width: 480px;">
                <div class="qc-card-header">
                    <h2 class="qc-card-title"><i class="bi bi-copy text-primary"></i><span>Nhân bản Lô mẫu <code x-text="cloneModal.src_no"></code></span></h2>
                    <button type="button" class="btn-close" @click="cloneModal = null"></button>
                </div>
                <div class="qc-card-body">
                    <form method="POST" action="index.php?page=batches">
                        <?= \App\Services\SecurityHelper::csrfField() ?>
                        <input type="hidden" name="clone_batch" value="1">
                        <input type="hidden" name="source_batch_id" :value="cloneModal.id">
                        <div class="mb-2">
                            <label class="form-label">Mã Lô mới *</label>
                            <input type="text" name="new_batch_no" class="form-control font-mono" x-model="cloneModal.new_no" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Tên hiển thị Lô mới</label>
                            <input type="text" name="new_batch_name" class="form-control" x-model="cloneModal.new_name">
                        </div>
                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="cloneModal = null">Hủy</button>
                            <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Tạo bản sao Lô</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function batchHub() {
    return {
        activeTab: 'batches',
        showCreateForm: false,
        statusFilter: 'ALL_ACTIVE',
        shiftFilter: 'ALL',
        searchQuery: '',
        selectedIds: [],
        editModal: null,
        cloneModal: null,
        selectedBatchHeatmap: <?= json_encode($defaultHeatmapBatch, JSON_UNESCAPED_UNICODE) ?>,
        heatmaps: <?= json_encode($batchHeatmaps, JSON_UNESCAPED_UNICODE) ?>,

        matchesRow(status, shift, searchBlob) {
            if (this.statusFilter === 'ALL_ACTIVE' && status === 'ARCHIVED') return false;
            if (this.statusFilter === 'RUNNING' && !['DRAFT', 'IN_PROGRESS', 'IN_INSPECTION', 'PARTIAL_RELEASE'].includes(status)) return false;
            if (this.statusFilter === 'HOLD' && status !== 'HOLD') return false;
            if (this.statusFilter === 'DONE' && !['COMPLETED', 'RELEASED', 'CLOSED'].includes(status)) return false;
            if (this.statusFilter === 'ARCHIVED' && status !== 'ARCHIVED') return false;
            if (this.shiftFilter !== 'ALL' && shift !== this.shiftFilter) return false;
            const q = this.searchQuery.trim().toLowerCase();
            if (q !== '' && !searchBlob.includes(q)) return false;
            return true;
        },

        openEdit(payload) {
            this.editModal = Object.assign({}, payload);
        },

        openClone(id, srcNo, srcName) {
            this.cloneModal = {
                id: id,
                src_no: srcNo,
                new_no: srcNo + '-COPY-' + String(Math.floor(10 + Math.random() * 89)),
                new_name: srcName + ' (Đợt mới)'
            };
        },

        currentHm() {
            return this.heatmaps[this.selectedBatchHeatmap] || { cols: 8, rows: 6, grid: Array.from({length: 6}, () => Array(8).fill(0)), max_cell: 0, total_boxes: 0, hotspot_label: 'Chưa có điểm nóng' };
        },

        cellStyle(cnt) {
            const maxVal = Math.max(1, Number(this.currentHm().max_cell || 1));
            const n = Number(cnt || 0);
            if (n === 0) return 'background: rgba(148,163,184,0.08); color: inherit; font-size: 0.78rem;';
            const ratio = n / maxVal;
            const alpha = (0.20 + 0.78 * ratio).toFixed(2);
            const bg = ratio >= 0.65 ? `rgba(220,38,38,${alpha})` : `rgba(234,88,12,${alpha})`;
            const fg = ratio >= 0.50 ? '#ffffff' : 'inherit';
            return `background: ${bg}; color: ${fg}; font-size: 0.78rem;`;
        }
    };
}
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
