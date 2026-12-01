<?php
$pageTitle = "Danh sách kiểm định bề mặt";
ob_start();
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
        }
     }">

<!-- Thống kê tổng quan -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card shadow-sm border-0 border-start border-primary border-4 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">TỔNG SỐ ĐÃ QUÉT</div>
                        <h3 class="fw-bold mb-0 text-dark"><?= number_format($stats['total']) ?></h3>
                        <span class="small text-muted">Tỷ lệ đạt: <strong><?= number_format($stats['pass_rate'] ?? 0, 1) ?>%</strong></span>
                    </div>
                    <div class="bg-primary bg-opacity-10 text-primary p-3 rounded-circle">
                        <i class="bi bi-camera-fill fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card shadow-sm border-0 border-start border-success border-4 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">ĐẠT CHUẨN (OK)</div>
                        <h3 class="fw-bold mb-0 text-success"><?= number_format($stats['ok_count']) ?></h3>
                    </div>
                    <div class="bg-success bg-opacity-10 text-success p-3 rounded-circle">
                        <i class="bi bi-check-circle-fill fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card shadow-sm border-0 border-start border-danger border-4 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">PHÁT HIỆN LỖI (DEFECT)</div>
                        <h3 class="fw-bold mb-0 text-danger"><?= number_format($stats['defect_count']) ?></h3>
                    </div>
                    <div class="bg-danger bg-opacity-10 text-danger p-3 rounded-circle">
                        <i class="bi bi-exclamation-octagon-fill fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card shadow-sm border-0 border-start border-warning border-4 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">CHƯA CHẤM (PENDING)</div>
                        <h3 class="fw-bold mb-0 text-warning-emphasis"><?= number_format($stats['pending_count']) ?></h3>
                    </div>
                    <div class="bg-warning bg-opacity-10 text-warning p-3 rounded-circle">
                        <i class="bi bi-hourglass-split fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Thanh công cụ lọc nhanh & tìm kiếm -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="btn-group btn-group-sm" role="group">
                <a href="index.php?page=inspection<?= $keyword ? '&keyword='.urlencode($keyword) : '' ?>"
                   class="btn <?= empty($status) ? 'btn-dark' : 'btn-outline-secondary' ?>">Tất cả (<?= $stats['total'] ?>)</a>
                <a href="index.php?page=inspection&status=OK<?= $keyword ? '&keyword='.urlencode($keyword) : '' ?>"
                   class="btn <?= ($status === 'OK') ? 'btn-success' : 'btn-outline-success' ?>">Đạt (<?= $stats['ok_count'] ?>)</a>
                <a href="index.php?page=inspection&status=DEFECT<?= $keyword ? '&keyword='.urlencode($keyword) : '' ?>"
                   class="btn <?= ($status === 'DEFECT') ? 'btn-danger' : 'btn-outline-danger' ?>">Có lỗi (<?= $stats['defect_count'] ?>)</a>
                <a href="index.php?page=inspection&status=PENDING<?= $keyword ? '&keyword='.urlencode($keyword) : '' ?>"
                   class="btn <?= ($status === 'PENDING') ? 'btn-warning text-dark' : 'btn-outline-warning text-dark' ?>">Chưa chấm (<?= $stats['pending_count'] ?>)</a>
            </div>

            <div class="d-flex gap-2">
                <a href="index.php?page=inspection_create" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-lg"></i> Quét ảnh mới
                </a>
                <a href="index.php?page=inspection_batch" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-images"></i> Hàng loạt
                </a>
                <a href="index.php?page=export_csv<?= $status ? '&status='.urlencode((string)$status) : '' ?><?= $keyword ? '&keyword='.urlencode((string)$keyword) : '' ?>" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-download"></i> CSV
                </a>
            </div>
        </div>

        <form method="GET" action="index.php" class="row g-2 align-items-center">
            <input type="hidden" name="page" value="inspection">
            <?php if ($status): ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($status) ?>">
            <?php endif; ?>

            <div class="col-md-9">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="keyword" class="form-control" placeholder="Tìm theo mã sản phẩm, số lô hoặc ghi chú QC..." value="<?= htmlspecialchars($keyword) ?>">
                </div>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary btn-sm flex-fill">
                    <i class="bi bi-filter"></i> Tìm kiếm
                </button>
                <?php if ($keyword || $status): ?>
                    <a href="index.php?page=inspection" class="btn btn-light btn-sm">Xóa lọc</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Bảng danh sách kiểm định -->
<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light text-muted small text-uppercase">
                <tr>
                    <th style="width: 60px;">ID</th>
                    <th style="width: 120px;">Ảnh bề mặt</th>
                    <th>Mã sản phẩm / Lô</th>
                    <th>Kết quả AI</th>
                    <th>Kết luận QC</th>
                    <th>Số khuyết tật</th>
                    <th>Độ tin cậy</th>
                    <th>Thời gian</th>
                    <th class="text-end" style="width: 210px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($inspections)): ?>
                    <tr>
                        <td colspan="9" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                            Không tìm thấy dữ liệu kiểm định nào phù hợp.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($inspections as $item): ?>
                        <?php
                            $thumbPath = !empty($item['result_image']) ? $item['result_image'] : $item['original_image'];
                            $previewPayload = htmlspecialchars(json_encode([
                                'id'             => (int)$item['id'],
                                'product_code'   => $item['product_code'],
                                'final_status'   => $item['final_status'],
                                'original_image' => $item['original_image'],
                                'result_image'   => $item['result_image'],
                            ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                        ?>
                        <tr>
                            <td class="fw-bold text-muted">#<?= $item['id'] ?></td>
                            <td>
                                <button type="button"
                                        class="btn p-0 border-0 position-relative"
                                        title="Xem nhanh ảnh"
                                        @click="openPreview(<?= $previewPayload ?>)">
                                    <img src="<?= htmlspecialchars($thumbPath) ?>"
                                         alt="Ảnh bề mặt"
                                         class="rounded border shadow-sm"
                                         style="width: 84px; height: 52px; object-fit: cover;"
                                         onerror="this.src='data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'84\' height=\'52\' fill=\'%23e2e8f0\'><rect width=\'100%\' height=\'100%\'/></svg>'">
                                </button>
                            </td>
                            <td>
                                <div class="fw-bold text-dark">
                                    <a href="index.php?page=inspection_detail&id=<?= $item['id'] ?>" class="text-decoration-none text-dark">
                                        <?= htmlspecialchars($item['product_code']) ?>
                                    </a>
                                </div>
                                <span class="text-muted small">Lô: <?= htmlspecialchars($item['batch_no'] ?? 'Không rõ') ?></span>
                            </td>
                            <td>
                                <?php if ($item['ai_status'] === 'OK'): ?>
                                    <span class="badge badge-status badge-ok"><i class="bi bi-check-lg"></i> ĐẠT (OK)</span>
                                <?php elseif ($item['ai_status'] === 'DEFECT'): ?>
                                    <span class="badge badge-status badge-defect"><i class="bi bi-exclamation-triangle"></i> LỖI (DEFECT)</span>
                                <?php else: ?>
                                    <span class="badge badge-status badge-pending"><i class="bi bi-hourglass"></i> Chưa chấm</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($item['final_status'] === 'OK'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success fw-bold px-2 py-1">ĐẠT CHUẨN</span>
                                <?php elseif ($item['final_status'] === 'DEFECT'): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger fw-bold px-2 py-1">KHÔNG ĐẠT</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning fw-bold px-2 py-1">Chưa chấm</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="fw-semibold <?= $item['defect_count'] > 0 ? 'text-danger' : 'text-success' ?>">
                                    <?= $item['defect_count'] ?> lỗi
                                </span>
                            </td>
                            <td>
                                <?= $item['confidence_score'] !== null ? number_format($item['confidence_score'] * 100, 1) . '%' : '--' ?>
                            </td>
                            <td class="small text-muted">
                                <?= date('d/m/Y H:i', strtotime($item['created_at'])) ?>
                            </td>
                            <td class="text-end">
                                <?php if ($item['ai_status'] === 'PENDING' || $item['ai_status'] === 'ERROR'): ?>
                                    <form method="POST" action="index.php?page=inspection_retry" class="d-inline">
                                        <?= \App\Services\SecurityHelper::csrfField() ?>
                                        <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                        <button type="submit" class="btn btn-warning btn-sm me-1" title="Thử lại chấm AI">
                                            <i class="bi bi-arrow-clockwise"></i> Thử lại
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm me-1"
                                        title="Xem nhanh ảnh"
                                        @click="openPreview(<?= $previewPayload ?>)">
                                    <i class="bi bi-zoom-in"></i>
                                </button>
                                <a href="index.php?page=inspection_detail&id=<?= $item['id'] ?>" class="btn btn-outline-secondary btn-sm" title="Xem chi tiết & Chấm điểm">
                                    <i class="bi bi-eye"></i> Xem xét
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Phân trang -->
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center py-3">
            <span class="small text-muted">Hiển thị trang <?= $page ?> / <?= $totalPages ?> (Tổng <?= $totalItems ?> bản ghi)</span>
            <nav>
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="index.php?page=inspection&p=<?= $page - 1 ?><?= $status ? '&status='.$status : '' ?><?= $keyword ? '&keyword='.urlencode($keyword) : '' ?>">Trước</a>
                    </li>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                            <a class="page-link" href="index.php?page=inspection&p=<?= $i ?><?= $status ? '&status='.$status : '' ?><?= $keyword ? '&keyword='.urlencode($keyword) : '' ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="index.php?page=inspection&p=<?= $page + 1 ?><?= $status ? '&status='.$status : '' ?><?= $keyword ? '&keyword='.urlencode($keyword) : '' ?>">Sau</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<!-- Quick Image Preview Modal (Alpine.js) -->
<div x-show="previewOpen"
     x-cloak
     class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center"
     style="background: rgba(15, 23, 42, 0.75); z-index: 1055;"
     @keydown.escape.window="previewOpen = false"
     @click.self="previewOpen = false">
    <div class="card shadow-lg border-0 mx-3" style="max-width: 900px; width: 100%;">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <div>
                <span class="fw-bold fs-6">Xem nhanh: <span class="text-primary" x-text="previewCode"></span></span>
                <span class="badge ms-2"
                      :class="previewStatus === 'OK' ? 'bg-success' : (previewStatus === 'DEFECT' ? 'bg-danger' : 'bg-warning text-dark')"
                      x-text="previewStatus"></span>
            </div>
            <button type="button" class="btn-close" @click="previewOpen = false"></button>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="small fw-semibold text-muted mb-1">Ảnh gốc</div>
                    <div class="comparison-box">
                        <img :src="previewOrig" alt="Ảnh gốc">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="small fw-semibold text-muted mb-1">Ảnh khoanh vùng AI</div>
                    <div class="comparison-box d-flex align-items-center justify-content-center">
                        <template x-if="previewRes">
                            <img :src="previewRes" alt="Ảnh AI">
                        </template>
                        <template x-if="!previewRes">
                            <span class="text-white-50 small p-4">Chưa có ảnh khoanh lỗi AI</span>
                        </template>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-light btn-sm" @click="previewOpen = false">Đóng</button>
            <a :href="'index.php?page=inspection_detail&id=' + previewId" class="btn btn-primary btn-sm">
                Mở trang chi tiết &amp; Chấm điểm &rarr;
            </a>
        </div>
    </div>
</div>

</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
