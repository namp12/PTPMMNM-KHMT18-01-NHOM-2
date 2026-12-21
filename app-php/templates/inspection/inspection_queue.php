<?php
$pageTitle = 'Lịch sử kiểm định';
ob_start();
$inspections = $inspections ?? [];
$status = (string)($status ?? '');
$keyword = (string)($keyword ?? '');
$page = (int)($page ?? 1);
$totalItems = (int)($totalItems ?? 0);
$totalPages = (int)($totalPages ?? 1);
?>

<div x-data="{
        previewOpen: false,
        previewCode: '',
        previewStatus: '',
        previewOrig: '',
        previewRes: '',
        previewId: 0,
        openPreview(item) {
            this.previewId = item.id;
            this.previewCode = item.product_code;
            this.previewStatus = item.final_status;
            this.previewOrig = item.original_image;
            this.previewRes = item.result_image || '';
            this.previewOpen = true;
            this.$nextTick(() => {
                if (this.$refs.closeModalBtn) this.$refs.closeModalBtn.focus();
            });
        }
     }"
     @keydown.escape.window="previewOpen = false">

    <!-- Page Header -->
    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-card-checklist"></i>
                <span>Hồ sơ kiểm định chất lượng</span>
            </div>
            <h1 class="page-title">Danh sách Sản phẩm đã Quét</h1>
            <p class="page-subtitle">Tra cứu kết quả AI, xem nhanh ảnh khoanh vùng, thử lại bản ghi lỗi hoặc xuất dữ liệu CSV</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ((int)($stats['pending_count'] ?? 0) > 0): ?>
                <form method="POST" action="index.php?page=inspection_bulk_retry" class="m-0">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="retest_mode" value="pending">
                    <button type="submit" class="btn btn-warning btn-sm d-inline-flex align-items-center gap-1 px-3 fw-semibold" title="Chạy lại AI cho tối đa 10 bản ghi chưa chấm">
                        <i class="bi bi-arrow-clockwise"></i>
                        <span>Thử lại Pending (<?= (int)$stats['pending_count'] ?>)</span>
                    </button>
                </form>
            <?php endif; ?>
            <?php if (!empty($inspections)): ?>
                <form method="POST" action="index.php?page=inspection_bulk_retry" class="m-0">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="retest_mode" value="recent">
                    <input type="hidden" name="filter_status" value="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="filter_keyword" value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1 px-3 fw-semibold" title="Chạy test lại AI trên tối đa 10 mẫu đang hiển thị">
                        <i class="bi bi-arrow-repeat"></i>
                        <span>Test lại loạt mẫu</span>
                    </button>
                </form>
            <?php endif; ?>
            <a href="index.php?page=inspection_create" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 px-3">
                <i class="bi bi-plus-lg"></i>
                <span>Quét ảnh mới</span>
            </a>
            <a href="index.php?page=inspection_batch" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 px-3">
                <i class="bi bi-images"></i>
                <span>Hàng loạt</span>
            </a>
            <a href="index.php?page=inspection_camera" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 px-3">
                <i class="bi bi-camera-video-fill"></i>
                <span>Camera</span>
            </a>
            <a href="index.php?page=export_csv<?= $status !== '' ? '&status=' . urlencode($status) : '' ?><?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>"
               class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 px-3">
                <i class="bi bi-download"></i>
                <span>Xuất CSV</span>
            </a>
        </div>
    </div>

    <!-- KPI Strip -->
    <?php if (isset($_GET['retested'])): ?>
        <?php $rtCnt = (int)$_GET['retested']; ?>
        <div class="alert <?= $rtCnt > 0 ? 'alert-success' : 'alert-warning' ?> alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
            <i class="bi <?= $rtCnt > 0 ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
            <div>
                <?php if ($rtCnt > 0): ?>
                    Đã chạy test lại AI thành công <strong><?= $rtCnt ?></strong> mẫu<?= !empty($_GET['retest_code']) ? (' (<code>' . htmlspecialchars((string)$_GET['retest_code'], ENT_QUOTES, 'UTF-8') . '</code>)') : '' ?>!
                <?php else: ?>
                    Không thể chạy test lại mẫu<?= !empty($_GET['warning']) ? (': ' . htmlspecialchars((string)$_GET['warning'], ENT_QUOTES, 'UTF-8')) : '.' ?>
                <?php endif; ?>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div>
                        <div class="kpi-label">Tổng đã quét</div>
                        <div class="kpi-value"><?= number_format((int)($stats['total'] ?? 0)) ?></div>
                    </div>
                    <div class="kpi-icon kpi-icon-accent"><i class="bi bi-camera-fill"></i></div>
                </div>
                <div class="kpi-meta">
                    <span>Tỷ lệ đạt</span>
                    <span class="font-mono fw-semibold"><?= number_format((float)($stats['pass_rate'] ?? 0), 1) ?>%</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div>
                        <div class="kpi-label">Đạt chuẩn (OK)</div>
                        <div class="kpi-value" style="color: var(--qc-ok);"><?= number_format((int)($stats['ok_count'] ?? 0)) ?></div>
                    </div>
                    <div class="kpi-icon kpi-icon-ok"><i class="bi bi-check-circle-fill"></i></div>
                </div>
                <div class="kpi-meta">
                    <span>Trạng thái</span>
                    <span class="status-pill status-ok">Pass</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div>
                        <div class="kpi-label">Phát hiện lỗi</div>
                        <div class="kpi-value" style="color: var(--qc-defect);"><?= number_format((int)($stats['defect_count'] ?? 0)) ?></div>
                    </div>
                    <div class="kpi-icon kpi-icon-defect"><i class="bi bi-exclamation-octagon-fill"></i></div>
                </div>
                <div class="kpi-meta">
                    <span>Cần kiểm tra</span>
                    <span class="status-pill status-defect">Defect</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div>
                        <div class="kpi-label">Chưa chấm</div>
                        <div class="kpi-value" style="color: var(--qc-pending);"><?= number_format((int)($stats['pending_count'] ?? 0)) ?></div>
                    </div>
                    <div class="kpi-icon kpi-icon-pending"><i class="bi bi-hourglass-split"></i></div>
                </div>
                <div class="kpi-meta">
                    <span>Chờ AI xử lý</span>
                    <span class="status-pill status-pending">Pending</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <div class="qc-card mb-4">
        <div class="qc-card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                <div class="qc-filter-pills">
                    <a href="index.php?page=inspection<?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>"
                       class="qc-filter-pill <?= $status === '' ? 'active' : '' ?>">
                        Tất cả (<?= (int)($stats['total'] ?? 0) ?>)
                    </a>
                    <a href="index.php?page=inspection&status=OK<?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>"
                       class="qc-filter-pill <?= $status === 'OK' ? 'active' : '' ?>">
                        Đạt (<?= (int)($stats['ok_count'] ?? 0) ?>)
                    </a>
                    <a href="index.php?page=inspection&status=DEFECT<?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>"
                       class="qc-filter-pill <?= $status === 'DEFECT' ? 'active' : '' ?>">
                        Có lỗi (<?= (int)($stats['defect_count'] ?? 0) ?>)
                    </a>
                    <a href="index.php?page=inspection&status=PENDING<?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>"
                       class="qc-filter-pill <?= $status === 'PENDING' ? 'active' : '' ?>">
                        Chưa chấm (<?= (int)($stats['pending_count'] ?? 0) ?>)
                    </a>
                    <a href="index.php?page=inspection&status=UNCERTAIN<?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>"
                       class="qc-filter-pill <?= $status === 'UNCERTAIN' ? 'active' : '' ?>"
                       title="Các dự đoán AI có confidence < 0.65 chưa được QC duyệt thủ công">
                        <i class="bi bi-bullseye me-1"></i>Cần duyệt AI (<?= (int)($stats['uncertain_count'] ?? 0) ?>)
                    </a>
                </div>
                <span class="font-mono small text-muted">Hiển thị <?= count($inspections) ?> / <?= $totalItems ?> bản ghi</span>
            </div>

            <form method="GET" action="index.php" class="row g-2 align-items-center">
                <input type="hidden" name="page" value="inspection">
                <?php if ($status !== ''): ?>
                    <input type="hidden" name="status" value="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>

                <div class="col-md-9">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-transparent"><i class="bi bi-search text-muted"></i></span>
                        <input type="text"
                               name="keyword"
                               class="form-control"
                               placeholder="Tìm theo mã sản phẩm, mã lô sản xuất hoặc ghi chú QC..."
                               value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">
                        <i class="bi bi-funnel me-1"></i>Lọc dữ liệu
                    </button>
                    <?php if ($keyword !== '' || $status !== ''): ?>
                        <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm">Xóa lọc</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Data Table -->
    <div class="qc-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-modern mb-0">
                <thead>
                    <tr>
                        <th style="width: 68px;">ID</th>
                        <th style="width: 78px;">Ảnh</th>
                        <th>Sản phẩm &amp; Lô</th>
                        <th>AI Dự báo</th>
                        <th>Kết luận QC</th>
                        <th>Khuyết tật</th>
                        <th>Tin cậy</th>
                        <th>Thời gian</th>
                        <th class="text-end" style="width: 215px;">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($inspections)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
                                Không tìm thấy dữ liệu kiểm định nào phù hợp.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($inspections as $item): ?>
                            <?php
                                $thumbPath = !empty($item['result_image']) ? (string)$item['result_image'] : (string)($item['original_image'] ?? '');
                                $previewPayload = htmlspecialchars((string)json_encode([
                                    'id'             => (int)$item['id'],
                                    'product_code'   => (string)($item['product_code'] ?? ''),
                                    'final_status'   => (string)($item['final_status'] ?? 'PENDING'),
                                    'original_image' => (string)($item['original_image'] ?? ''),
                                    'result_image'   => (string)($item['result_image'] ?? ''),
                                ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            ?>
                            <tr>
                                <td class="font-mono text-muted small">#<?= (int)$item['id'] ?></td>
                                <td>
                                    <button type="button"
                                            class="btn p-0 border-0 bg-transparent"
                                            title="Xem nhanh ảnh"
                                            aria-label="Xem nhanh ảnh mẫu <?= htmlspecialchars((string)($item['product_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            @click="openPreview(<?= $previewPayload ?>)">
                                        <img src="<?= htmlspecialchars($thumbPath, ENT_QUOTES, 'UTF-8') ?>" alt="Ảnh bề mặt" class="qc-thumb">
                                    </button>
                                </td>
                                <td>
                                    <a href="index.php?page=inspection_detail&id=<?= (int)$item['id'] ?>" class="fw-semibold text-decoration-none font-mono d-block">
                                        <?= htmlspecialchars((string)($item['product_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    </a>
                                    <span class="small text-muted font-mono">Lô: <?= htmlspecialchars((string)($item['batch_no'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <?php if (($item['ai_status'] ?? '') === 'OK'): ?>
                                        <span class="status-pill status-ok">OK</span>
                                    <?php elseif (($item['ai_status'] ?? '') === 'DEFECT'): ?>
                                        <span class="status-pill status-defect">DEFECT</span>
                                    <?php else: ?>
                                        <span class="status-pill status-pending">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($item['final_status'] ?? '') === 'OK'): ?>
                                        <span class="status-pill status-ok"><i class="bi bi-check-circle-fill"></i> Đạt chuẩn</span>
                                    <?php elseif (($item['final_status'] ?? '') === 'DEFECT'): ?>
                                        <span class="status-pill status-defect"><i class="bi bi-x-circle-fill"></i> Không đạt</span>
                                    <?php else: ?>
                                        <span class="status-pill status-pending"><i class="bi bi-clock"></i> Chưa chấm</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="font-mono fw-semibold" style="color: <?= ((int)($item['defect_count'] ?? 0) > 0) ? 'var(--qc-defect)' : 'var(--qc-ok)' ?>;">
                                        <?= (int)($item['defect_count'] ?? 0) ?> lỗi
                                    </span>
                                    <?php
                                        $itemDefects = !empty($item['defect_details']) ? json_decode((string)$item['defect_details'], true) : [];
                                        if (is_array($itemDefects) && !empty($itemDefects)):
                                            $itemViNames = [];
                                            foreach ($itemDefects as $idf) {
                                                $itemViNames[] = !empty($idf['defect_type_vi'])
                                                    ? (string)$idf['defect_type_vi']
                                                    : \App\Services\DefectTranslator::toVietnamese((string)($idf['defect_type'] ?? ''));
                                            }
                                            $itemViNames = array_values(array_unique(array_filter($itemViNames)));
                                    ?>
                                        <div class="small text-muted text-truncate" style="max-width: 190px;" title="<?= htmlspecialchars(implode(', ', $itemViNames), ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars(implode(', ', $itemViNames), ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="font-mono small">
                                    <?= ($item['confidence_score'] ?? null) !== null ? number_format((float)$item['confidence_score'] * 100, 1) . '%' : '--' ?>
                                </td>
                                <td class="small text-muted font-mono">
                                    <?= !empty($item['created_at']) ? date('d/m/Y H:i', strtotime((string)$item['created_at'])) : '--' ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <form method="POST" action="index.php?page=inspection_retry" class="m-0">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                            <input type="hidden" name="return_to" value="queue">
                                            <input type="hidden" name="filter_status" value="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="filter_keyword" value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit"
                                                    class="btn <?= (($item['ai_status'] ?? '') === 'PENDING' || ($item['ai_status'] ?? '') === 'ERROR') ? 'btn-warning' : 'btn-outline-info' ?> btn-sm"
                                                    title="Chạy test lại AI trên ảnh gốc">
                                                <i class="bi bi-arrow-repeat"></i> Test lại
                                            </button>
                                        </form>
                                        <button type="button"
                                                class="btn btn-outline-secondary btn-sm"
                                                title="Xem nhanh ảnh"
                                                aria-label="Xem nhanh ảnh"
                                                @click="openPreview(<?= $previewPayload ?>)">
                                            <i class="bi bi-zoom-in"></i>
                                        </button>
                                        <a href="index.php?page=inspection_detail&id=<?= (int)$item['id'] ?>" class="btn btn-outline-primary btn-sm">
                                            Chi tiết
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="qc-card-header border-top border-bottom-0">
                <span class="small text-muted font-mono">Trang <?= $page ?> / <?= $totalPages ?> · Tổng <?= $totalItems ?> bản ghi</span>
                <nav aria-label="Phân trang danh sách kiểm định">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="index.php?page=inspection&p=<?= $page - 1 ?><?= $status !== '' ? '&status=' . urlencode($status) : '' ?><?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>">Trước</a>
                        </li>
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <li class="page-item <?= ($page === $i) ? 'active' : '' ?>">
                                <a class="page-link" href="index.php?page=inspection&p=<?= $i ?><?= $status !== '' ? '&status=' . urlencode($status) : '' ?><?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                            <a class="page-link" href="index.php?page=inspection&p=<?= $page + 1 ?><?= $status !== '' ? '&status=' . urlencode($status) : '' ?><?= $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' ?>">Sau</a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>

    <!-- Accessible Quick Image Preview Modal -->
    <template x-if="previewOpen">
        <div role="dialog"
             aria-modal="true"
             aria-labelledby="quickPreviewTitle"
             class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center p-3"
             style="background: rgba(9, 13, 22, 0.78); backdrop-filter: blur(4px); z-index: 1055;"
             @click.self="previewOpen = false">
            <div class="qc-card shadow-lg w-100" style="max-width: 920px;">
                <div class="qc-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <h2 id="quickPreviewTitle" class="qc-card-title mb-0">
                            <span>Xem nhanh:</span>
                            <span class="font-mono text-primary" x-text="previewCode"></span>
                        </h2>
                        <span class="status-pill font-mono"
                              :class="previewStatus === 'OK' ? 'status-ok' : (previewStatus === 'DEFECT' ? 'status-defect' : 'status-pending')"
                              x-text="previewStatus"></span>
                    </div>
                    <button type="button"
                            x-ref="closeModalBtn"
                            class="btn-close"
                            aria-label="Đóng xem nhanh"
                            @click="previewOpen = false"></button>
                </div>
                <div class="qc-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="small fw-semibold text-muted mb-2 font-mono">ẢNH GỐC</div>
                            <div class="studio-img-wrap">
                                <img :src="previewOrig" alt="Ảnh bề mặt gốc">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="small fw-semibold text-muted mb-2 font-mono">ẢNH KHOANH VÙNG AI</div>
                            <div class="studio-img-wrap d-flex align-items-center justify-content-center" style="min-height: 220px;">
                                <template x-if="previewRes">
                                    <img :src="previewRes" alt="Ảnh AI khoanh vùng">
                                </template>
                                <template x-if="!previewRes">
                                    <span class="text-white-50 small p-4">Chưa có ảnh khoanh lỗi AI</span>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="qc-card-header border-top border-bottom-0 justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="previewOpen = false">Đóng (Esc)</button>
                    <form method="POST" action="index.php?page=inspection_retry" class="m-0">
                        <?= \App\Services\SecurityHelper::csrfField() ?>
                        <input type="hidden" name="id" :value="previewId">
                        <button type="submit" class="btn btn-outline-info btn-sm">
                            <i class="bi bi-arrow-repeat me-1"></i>Chạy test lại AI
                        </button>
                    </form>
                    <a :href="'index.php?page=inspection_detail&id=' + previewId" class="btn btn-primary btn-sm px-3">
                        Mở trang chi tiết &rarr;
                    </a>
                </div>
            </div>
        </div>
    </template>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
