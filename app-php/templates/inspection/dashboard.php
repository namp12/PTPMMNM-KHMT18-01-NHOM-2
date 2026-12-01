<?php
$pageTitle = "Dashboard Thống Kê QC - Surface Defect Detection";
ob_start();
$dailyTrend = $dailyTrend ?? [];
$operatorStats = $operatorStats ?? [];
$recentInspections = $recentInspections ?? [];
?>

<div x-data="{ chartMode: 'bar' }" class="pb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-bar-chart-line-fill text-primary me-2"></i>Dashboard Chất Lượng Bề Mặt</h4>
            <p class="text-muted small mb-0">Tổng hợp số liệu thời gian thực từ MySQL (Views &amp; Stored Procedures)</p>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=inspection_create" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i> Quét ảnh mới
            </a>
            <a href="index.php?page=inspection_batch" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-images me-1"></i> Quét hàng loạt
            </a>
            <a href="index.php?page=export_csv" class="btn btn-outline-success btn-sm">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Xuất CSV
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card shadow-sm border-0 border-start border-primary border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold">TỔNG SẢN PHẨM ĐÃ QUÉT</div>
                    <div class="d-flex justify-content-between align-items-end mt-2">
                        <h2 class="fw-bold mb-0"><?= number_format($stats['total']) ?></h2>
                        <span class="badge bg-primary-subtle text-primary">Tất cả lô</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card shadow-sm border-0 border-start border-success border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold">TỶ LỆ ĐẠT CHUẨN (PASS RATE)</div>
                    <div class="d-flex justify-content-between align-items-end mt-2">
                        <h2 class="fw-bold mb-0 text-success"><?= number_format($stats['pass_rate'] ?? 0, 1) ?>%</h2>
                        <span class="small text-muted"><?= $stats['ok_count'] ?> Đạt / <?= $stats['defect_count'] ?> Lỗi</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card shadow-sm border-0 border-start border-warning border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold">CHƯA CHẤM (PENDING)</div>
                    <div class="d-flex justify-content-between align-items-end mt-2">
                        <h2 class="fw-bold mb-0 text-warning-emphasis"><?= number_format($stats['pending_count']) ?></h2>
                        <a href="index.php?page=inspection&status=PENDING" class="small text-decoration-none">Xem &amp; Thử lại &rarr;</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card shadow-sm border-0 border-start border-info border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold">ĐỘ TRỄ AI TRUNG BÌNH</div>
                    <div class="d-flex justify-content-between align-items-end mt-2">
                        <h2 class="fw-bold mb-0 text-info-emphasis">
                            <?= $stats['avg_latency_ms'] !== null ? number_format($stats['avg_latency_ms'], 1) . ' ms' : '--' ?>
                        </h2>
                        <span class="badge bg-info-subtle text-info-emphasis">FastAPI</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row 1: Batch Quality + Defect Distribution -->
    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><i class="bi bi-boxes text-primary me-1"></i> Chất lượng theo Lô sản xuất</span>
                    <span class="small text-muted">Đạt vs Lỗi vs Chưa chấm</span>
                </div>
                <div class="card-body">
                    <canvas id="batchQualityChart" style="max-height: 280px;"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><i class="bi bi-pie-chart-fill text-danger me-1"></i> Phân bố 6 loại khuyết tật</span>
                    <div class="btn-group btn-group-sm" role="group">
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
                <div class="card-body d-flex align-items-center justify-content-center">
                    <canvas id="defectTypeChart" style="max-height: 280px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row 2: Daily Trend Line Chart + Operator Performance -->
    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><i class="bi bi-graph-up text-success me-1"></i> Xu hướng kiểm định theo ngày (14 ngày gần nhất)</span>
                    <span class="small text-muted"><code>sp_get_daily_qc_report</code></span>
                </div>
                <div class="card-body">
                    <canvas id="dailyTrendChart" style="max-height: 260px;"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-people-fill text-primary me-1"></i> Hoạt động nhân viên QC
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase text-muted">
                            <tr>
                                <th>Nhân viên</th>
                                <th>Vai trò</th>
                                <th class="text-center">Đã tải</th>
                                <th class="text-center">Sửa nhãn</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($operatorStats)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted small">Chưa có dữ liệu thống kê nhân viên.</td></tr>
                            <?php else: ?>
                                <?php foreach ($operatorStats as $op): ?>
                                    <tr>
                                        <td class="small fw-semibold"><?= htmlspecialchars($op['full_name']) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($op['role']) ?></span></td>
                                        <td class="text-center fw-bold text-primary"><?= (int)$op['uploaded_count'] ?></td>
                                        <td class="text-center text-warning-emphasis fw-semibold"><?= (int)$op['override_count'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Batch Summary Table -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center">
            <span><i class="bi bi-table text-secondary me-1"></i> Chi tiết hiệu suất theo Lô sản xuất</span>
            <a href="index.php?page=batches" class="btn btn-sm btn-outline-primary">Quản lý Lô &amp; Ngưỡng lỗi &rarr;</a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase text-muted">
                    <tr>
                        <th>Mã Lô</th>
                        <th>Vật liệu / Dây chuyền</th>
                        <th class="text-center">Đã quét</th>
                        <th class="text-center">Đạt (OK)</th>
                        <th class="text-center">Lỗi (DEFECT)</th>
                        <th class="text-center">Chưa chấm</th>
                        <th class="text-end">Tỷ lệ Đạt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($batchSummary)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">Chưa có dữ liệu lô sản xuất.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($batchSummary as $b): ?>
                            <tr>
                                <td class="fw-bold">
                                    <a href="index.php?page=inspection&keyword=<?= urlencode($b['batch_no']) ?>" class="text-decoration-none">
                                        <?= htmlspecialchars($b['batch_no']) ?>
                                    </a>
                                </td>
                                <td class="small">
                                    <div><?= htmlspecialchars($b['material_type'] ?? 'Chưa khai báo') ?></div>
                                    <span class="text-muted"><?= htmlspecialchars($b['production_line'] ?? '--') ?></span>
                                </td>
                                <td class="text-center fw-semibold"><?= (int)$b['total_inspected'] ?></td>
                                <td class="text-center text-success fw-semibold"><?= (int)$b['ok_count'] ?></td>
                                <td class="text-center text-danger fw-semibold"><?= (int)$b['defect_count'] ?></td>
                                <td class="text-center text-warning-emphasis"><?= (int)$b['pending_count'] ?></td>
                                <td class="text-end">
                                    <?php $pct = (float)($b['pass_rate_pct'] ?? 0); ?>
                                    <span class="badge <?= $pct >= 80 ? 'bg-success-subtle text-success' : ($pct >= 50 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger') ?>">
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

<script>
document.addEventListener('DOMContentLoaded', () => {
    const batchData = <?= json_encode($batchSummary, JSON_UNESCAPED_UNICODE) ?>;
    const defectData = <?= json_encode($defectStats, JSON_UNESCAPED_UNICODE) ?>;
    const trendData = <?= json_encode($dailyTrend, JSON_UNESCAPED_UNICODE) ?>;

    // 1. Batch Quality Stacked Bar Chart
    const batchCtx = document.getElementById('batchQualityChart');
    if (batchCtx) {
        new Chart(batchCtx, {
            type: 'bar',
            data: {
                labels: batchData.map(b => b.batch_no),
                datasets: [
                    { label: 'Đạt (OK)', data: batchData.map(b => Number(b.ok_count)), backgroundColor: '#10b981', borderRadius: 4 },
                    { label: 'Lỗi (DEFECT)', data: batchData.map(b => Number(b.defect_count)), backgroundColor: '#ef4444', borderRadius: 4 },
                    { label: 'Chưa chấm', data: batchData.map(b => Number(b.pending_count)), backgroundColor: '#f59e0b', borderRadius: 4 }
                ]
            },
            options: {
                responsive: true,
                scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    }

    // 2. Defect Type Chart (Bar / Doughnut switcher via Alpine.js)
    let defectChartInstance = null;
    window.renderDefectChart = (mode) => {
        const ctx = document.getElementById('defectTypeChart');
        if (!ctx) return;
        if (defectChartInstance) defectChartInstance.destroy();

        const labels = defectData.length ? defectData.map(d => d.display_name_vi || d.defect_code) : ['Chưa có dữ liệu'];
        const counts = defectData.length ? defectData.map(d => Number(d.occurrence_count)) : [0];
        const colors = ['#ef4444', '#f97316', '#f59e0b', '#06b6d4', '#8b5cf6', '#10b981'];

        defectChartInstance = new Chart(ctx, {
            type: mode,
            data: {
                labels: labels,
                datasets: [{ label: 'Số lần xuất hiện', data: counts, backgroundColor: colors, borderWidth: 1 }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: mode === 'doughnut', position: 'bottom' } },
                scales: mode === 'bar' ? { y: { beginAtZero: true, ticks: { precision: 0 } } } : {}
            }
        });
    };
    window.renderDefectChart('bar');

    // 3. Daily Trend Line Chart
    const trendCtx = document.getElementById('dailyTrendChart');
    if (trendCtx) {
        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: trendData.length ? trendData.map(r => r.inspection_date) : ['Chưa có dữ liệu'],
                datasets: [
                    {
                        label: 'Đạt chuẩn (OK)',
                        data: trendData.length ? trendData.map(r => Number(r.passed_count)) : [0],
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.15)',
                        fill: true,
                        tension: 0.35
                    },
                    {
                        label: 'Có lỗi (DEFECT)',
                        data: trendData.length ? trendData.map(r => Number(r.failed_count)) : [0],
                        borderColor: '#ef4444',
                        backgroundColor: 'rgba(239, 68, 68, 0.12)',
                        fill: true,
                        tension: 0.35
                    }
                ]
            },
            options: {
                responsive: true,
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    }
});
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
