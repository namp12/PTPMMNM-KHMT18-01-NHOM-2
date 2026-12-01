<?php
$pageTitle = "Danh sách kiểm định bề mặt";
ob_start();
?>

<!-- Thống kê tổng quan -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card shadow-sm border-0 border-start border-primary border-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">TỔNG SỐ ĐÃ QUÉT</div>
                        <h3 class="fw-bold mb-0 text-dark"><?= number_format($stats['total']) ?></h3>
                    </div>
                    <div class="bg-primary bg-opacity-10 text-primary p-3 rounded-circle">
                        <i class="bi bi-camera-fill fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card shadow-sm border-0 border-start border-success border-4">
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
        <div class="card stat-card shadow-sm border-0 border-start border-danger border-4">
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
        <div class="card stat-card shadow-sm border-0 border-start border-warning border-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">CHỜ XỬ LÝ (PENDING)</div>
                        <h3 class="fw-bold mb-0 text-warning"><?= number_format($stats['pending_count']) ?></h3>
                    </div>
                    <div class="bg-warning bg-opacity-10 text-warning p-3 rounded-circle">
                        <i class="bi bi-hourglass-split fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Thanh công cụ lọc và tìm kiếm -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="index.php" class="row g-2 align-items-center">
            <input type="hidden" name="page" value="inspection">
            
            <div class="col-md-4">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="keyword" class="form-control" placeholder="Tìm theo mã sản phẩm, số lô..." value="<?= htmlspecialchars($keyword) ?>">
                </div>
            </div>

            <div class="col-md-3">
                <select name="status" class="form-select" onchange="this.form.submit()">
                    <option value="">-- Tất cả trạng thái --</option>
                    <option value="OK" <?= ($status === 'OK') ? 'selected' : '' ?>>Đạt chuẩn (OK)</option>
                    <option value="DEFECT" <?= ($status === 'DEFECT') ? 'selected' : '' ?>>Khuyết tật (DEFECT)</option>
                    <option value="PENDING" <?= ($status === 'PENDING') ? 'selected' : '' ?>>Chưa chấm (PENDING)</option>
                </select>
            </div>

            <div class="col-md-2">
                <button type="submit" class="btn btn-outline-primary w-100">
                    <i class="bi bi-filter"></i> Lọc dữ liệu
                </button>
            </div>

            <div class="col-md-3 text-md-end">
                <a href="index.php?page=inspection_create" class="btn btn-primary me-1">
                    <i class="bi bi-plus-lg"></i> Quét ảnh mới
                </a>
                <a href="index.php?page=export_csv<?= $status ? '&status='.$status : '' ?><?= $keyword ? '&keyword='.urlencode($keyword) : '' ?>" class="btn btn-outline-success">
                    <i class="bi bi-download"></i> CSV
                </a>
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
                    <th class="text-end" style="width: 140px;">Thao tác</th>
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
                        <tr>
                            <td class="fw-bold text-muted">#<?= $item['id'] ?></td>
                            <td>
                                <?php 
                                    $thumbPath = !empty($item['result_image']) ? $item['result_image'] : $item['original_image'];
                                ?>
                                <a href="index.php?page=inspection_detail&id=<?= $item['id'] ?>">
                                    <img src="<?= htmlspecialchars($thumbPath) ?>" 
                                         alt="Ảnh bề mặt" 
                                         class="rounded border" 
                                         style="width: 80px; height: 50px; object-fit: cover;"
                                         onerror="this.src='data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'80\' height=\'50\' fill=\'%23ccc\'><rect width=\'100%\' height=\'100%\'/></svg>'">
                                </a>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($item['product_code']) ?></div>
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

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
