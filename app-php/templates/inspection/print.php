<?php
$pageTitle = "Phiếu Kiểm Định #" . $inspection['id'];
ob_start();
$normalizedDefects = $normalizedDefects ?? [];
?>

<div class="container py-3" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <a href="index.php?page=inspection_detail&id=<?= (int)$inspection['id'] ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Quay lại chi tiết
        </a>
        <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i> In phiếu / Lưu PDF
        </button>
    </div>

    <div class="card border shadow-sm">
        <div class="card-body p-4 p-md-5">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
                <div>
                    <h4 class="fw-bold mb-1">PHIẾU KIỂM ĐỊNH CHẤT LƯỢNG BỀ MẶT</h4>
                    <div class="text-muted small">Hệ thống Surface Defect Detection &bull; Đề tài 23 (FIT4111)</div>
                </div>
                <div class="text-end">
                    <div class="fw-bold">Mã phiếu: #QC-<?= str_pad((string)$inspection['id'], 5, '0', STR_PAD_LEFT) ?></div>
                    <div class="small text-muted">Ngày in: <?= date('d/m/Y H:i') ?></div>
                </div>
            </div>

            <!-- Metadata -->
            <div class="row g-3 mb-4 small">
                <div class="col-6 col-md-3">
                    <div class="text-muted">Mã sản phẩm</div>
                    <div class="fw-bold fs-6"><?= htmlspecialchars($inspection['product_code']) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Mã lô sản xuất</div>
                    <div class="fw-bold"><?= htmlspecialchars($inspection['batch_no'] ?? 'N/A') ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Mô hình AI</div>
                    <div class="fw-semibold"><code><?= htmlspecialchars($inspection['model_version'] ?? 'N/A') ?></code></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Kết luận cuối (QC)</div>
                    <div>
                        <?php if ($inspection['final_status'] === 'OK'): ?>
                            <span class="badge bg-success fs-6">ĐẠT CHUẨN (OK)</span>
                        <?php elseif ($inspection['final_status'] === 'DEFECT'): ?>
                            <span class="badge bg-danger fs-6">KHÔNG ĐẠT (DEFECT)</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark fs-6">CHƯA CHẤM</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Side-by-side images -->
            <div class="row g-3 mb-4">
                <div class="col-6">
                    <div class="border rounded p-2 text-center bg-light">
                        <div class="small fw-bold mb-2">Ảnh bề mặt gốc</div>
                        <img src="<?= htmlspecialchars($inspection['original_image']) ?>" class="img-fluid rounded" style="max-height: 260px; object-fit: contain;" alt="Original">
                    </div>
                </div>
                <div class="col-6">
                    <div class="border rounded p-2 text-center bg-light">
                        <div class="small fw-bold mb-2">Ảnh khoanh vùng AI</div>
                        <?php if (!empty($inspection['result_image'])): ?>
                            <img src="<?= htmlspecialchars($inspection['result_image']) ?>" class="img-fluid rounded" style="max-height: 260px; object-fit: contain;" alt="AI Result">
                        <?php else: ?>
                            <div class="text-muted small py-5">Chưa có ảnh kết quả AI</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Defects table -->
            <h6 class="fw-bold text-uppercase small text-muted mb-2">Chi tiết khuyết tật ghi nhận</h6>
            <?php if (!empty($normalizedDefects)): ?>
                <table class="table table-sm table-bordered mb-4 small">
                    <thead class="table-light">
                        <tr>
                            <th>Loại lỗi</th>
                            <th>Mô tả tiếng Việt</th>
                            <th>Độ tin cậy</th>
                            <th>Diện tích (px²)</th>
                            <th>Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($normalizedDefects as $nd): ?>
                            <tr>
                                <td class="fw-bold"><?= htmlspecialchars($nd['defect_code']) ?></td>
                                <td><?= htmlspecialchars($nd['display_name_vi'] ?? '--') ?></td>
                                <td><?= number_format((float)$nd['confidence'] * 100, 1) ?>%</td>
                                <td><?= number_format((int)$nd['area_px']) ?></td>
                                <td><?= !empty($nd['is_false_positive']) ? 'Dương tính giả' : 'Lỗi thực tế' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif (!empty($defects)): ?>
                <table class="table table-sm table-bordered mb-4 small">
                    <thead class="table-light">
                        <tr><th>#</th><th>Loại lỗi</th><th>Độ tin cậy</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($defects as $idx => $d): ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td><?= htmlspecialchars($d['defect_type'] ?? 'unknown') ?></td>
                                <td><?= isset($d['confidence']) ? number_format($d['confidence'] * 100, 1) . '%' : '--' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="small text-muted fst-italic mb-4">Không phát hiện khuyết tật bề mặt.</p>
            <?php endif; ?>

            <div class="mb-4 small">
                <strong>Nhận xét &amp; Ghi chú QC:</strong>
                <div class="p-2 bg-light border rounded mt-1"><?= nl2br(htmlspecialchars($inspection['operator_note'] ?: 'Không có ghi chú.')) ?></div>
            </div>

            <!-- Signatures -->
            <div class="row text-center mt-5 pt-3 small">
                <div class="col-6">
                    <div class="fw-bold">Nhân viên kiểm định (QC Operator)</div>
                    <div class="text-muted mt-1"><?= htmlspecialchars($inspection['operator_name'] ?? 'Hệ thống') ?></div>
                    <div class="mt-5 text-muted">(Ký &amp; ghi rõ họ tên)</div>
                </div>
                <div class="col-6">
                    <div class="fw-bold">Trưởng nhóm duyệt (QC Lead)</div>
                    <div class="text-muted mt-1"><?= htmlspecialchars($inspection['reviewer_name'] ?? 'Chờ xác nhận') ?></div>
                    <div class="mt-5 text-muted">(Ký &amp; ghi rõ họ tên)</div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
