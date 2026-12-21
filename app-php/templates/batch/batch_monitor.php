<?php
$pageTitle = 'Lô sản xuất & Danh mục Khuyết tật';
ob_start();
$batches = $batches ?? [];
$defectCatalog = $defectCatalog ?? [];
$batchHeatmaps = $batchHeatmaps ?? [];
$defaultHeatmapBatch = !empty($batches[0]['batch_no']) ? (string)$batches[0]['batch_no'] : '';
?>

<div x-data='{
        activeTab: "batches",
        showCreateForm: false,
        statusFilter: "ALL",
        selectedBatchHeatmap: <?= json_encode($defaultHeatmapBatch, JSON_UNESCAPED_UNICODE) ?>,
        heatmaps: <?= json_encode($batchHeatmaps, JSON_UNESCAPED_UNICODE) ?>,
        currentHm() {
            return this.heatmaps[this.selectedBatchHeatmap] || { cols: 8, rows: 6, grid: Array.from({length: 6}, () => Array(8).fill(0)), max_cell: 0, total_boxes: 0, hotspot_label: "Chưa có điểm nóng" };
        },
        cellStyle(cnt) {
            const maxVal = Math.max(1, Number(this.currentHm().max_cell || 1));
            const n = Number(cnt || 0);
            if (n === 0) return "background: rgba(148,163,184,0.08); color: inherit; font-size: 0.78rem;";
            const ratio = n / maxVal;
            const alpha = (0.20 + 0.78 * ratio).toFixed(2);
            const bg = ratio >= 0.65 ? `rgba(220,38,38,${alpha})` : `rgba(234,88,12,${alpha})`;
            const fg = ratio >= 0.50 ? "#ffffff" : "inherit";
            return `background: ${bg}; color: ${fg}; font-size: 0.78rem;`;
        }
     }'>
    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-boxes"></i>
                <span>Sản xuất &amp; Tiêu chuẩn QC</span>
            </div>
            <h1 class="page-title">Quản Lý Lô Sản Xuất &amp; Danh Mục Lỗi</h1>
            <p class="page-subtitle">Theo dõi tiến độ kiểm định theo lô, tự động tạm giữ lô (HOLD) khi vượt ngưỡng lỗi</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 px-3" @click="activeTab = 'batches'; showCreateForm = !showCreateForm">
                <i class="bi bi-plus-circle"></i>
                <span>Tạo lô mới</span>
            </button>
            <a href="index.php?page=inspection_batch" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 px-3">
                <i class="bi bi-images"></i>
                <span>Quét hàng loạt</span>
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

    <!-- Tab Navigation -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div class="qc-filter-pills" role="tablist">
            <button type="button"
                    role="tab"
                    class="qc-filter-pill border-0 bg-transparent"
                    :class="activeTab === 'batches' ? 'active bg-body' : ''"
                    @click="activeTab = 'batches'">
                <i class="bi bi-box-seam me-1"></i> Lô sản xuất (<?= count($batches) ?>)
            </button>
            <button type="button"
                    role="tab"
                    class="qc-filter-pill border-0 bg-transparent"
                    :class="activeTab === 'catalog' ? 'active bg-body' : ''"
                    @click="activeTab = 'catalog'">
                <i class="bi bi-journal-medical me-1"></i> Danh mục 6 loại lỗi NEU-DET (<?= count($defectCatalog) ?>)
            </button>
        </div>

        <div class="qc-filter-pills" x-show="activeTab === 'batches'">
            <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'ALL' ? 'active bg-body' : ''" @click="statusFilter = 'ALL'">Tất cả</button>
            <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'IN_PROGRESS' ? 'active bg-body' : ''" @click="statusFilter = 'IN_PROGRESS'">Đang chạy</button>
            <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'COMPLETED' ? 'active bg-body' : ''" @click="statusFilter = 'COMPLETED'">Hoàn tất</button>
            <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="statusFilter === 'HOLD' ? 'active bg-body' : ''" @click="statusFilter = 'HOLD'">Tạm giữ (HOLD)</button>
        </div>
    </div>

    <!-- TAB 1: Production Batches -->
    <div x-show="activeTab === 'batches'">
        <!-- Collapsible Create Batch Form -->
        <div class="qc-card mb-4" x-show="showCreateForm" x-cloak style="border-top: 3px solid var(--qc-accent);">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-plus-square text-primary"></i>
                    <span>Khai báo lô sản xuất mới</span>
                </h2>
                <button type="button" class="btn-close" aria-label="Đóng" @click="showCreateForm = false"></button>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=batches" class="row g-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_batch" value="1">
                    <div class="col-md-3">
                        <label class="form-label" for="batch_no_create">Mã lô <span class="text-danger">*</span></label>
                        <input type="text" id="batch_no_create" name="batch_no" class="form-control font-mono" placeholder="BATCH-2026-E1" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="material_type_create">Vật liệu <span class="text-danger">*</span></label>
                        <input type="text" id="material_type_create" name="material_type" class="form-control" placeholder="Thép tấm cán nguội SS400" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="production_line_create">Dây chuyền</label>
                        <input type="text" id="production_line_create" name="production_line" class="form-control font-mono" value="LINE-STEEL-01">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="shift_code_create">Ca làm việc</label>
                        <select id="shift_code_create" name="shift_code" class="form-select">
                            <option value="CA-SANG">Ca sáng</option>
                            <option value="CA-CHIEU">Ca chiều</option>
                            <option value="CA-DEM">Ca đêm</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="target_qty_create">Sản lượng mục tiêu</label>
                        <input type="number" id="target_qty_create" name="target_quantity" class="form-control font-mono" value="100" min="1">
                    </div>
                    <div class="col-12 d-flex justify-content-end gap-2 pt-2 border-top">
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="showCreateForm = false">Đóng</button>
                        <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Lưu lô sản xuất</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Interactive Per-Batch Spatial Defect Heatmap -->
        <?php if (!empty($batches)): ?>
            <div class="qc-card mb-4" x-ref="batchHeatmapCard" style="border-left: 4px solid var(--qc-defect);">
                <div class="qc-card-header flex-wrap gap-2">
                    <h2 class="qc-card-title">
                        <i class="bi bi-grid-3x3-gap-fill text-danger"></i>
                        <span>Bản đồ nhiệt vị trí khuyết tật theo Lô</span>
                        <code class="ms-1 text-primary" x-text="selectedBatchHeatmap"></code>
                    </h2>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <label for="batch_hm_select" class="small text-muted mb-0">Chọn lô:</label>
                        <select id="batch_hm_select" class="form-select form-select-sm font-mono" style="width: auto; min-width: 190px;" x-model="selectedBatchHeatmap">
                            <?php foreach ($batches as $hb): ?>
                                <option value="<?= htmlspecialchars((string)$hb['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string)$hb['batch_no'] . ' (' . (int)($hb['defect_count'] ?? 0) . ' mẫu lỗi)', ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="status-pill status-defect font-mono" x-text="currentHm().total_boxes + ' vùng lỗi'"></span>
                    </div>
                </div>
                <div class="qc-card-body">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 small text-muted mb-2 font-mono">
                        <span>&larr; Mép trái băng chuyền</span>
                        <span>Điểm nóng của lô: <strong class="text-danger" x-text="currentHm().hotspot_label"></strong></span>
                        <span>Mép phải &rarr;</span>
                    </div>
                    <div class="p-2 rounded-3 border" style="background: var(--qc-surface-subtle);">
                        <template x-for="(rowCells, rIdx) in currentHm().grid" :key="rIdx">
                            <div class="d-flex gap-1 mb-1">
                                <template x-for="(cnt, cIdx) in rowCells" :key="cIdx">
                                    <div class="flex-fill text-center rounded-2 py-2 font-mono fw-semibold"
                                         :style="cellStyle(cnt)"
                                         :title="`Lô ${selectedBatchHeatmap} — Ô [Hàng ${rIdx + 1}, Cột ${cIdx + 1}]: ${cnt} khuyết tật`"
                                         x-text="cnt"></div>
                                </template>
                            </div>
                        </template>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-2 small text-muted">
                        <span>Bấm nút <strong>Bản đồ nhiệt</strong> ở từng dòng lô bên dưới để chuyển nhanh giữa các lô sản xuất.</span>
                        <span class="font-mono" style="font-size: 0.72rem;">Mật độ lỗi: Thấp &rarr; Cao</span>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Batches Table -->
        <div class="qc-card overflow-hidden">
            <div class="table-responsive">
                <table class="table table-modern mb-0">
                    <thead>
                        <tr>
                            <th>Mã Lô &amp; Vật liệu</th>
                            <th>Dây chuyền / Ca</th>
                            <th>Tiến độ quét</th>
                            <th>Kết quả (Đạt / Lỗi)</th>
                            <th>Phân bố lỗi / Kế hoạch</th>
                            <th>Trạng thái lô</th>
                            <th class="text-end">Thao tác QC</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($batches)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">Chưa có lô sản xuất nào.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($batches as $b): ?>
                                <?php
                                    $inspected = (int)($b['inspected_count'] ?? 0);
                                    $target = max(1, (int)($b['target_quantity'] ?? 1));
                                    $okCount = (int)($b['ok_count'] ?? 0);
                                    $defCount = (int)($b['defect_count'] ?? 0);
                                    $defRate = $inspected > 0 ? round(($defCount / $inspected) * 100, 1) : 0.0;
                                    $batchStatus = (string)($b['status'] ?? 'IN_PROGRESS');
                                ?>
                                <tr x-show="statusFilter === 'ALL' || statusFilter === '<?= htmlspecialchars($batchStatus, ENT_QUOTES, 'UTF-8') ?>'">
                                    <td>
                                        <a href="index.php?page=inspection&keyword=<?= urlencode((string)$b['batch_no']) ?>" class="fw-bold font-mono text-decoration-none d-block">
                                            <?= htmlspecialchars((string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?>
                                        </a>
                                        <span class="small text-muted"><?= htmlspecialchars((string)($b['material_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td class="small">
                                        <div><code><?= htmlspecialchars((string)($b['production_line'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></div>
                                        <span class="text-muted"><?= htmlspecialchars((string)($b['shift_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td class="small">
                                        <span class="font-mono fw-semibold"><?= $inspected ?></span> / <span class="font-mono"><?= $target ?></span> mẫu
                                        <div class="progress mt-1" style="height: 5px; width: 120px; background: var(--qc-surface-subtle);">
                                            <div class="progress-bar" style="width: <?= min(100, round(($inspected / $target) * 100)) ?>%; background: var(--qc-accent);"></div>
                                        </div>
                                    </td>
                                    <td class="small font-mono">
                                        <span style="color: var(--qc-ok);" class="fw-semibold"><?= $okCount ?> Đạt</span>
                                        <span class="text-muted">·</span>
                                        <span style="color: var(--qc-defect);" class="fw-semibold"><?= $defCount ?> Lỗi (<?= htmlspecialchars((string)($b['defect_rate_pct'] ?? $defRate), ENT_QUOTES, 'UTF-8') ?>%)</span>
                                        <div class="text-muted mt-1">Đạt <?= htmlspecialchars((string)($b['pass_rate_pct'] ?? 0), ENT_QUOTES, 'UTF-8') ?>% · <?= htmlspecialchars((string)($b['avg_processing_ms'] ?? '—'), ENT_QUOTES, 'UTF-8') ?> ms</div>
                                    </td>
                                    <td class="small">
                                        <?php $side = (string)($b['dominant_defect_side'] ?? 'NONE'); ?>
                                        <div>Trái <?= (int)($b['left_defects'] ?? 0) ?> · Giữa <?= (int)($b['center_defects'] ?? 0) ?> · Phải <?= (int)($b['right_defects'] ?? 0) ?></div>
                                        <div class="text-muted">Lỗi chính: <?= htmlspecialchars((string)($b['top_defect_name'] ?? 'Chưa có lỗi'), ENT_QUOTES, 'UTF-8') ?> (<?= (int)($b['top_defect_count'] ?? 0) ?>)</div>
                                        <?php if ($side !== 'NONE'): ?><span class="status-pill status-pending">Tập trung: <?= htmlspecialchars($side, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                        <?php if (!empty($b['action_plan_id'])): ?>
                                            <div class="mt-1"><span class="status-pill status-info"><?= htmlspecialchars((string)$b['action_plan_action'], ENT_QUOTES, 'UTF-8') ?></span> <?= htmlspecialchars((string)$b['action_plan_status'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php if (in_array($_SESSION['user']['role'] ?? '', ['qc_lead', 'admin'], true)): ?>
                                                <form method="POST" action="index.php?page=batches" class="mt-1 d-flex gap-1">
                                                    <?= \App\Services\SecurityHelper::csrfField() ?><input type="hidden" name="update_action_plan" value="1"><input type="hidden" name="plan_id" value="<?= (int)$b['action_plan_id'] ?>">
                                                    <select name="plan_status" class="form-select form-select-sm"><option value="IN_PROGRESS">Đang xử lý</option><option value="COMPLETED">Hoàn tất</option><option value="CANCELLED">Hủy</option><option value="OPEN">Mở lại</option></select><button class="btn btn-outline-primary btn-sm">Cập nhật</button>
                                                </form>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <details class="mt-1"><summary class="text-primary" style="cursor:pointer">Lập kế hoạch</summary>
                                                <form method="POST" action="index.php?page=batches" class="mt-2">
                                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                                    <input type="hidden" name="create_action_plan" value="1"><input type="hidden" name="batch_no" value="<?= htmlspecialchars((string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <?php $suggested = (string)($b['suggested_action'] ?? 'REINSPECT'); ?>
                                                    <select name="recommended_action" class="form-select form-select-sm mb-1" required><option value="<?= htmlspecialchars($suggested, ENT_QUOTES, 'UTF-8') ?>">Đề xuất: <?= htmlspecialchars($suggested, ENT_QUOTES, 'UTF-8') ?></option><option value="REINSPECT">Kiểm tra lại</option><option value="REWORK">Sửa chữa</option><option value="SCRAP">Loại bỏ</option><option value="HOLD">Tạm giữ</option><option value="PASS">Cho qua</option></select>
                                                    <select name="owner_id" class="form-select form-select-sm mb-1"><option value="0">-- Người phụ trách --</option><?php foreach (($assignableUsers ?? []) as $assignee): ?><option value="<?= (int)$assignee['id'] ?>"><?= htmlspecialchars((string)$assignee['full_name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string)$assignee['role'], ENT_QUOTES, 'UTF-8') ?>)</option><?php endforeach; ?></select>
                                                    <input type="date" name="due_date" class="form-control form-control-sm mb-1"><textarea name="reason" class="form-control form-control-sm mb-1" rows="2" placeholder="Nguyên nhân / việc cần làm" required></textarea>
                                                    <button class="btn btn-primary btn-sm">Lưu</button>
                                                </form>
                                            </details>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($batchStatus === 'COMPLETED'): ?>
                                            <span class="status-pill status-ok">Hoàn tất</span>
                                        <?php elseif ($batchStatus === 'HOLD'): ?>
                                            <span class="status-pill status-defect">Tạm giữ (HOLD)</span>
                                        <?php else: ?>
                                            <span class="status-pill status-accent">Đang chạy</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                            <button type="button"
                                                    class="btn btn-outline-danger btn-sm"
                                                    title="Xem bản đồ nhiệt vị trí lỗi của lô này"
                                                    @click="selectedBatchHeatmap = '<?= htmlspecialchars((string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?>'; $refs.batchHeatmapCard?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })">
                                                <i class="bi bi-grid-3x3-gap-fill"></i> Bản đồ nhiệt
                                            </button>
                                            <a href="index.php?page=batch_print&batch_no=<?= urlencode((string)$b['batch_no']) ?>" class="btn btn-outline-secondary btn-sm" title="In biên bản nghiệm thu lô">
                                                <i class="bi bi-printer"></i> In
                                            </a>
                                            <a href="index.php?page=export_csv&keyword=<?= urlencode((string)$b['batch_no']) ?>" class="btn btn-outline-secondary btn-sm" title="Xuất CSV riêng lô này">
                                                <i class="bi bi-download"></i> CSV
                                            </a>
                                            <form method="POST" action="index.php?page=batches" class="m-0">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="evaluate_hold_batch" value="1">
                                                <input type="hidden" name="batch_no" value="<?= htmlspecialchars((string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="max_defect_pct" value="10">
                                                <button type="submit" class="btn btn-outline-warning btn-sm" title="Kiểm tra ngưỡng lỗi 10% (sp_evaluate_batch_hold)">
                                                    <i class="bi bi-shield-exclamation"></i> Check ngưỡng
                                                </button>
                                            </form>
                                            <form method="POST" action="index.php?page=batches" class="m-0">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="update_batch_status" value="1">
                                                <input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
                                                <input type="hidden" name="new_status" value="<?= $batchStatus === 'COMPLETED' ? 'IN_PROGRESS' : 'COMPLETED' ?>">
                                                <button type="submit" class="btn btn-outline-primary btn-sm">
                                                    <?= $batchStatus === 'COMPLETED' ? 'Mở lại' : 'Hoàn tất' ?>
                                                </button>
                                            </form>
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

    <!-- TAB 2: Defect Catalog -->
    <div x-show="activeTab === 'catalog'" x-cloak>
        <div class="row g-3">
            <?php if (empty($defectCatalog)): ?>
                <div class="col-12">
                    <div class="alert alert-info">Chưa có dữ liệu danh mục lỗi trong bảng <code>defect_catalog</code>. Hãy chạy lại <code>setup_db</code>.</div>
                </div>
            <?php else: ?>
                <?php foreach ($defectCatalog as $dc): ?>
                    <?php
                        $sev = (string)($dc['severity_level'] ?? 'LOW');
                        $sevPill = ($sev === 'CRITICAL' || $sev === 'HIGH') ? 'status-defect' : ($sev === 'MEDIUM' ? 'status-pending' : 'status-info');
                    ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="qc-card h-100">
                            <div class="qc-card-body d-flex flex-column justify-content-between h-100">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <span class="status-pill status-neutral font-mono"><?= htmlspecialchars((string)$dc['code'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <h2 class="h6 fw-bold mt-2 mb-1"><?= htmlspecialchars((string)$dc['display_name_vi'], ENT_QUOTES, 'UTF-8') ?></h2>
                                        </div>
                                        <span class="status-pill <?= $sevPill ?> font-mono"><?= htmlspecialchars($sev, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <p class="small text-muted mb-3"><?= htmlspecialchars((string)($dc['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                                <div class="p-2 rounded-3 small" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                                    <div class="fw-semibold text-primary mb-1">Khuyến nghị xử lý:</div>
                                    <div class="text-muted"><?= htmlspecialchars((string)($dc['recommended_action'] ?? 'Kiểm tra lại công đoạn sản xuất.'), ENT_QUOTES, 'UTF-8') ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
