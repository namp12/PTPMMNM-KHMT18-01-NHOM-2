<?php
$pageTitle = 'Tổng quan QC';
ob_start();
$dailyTrend = $dailyTrend ?? [];
$operatorStats = $operatorStats ?? [];
$recentInspections = $recentInspections ?? [];
$batchSummary = $batchSummary ?? [];
$defectStats = $defectStats ?? [];
$heatmapData = $heatmapData ?? ['cols' => 8, 'rows' => 6, 'grid' => array_fill(0, 6, array_fill(0, 8, 0)), 'max_cell' => 0, 'total_boxes' => 0, 'hotspot_label' => 'Chưa có dữ liệu'];
$batchHeatmaps = $batchHeatmaps ?? ['ALL' => $heatmapData];
?>

<div x-data="{ chartMode: 'bar' }">
    <!-- Minimalist Swiss Page Header -->
    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-activity"></i>
                <span>Trung tâm điều hành chất lượng nhà máy</span>
            </div>
            <h1 class="page-title">Tổng Quan Điều Hành Chất Lượng</h1>
            <p class="page-subtitle">Theo dõi sản lượng kiểm định, tỷ lệ đạt chuẩn, lô tạm giữ và cảnh báo dây chuyền theo thời gian thực</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="status-pill status-ok px-3"><span class="qc-live-dot me-1" style="background:var(--qc-ok);"></span> Hệ thống đang hoạt động</span>
            <a href="index.php?page=inspection_create" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 px-3">
                <i class="bi bi-cloud-arrow-up-fill"></i>
                <span>Quét ảnh mới</span>
            </a>
            <a href="index.php?page=inspection_camera" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 px-3">
                <i class="bi bi-camera-video-fill"></i>
                <span>Camera Realtime</span>
            </a>
            <a href="index.php?page=export_csv" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 px-3">
                <i class="bi bi-file-earmark-spreadsheet"></i>
                <span>Xuất CSV</span>
            </a>
        </div>
    </div>

    <!-- KPI Strip (4 Uniform Cards) -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div>
                        <div class="kpi-label">Tổng mẫu đã quét</div>
                        <div class="kpi-value"><?= number_format((int)($stats['total'] ?? 0)) ?></div>
                    </div>
                    <div class="kpi-icon kpi-icon-accent">
                        <i class="bi bi-layers-half"></i>
                    </div>
                </div>
                <div class="kpi-meta">
                    <span>Toàn bộ dây chuyền</span>
                    <span class="status-pill status-accent">Trực tuyến</span>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div>
                        <div class="kpi-label">Tỷ lệ đạt chuẩn</div>
                        <div class="kpi-value" style="color: var(--qc-ok);"><?= number_format((float)($stats['pass_rate'] ?? 0), 1) ?>%</div>
                    </div>
                    <div class="kpi-icon kpi-icon-ok">
                        <i class="bi bi-check2-circle"></i>
                    </div>
                </div>
                <div class="mt-2">
                    <div class="progress" style="height: 5px; background: var(--qc-surface-subtle);">
                        <div class="progress-bar" role="progressbar"
                             style="width: <?= min(100, (float)($stats['pass_rate'] ?? 0)) ?>%; background: var(--qc-ok);"></div>
                    </div>
                    <div class="kpi-meta mt-2 pt-2">
                        <span class="font-mono"><?= (int)($stats['ok_count'] ?? 0) ?> Đạt · <?= (int)($stats['defect_count'] ?? 0) ?> Lỗi</span>
                        <span class="status-pill status-ok">Tỷ lệ đạt</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div>
                        <div class="kpi-label">Chưa chấm (Pending)</div>
                        <div class="kpi-value" style="color: var(--qc-pending);"><?= number_format((int)($stats['pending_count'] ?? 0)) ?></div>
                    </div>
                    <div class="kpi-icon kpi-icon-pending">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>
                <div class="kpi-meta">
                    <span>Hàng đợi xử lý lại</span>
                    <a href="index.php?page=inspection&status=PENDING" class="fw-semibold text-decoration-none">
                        Xử lý ngay &rarr;
                    </a>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div>
                        <div class="kpi-label">Độ trễ AI trung bình</div>
                        <div class="kpi-value" style="color: var(--qc-info);">
                            <?= ($stats['avg_latency_ms'] ?? null) !== null ? number_format((float)$stats['avg_latency_ms'], 1) . ' ms' : '--' ?>
                        </div>
                    </div>
                    <div class="kpi-icon kpi-icon-info">
                        <i class="bi bi-lightning-charge-fill"></i>
                    </div>
                </div>
                <div class="kpi-meta">
                    <span>FastAPI Inference</span>
                    <span class="status-pill status-info">YOLOv8</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Executive Quick-Action Strip -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <a href="index.php?page=inspection_batch" class="qc-action-tile">
                <span class="qc-action-tile-icon" style="background: var(--qc-accent-soft); color: var(--qc-accent);"><i class="bi bi-images"></i></span>
                <div>
                    <div class="fw-bold small">Quét Đa Ảnh / Gói .ZIP</div>
                    <div class="text-muted" style="font-size: 0.76rem;">Tải 10–200+ ảnh &amp; tự tạo lô</div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="index.php?page=batches" class="qc-action-tile">
                <span class="qc-action-tile-icon" style="background: var(--qc-ok-soft); color: var(--qc-ok);"><i class="bi bi-boxes"></i></span>
                <div>
                    <div class="fw-bold small">Quản Lý Lô &amp; Cấp CoA</div>
                    <div class="text-muted" style="font-size: 0.76rem;">Đổi tên, tách/gộp lô &amp; kiểm HOLD</div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="index.php?page=shifts" class="qc-action-tile">
                <span class="qc-action-tile-icon" style="background: var(--qc-pending-soft); color: var(--qc-pending);"><i class="bi bi-shield-lock-fill"></i></span>
                <div>
                    <div class="fw-bold small">Ca Sản Xuất &amp; Andon</div>
                    <div class="text-muted" style="font-size: 0.76rem;">Golden Sample, Khóa sổ &amp; Bàn giao ca</div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="index.php?page=ncr" class="qc-action-tile">
                <span class="qc-action-tile-icon" style="background: var(--qc-defect-soft); color: var(--qc-defect);"><i class="bi bi-clipboard2-pulse"></i></span>
                <div>
                    <div class="fw-bold small">Hồ Sơ Lỗi NCR &amp; 8D</div>
                    <div class="text-muted" style="font-size: 0.76rem;">Xử lý Rework, MRB &amp; xuất 8D B2B</div>
                </div>
            </a>
        </div>
    </div>

    <!-- Charts Row 1 -->
    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="qc-card h-100">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-bar-chart-fill text-primary"></i>
                        <span>Chất lượng theo Lô sản xuất</span>
                    </h2>
                    <span class="status-pill status-neutral font-mono">Đạt / Lỗi / Chờ kiểm</span>
                </div>
                <div class="qc-card-body">
                    <canvas id="batchQualityChart" style="max-height: 270px;"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="qc-card h-100">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-pie-chart-fill text-danger"></i>
                        <span>Phân bố các loại khuyết tật (15 lớp)</span>
                    </h2>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Chế độ biểu đồ khuyết tật">
                        <button type="button"
                                class="btn"
                                :class="chartMode === 'bar' ? 'btn-primary' : 'btn-outline-secondary'"
                                @click="chartMode = 'bar'; window.renderDefectChart('bar')">Cột</button>
                        <button type="button"
                                class="btn"
                                :class="chartMode === 'doughnut' ? 'btn-primary' : 'btn-outline-secondary'"
                                @click="chartMode = 'doughnut'; window.renderDefectChart('doughnut')">Tròn</button>
                    </div>
                </div>
                <div class="qc-card-body d-flex align-items-center justify-content-center">
                    <canvas id="defectTypeChart" style="max-height: 270px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row 2: Daily Trend + Recent Inspections -->
    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="qc-card h-100">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-graph-up-arrow text-success"></i>
                        <span>Xu hướng kiểm định (14 ngày gần nhất)</span>
                    </h2>
                    <span class="status-pill status-neutral small">Theo ngày</span>
                </div>
                <div class="qc-card-body">
                    <canvas id="dailyTrendChart" style="max-height: 255px;"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="qc-card h-100">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-clock-history text-primary"></i>
                        <span>Kiểm định gần nhất</span>
                    </h2>
                    <a href="index.php?page=inspection" class="small fw-semibold text-decoration-none">Xem tất cả &rarr;</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-modern mb-0">
                        <tbody>
                            <?php if (empty($recentInspections)): ?>
                                <tr><td class="text-center py-4 text-muted small">Chưa có bản ghi kiểm định nào.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentInspections as $ri): ?>
                                    <?php $thumbSrc = !empty($ri['result_image']) ? (string)$ri['result_image'] : (string)($ri['original_image'] ?? ''); ?>
                                    <tr>
                                        <td style="width: 64px;">
                                            <a href="index.php?page=inspection_detail&id=<?= (int)$ri['id'] ?>">
                                                <img src="<?= htmlspecialchars($thumbSrc, ENT_QUOTES, 'UTF-8') ?>" alt="Mẫu <?= htmlspecialchars((string)$ri['product_code'], ENT_QUOTES, 'UTF-8') ?>" class="qc-thumb">
                                            </a>
                                        </td>
                                        <td>
                                            <a href="index.php?page=inspection_detail&id=<?= (int)$ri['id'] ?>" class="fw-semibold text-decoration-none font-mono small d-block">
                                                <?= htmlspecialchars((string)$ri['product_code'], ENT_QUOTES, 'UTF-8') ?>
                                            </a>
                                            <span class="text-muted font-mono" style="font-size: 0.74rem;"><?= htmlspecialchars((string)($ri['batch_no'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td class="text-end">
                                            <?php if (($ri['final_status'] ?? '') === 'OK'): ?>
                                                <span class="status-pill status-ok"><i class="bi bi-check-circle-fill"></i> Đạt</span>
                                            <?php elseif (($ri['final_status'] ?? '') === 'DEFECT'): ?>
                                                <span class="status-pill status-defect"><i class="bi bi-exclamation-triangle-fill"></i> Lỗi (<?= (int)($ri['defect_count'] ?? 0) ?>)</span>
                                            <?php else: ?>
                                                <span class="status-pill status-pending"><i class="bi bi-clock"></i> Chưa chấm</span>
                                            <?php endif; ?>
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

    <!-- Row 2.5: Spatial Defect Heatmap (2D Surface Grid) + SPC Control Chart (p-Chart) -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="qc-card h-100"
                 x-data='{
                    hmBatch: "ALL",
                    hmMap: <?= json_encode($batchHeatmaps, JSON_UNESCAPED_UNICODE) ?>,
                    activeHm() {
                        return this.hmMap[this.hmBatch] || this.hmMap["ALL"];
                    },
                    hmCellStyle(cnt) {
                        const maxVal = Math.max(1, Number(this.activeHm().max_cell || 1));
                        const n = Number(cnt || 0);
                        if (n === 0) return "background: rgba(148, 163, 184, 0.06); color: inherit; font-size: 0.76rem;";
                        const ratio = n / maxVal;
                        const alpha = (0.18 + 0.78 * ratio).toFixed(2);
                        const bg = ratio >= 0.65 ? `rgba(220, 38, 38, ${alpha})` : `rgba(234, 88, 12, ${alpha})`;
                        const fg = ratio >= 0.5 ? "#ffffff" : "inherit";
                        return `background: ${bg}; color: ${fg}; font-size: 0.76rem; transition: transform .12s;`;
                    }
                 }'>
                <div class="qc-card-header flex-wrap gap-2">
                    <h2 class="qc-card-title">
                        <i class="bi bi-grid-3x3-gap-fill text-danger"></i>
                        <span>Bản đồ nhiệt vị trí khuyết tật</span>
                    </h2>
                    <div class="d-flex align-items-center gap-2">
                        <select class="form-select form-select-sm font-mono" style="width: auto; max-width: 185px;" x-model="hmBatch" aria-label="Chọn lô xem bản đồ nhiệt">
                            <option value="ALL">Toàn dây chuyền</option>
                            <?php foreach (array_keys($batchHeatmaps) as $bhKey): ?>
                                <?php if ($bhKey !== 'ALL'): ?>
                                    <option value="<?= htmlspecialchars((string)$bhKey, ENT_QUOTES, 'UTF-8') ?>">Lô: <?= htmlspecialchars((string)$bhKey, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <span class="status-pill status-defect font-mono" x-text="activeHm().total_boxes + ' vùng lỗi'"></span>
                    </div>
                </div>
                <div class="qc-card-body">
                    <div class="d-flex justify-content-between align-items-center small text-muted mb-2 font-mono">
                        <span>&larr; Mép trái băng chuyền</span>
                        <span>Điểm nóng: <strong class="text-danger" x-text="activeHm().hotspot_label"></strong></span>
                        <span>Mép phải &rarr;</span>
                    </div>
                    <div class="p-2 rounded-3 border" style="background: var(--qc-surface-subtle);">
                        <template x-for="(rowCells, rIdx) in activeHm().grid" :key="rIdx">
                            <div class="d-flex gap-1 mb-1">
                                <template x-for="(cnt, cIdx) in rowCells" :key="cIdx">
                                    <div class="flex-fill text-center rounded-2 py-2 font-mono small fw-semibold"
                                         :style="hmCellStyle(cnt)"
                                         :title="`Vùng [Hàng ${rIdx + 1}, Cột ${cIdx + 1}]: ${cnt} khuyết tật`"
                                         x-text="cnt"></div>
                                </template>
                            </div>
                        </template>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-2 small text-muted">
                        <span>Chọn từng lô để xem phân bố tọa độ (cx, cy) riêng của lô đó.</span>
                        <span class="font-mono" style="font-size: 0.72rem;">Thấp &rarr; Cao</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="qc-card h-100">
                <div class="qc-card-header flex-wrap gap-2">
                    <h2 class="qc-card-title">
                        <i class="bi bi-sliders2-vertical text-warning"></i>
                        <span>Biểu đồ Kiểm soát Chất lượng SPC (p-Chart · 3&sigma; UCL)</span>
                    </h2>
                    <span class="status-pill status-neutral font-mono">Statistical Process Control</span>
                </div>
                <div class="qc-card-body">
                    <canvas id="spcControlChart" style="max-height: 235px;"></canvas>
                    <div class="small text-muted mt-2">
                        Đường đứt nét đỏ biểu diễn giới hạn kiểm soát trên <strong>UCL = p&#772; + 3&sigma;</strong>; điểm vượt UCL cảnh báo dây chuyền mất ổn định thống kê.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Row 3: Batch Performance + Operator Activity -->
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="qc-card h-100">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-boxes text-primary"></i>
                        <span>Hiệu suất theo Lô sản xuất</span>
                    </h2>
                    <a href="index.php?page=batches" class="btn btn-sm btn-outline-secondary">Quản lý Lô &rarr;</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-modern mb-0">
                        <thead>
                            <tr>
                                <th>Mã Lô</th>
                                <th>Vật liệu / Dây chuyền</th>
                                <th class="text-center">Đã quét</th>
                                <th class="text-center">Đạt / Lỗi</th>
                                <th class="text-end">Tỷ lệ Đạt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($batchSummary)): ?>
                                <tr><td colspan="5" class="text-center py-4 text-muted">Chưa có dữ liệu lô sản xuất.</td></tr>
                            <?php else: ?>
                                <?php foreach ($batchSummary as $b): ?>
                                    <?php $pct = (float)($b['pass_rate_pct'] ?? 0); ?>
                                    <tr>
                                        <td class="fw-semibold font-mono small">
                                            <a href="index.php?page=inspection&keyword=<?= urlencode((string)$b['batch_no']) ?>" class="text-decoration-none">
                                                <?= htmlspecialchars((string)$b['batch_no'], ENT_QUOTES, 'UTF-8') ?>
                                            </a>
                                        </td>
                                        <td class="small">
                                            <div class="fw-medium"><?= htmlspecialchars((string)($b['material_type'] ?? 'Chưa khai báo'), ENT_QUOTES, 'UTF-8') ?></div>
                                            <span class="text-muted"><?= htmlspecialchars((string)($b['production_line'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td class="text-center font-mono fw-semibold"><?= (int)($b['total_inspected'] ?? 0) ?></td>
                                        <td class="text-center font-mono small">
                                            <span style="color: var(--qc-ok);" class="fw-semibold"><?= (int)($b['ok_count'] ?? 0) ?></span>
                                            <span class="text-muted">/</span>
                                            <span style="color: var(--qc-defect);" class="fw-semibold"><?= (int)($b['defect_count'] ?? 0) ?></span>
                                        </td>
                                        <td class="text-end">
                                            <span class="status-pill font-mono <?= $pct >= 80 ? 'status-ok' : ($pct >= 50 ? 'status-pending' : 'status-defect') ?>">
                                                <?= number_format($pct, 1) ?>%
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="qc-card h-100">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-people-fill text-primary"></i>
                        <span>Hoạt động nhân viên QC</span>
                    </h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-modern mb-0">
                        <thead>
                            <tr>
                                <th>Nhân viên</th>
                                <th>Vai trò</th>
                                <th class="text-center">Đã tải</th>
                                <th class="text-center">Sửa nhãn</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($operatorStats)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted small">Chưa có dữ liệu.</td></tr>
                            <?php else: ?>
                                <?php foreach ($operatorStats as $op): ?>
                                    <tr>
                                        <td class="small fw-semibold"><?= htmlspecialchars((string)($op['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="status-pill status-neutral font-mono"><?= htmlspecialchars((string)($op['role'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td class="text-center font-mono fw-bold text-primary"><?= (int)($op['uploaded_count'] ?? 0) ?></td>
                                        <td class="text-center font-mono fw-semibold" style="color: var(--qc-pending);"><?= (int)($op['override_count'] ?? 0) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const batchData = <?= json_encode($batchSummary, JSON_UNESCAPED_UNICODE) ?>;
    const defectData = <?= json_encode($defectStats, JSON_UNESCAPED_UNICODE) ?>;
    const trendData = <?= json_encode($dailyTrend, JSON_UNESCAPED_UNICODE) ?>;
    const defectMapVi = <?= json_encode(\App\Services\DefectTranslator::getSimpleMap(), JSON_UNESCAPED_UNICODE) ?>;
    const toDefectVi = (code, fallback) => {
        if (fallback && fallback !== code) return fallback;
        const k = String(code || '').toLowerCase();
        return defectMapVi[k] || defectMapVi[k.replace(/-/g, '_')] || fallback || code || 'Khuyết tật';
    };

    const getPalette = () => {
        const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        return {
            text: isDark ? '#94a3b8' : '#475569',
            grid: isDark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.22)'
        };
    };

    Chart.defaults.font.family = '"Be Vietnam Pro", "Segoe UI", system-ui, sans-serif';
    Chart.defaults.color = getPalette().text;

    let batchChart = null;
    let defectChart = null;
    let trendChart = null;
    let spcChart = null;

    const renderBatchChart = () => {
        const ctx = document.getElementById('batchQualityChart');
        if (!ctx) return;
        if (batchChart) batchChart.destroy();
        const pal = getPalette();
        batchChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: batchData.map(b => b.batch_no),
                datasets: [
                    { label: 'Đạt chuẩn', data: batchData.map(b => Number(b.ok_count)), backgroundColor: '#059669', borderRadius: 5 },
                    { label: 'Có lỗi', data: batchData.map(b => Number(b.defect_count)), backgroundColor: '#dc2626', borderRadius: 5 },
                    { label: 'Chờ kiểm', data: batchData.map(b => Number(b.pending_count)), backgroundColor: '#d97706', borderRadius: 5 }
                ]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom', labels: { color: pal.text, boxWidth: 12, usePointStyle: true } } },
                scales: {
                    x: { stacked: true, ticks: { color: pal.text }, grid: { display: false } },
                    y: { stacked: true, beginAtZero: true, ticks: { precision: 0, color: pal.text }, grid: { color: pal.grid } }
                }
            }
        });
    };

    window.renderDefectChart = (mode) => {
        const ctx = document.getElementById('defectTypeChart');
        if (!ctx) return;
        if (defectChart) defectChart.destroy();
        const pal = getPalette();
        const labels = defectData.length ? defectData.map(d => toDefectVi(d.defect_code, d.display_name_vi)) : ['Chưa có dữ liệu'];
        const counts = defectData.length ? defectData.map(d => Number(d.occurrence_count)) : [0];
        const colors = ['#dc2626', '#ea580c', '#d97706', '#0284c7', '#4f46e5', '#059669'];

        defectChart = new Chart(ctx, {
            type: mode,
            data: {
                labels: labels,
                datasets: [{ label: 'Số lần xuất hiện', data: counts, backgroundColor: colors, borderRadius: mode === 'bar' ? 5 : 0, borderWidth: 0 }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: mode === 'doughnut', position: 'bottom', labels: { color: pal.text, boxWidth: 12, usePointStyle: true } } },
                scales: mode === 'bar'
                    ? { x: { ticks: { color: pal.text }, grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0, color: pal.text }, grid: { color: pal.grid } } }
                    : {}
            }
        });
    };

    const renderTrendChart = () => {
        const ctx = document.getElementById('dailyTrendChart');
        if (!ctx) return;
        if (trendChart) trendChart.destroy();
        const pal = getPalette();
        trendChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: trendData.length ? trendData.map(r => r.inspection_date) : ['Chưa có dữ liệu'],
                datasets: [
                    {
                        label: 'Đạt chuẩn (OK)',
                        data: trendData.length ? trendData.map(r => Number(r.passed_count)) : [0],
                        borderColor: '#059669',
                        backgroundColor: 'rgba(5, 150, 105, 0.12)',
                        fill: true,
                        tension: 0.35,
                        pointRadius: 3.5
                    },
                    {
                        label: 'Có lỗi (DEFECT)',
                        data: trendData.length ? trendData.map(r => Number(r.failed_count)) : [0],
                        borderColor: '#dc2626',
                        backgroundColor: 'rgba(220, 38, 38, 0.10)',
                        fill: true,
                        tension: 0.35,
                        pointRadius: 3.5
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom', labels: { color: pal.text, boxWidth: 12, usePointStyle: true } } },
                scales: {
                    x: { ticks: { color: pal.text }, grid: { display: false } },
                    y: { beginAtZero: true, ticks: { precision: 0, color: pal.text }, grid: { color: pal.grid } }
                }
            }
        });
    };

    const renderSpcChart = () => {
        const ctx = document.getElementById('spcControlChart');
        if (!ctx) return;
        if (spcChart) spcChart.destroy();
        const pal = getPalette();

        const validDays = trendData.filter(r => Number(r.total_scanned) > 0);
        const labels = validDays.length ? validDays.map(r => r.inspection_date) : ['Chưa có dữ liệu'];
        const totalFailed = validDays.reduce((s, r) => s + Number(r.failed_count || 0), 0);
        const totalScanned = validDays.reduce((s, r) => s + Number(r.total_scanned || 0), 0);
        const pBar = totalScanned > 0 ? (totalFailed / totalScanned) : 0;

        const pSeries = validDays.length
            ? validDays.map(r => +((Number(r.failed_count || 0) / Math.max(1, Number(r.total_scanned))) * 100).toFixed(2))
            : [0];
        const clSeries = validDays.length ? validDays.map(() => +(pBar * 100).toFixed(2)) : [0];
        const uclSeries = validDays.length
            ? validDays.map(r => {
                const n = Math.max(1, Number(r.total_scanned));
                const sigma = Math.sqrt((pBar * (1 - pBar)) / n);
                return +(Math.min(100, (pBar + 3 * sigma) * 100)).toFixed(2);
            })
            : [0];

        spcChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Tỷ lệ lỗi p (%)',
                        data: pSeries,
                        borderColor: '#0284c7',
                        backgroundColor: 'rgba(2, 132, 199, 0.12)',
                        fill: false,
                        tension: 0.25,
                        pointRadius: 4,
                        pointBackgroundColor: pSeries.map((v, i) => (v > uclSeries[i] && uclSeries[i] > 0) ? '#dc2626' : '#0284c7')
                    },
                    {
                        label: 'Trung tâm CL (p̄)',
                        data: clSeries,
                        borderColor: '#059669',
                        borderDash: [4, 4],
                        borderWidth: 1.5,
                        pointRadius: 0,
                        fill: false
                    },
                    {
                        label: 'Ngưỡng cảnh báo UCL (3σ)',
                        data: uclSeries,
                        borderColor: '#dc2626',
                        borderDash: [6, 4],
                        borderWidth: 1.8,
                        pointRadius: 0,
                        fill: false
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom', labels: { color: pal.text, boxWidth: 12, usePointStyle: true } } },
                scales: {
                    x: { ticks: { color: pal.text }, grid: { display: false } },
                    y: { beginAtZero: true, ticks: { color: pal.text, callback: v => v + '%' }, grid: { color: pal.grid } }
                }
            }
        });
    };

    let currentDefectMode = 'bar';
    const origRenderDefect = window.renderDefectChart;
    window.renderDefectChart = (mode) => {
        currentDefectMode = mode;
        origRenderDefect(mode);
    };

    renderBatchChart();
    window.renderDefectChart('bar');
    renderTrendChart();
    renderSpcChart();

    window.addEventListener('qc-theme-changed', () => {
        Chart.defaults.color = getPalette().text;
        renderBatchChart();
        window.renderDefectChart(currentDefectMode);
        renderTrendChart();
        renderSpcChart();
    });
});
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
