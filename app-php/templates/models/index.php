<?php
$pageTitle = "Quản lý Mô hình AI & Active Learning";
ob_start();
$models = $models ?? [];
$verifiedSamples = $verifiedSamples ?? [];
?>

<div x-data="{ showAddModel: false }">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-cpu text-primary me-2"></i>Quản lý Phiên bản Mô hình AI &amp; Active Learning</h4>
        <p class="text-muted small mb-0">Theo dõi độ chính xác các mô hình trong <code>model_registry</code> và xuất dữ liệu đã QC duyệt để tái huấn luyện YOLOv8</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary btn-sm" @click="showAddModel = !showAddModel">
            <i class="bi bi-plus-circle me-1"></i> Đăng ký mô hình mới
        </button>
        <a href="index.php?page=export_active_learning" class="btn btn-success btn-sm fw-semibold">
            <i class="bi bi-braces me-1"></i> Xuất Dataset Active Learning (JSON)
        </a>
    </div>
</div>

<!-- Form đăng ký mô hình mới -->
<div class="card shadow-sm border-0 mb-4" x-show="showAddModel" x-cloak>
    <div class="card-header bg-white fw-bold py-3">
        <i class="bi bi-plus-square text-primary me-1"></i> Đăng ký phiên bản mô hình mới
    </div>
    <div class="card-body">
        <form method="POST" action="index.php?page=models" class="row g-3">
            <?= \App\Services\SecurityHelper::csrfField() ?>
            <input type="hidden" name="create_model" value="1">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Tên phiên bản <span class="text-danger">*</span></label>
                <input type="text" name="model_version" class="form-control form-control-sm" placeholder="yolov8s-surface-v2" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Kiến trúc</label>
                <input type="text" name="architecture" class="form-control form-control-sm" value="YOLOv8 Small">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Dataset</label>
                <input type="text" name="dataset_name" class="form-control form-control-sm" value="NEU-DET + GC10">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">mAP@50 (0–1)</label>
                <input type="number" step="0.001" min="0" max="1" name="map50" class="form-control form-control-sm" placeholder="0.912">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Ngưỡng mặc định</label>
                <input type="number" step="0.05" min="0.05" max="0.99" name="default_conf_threshold" class="form-control form-control-sm" value="0.45">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Đường dẫn weights</label>
                <input type="text" name="weights_path" class="form-control form-control-sm" value="service-python/models/best.pt">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Ghi chú</label>
                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Mô hình fine-tune với ảnh thực tế...">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input" type="checkbox" name="is_active" id="new_model_active" checked>
                    <label class="form-check-label small" for="new_model_active">Kích hoạt</label>
                </div>
            </div>
            <div class="col-12 text-end">
                <button type="button" class="btn btn-light btn-sm" @click="showAddModel = false">Đóng</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Lưu mô hình</button>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Bảng mô hình AI đã đăng ký -->
<div class="row g-4 mb-4">
    <?php if (empty($models)): ?>
        <div class="col-12">
            <div class="alert alert-info">Chưa có mô hình nào trong bảng <code>model_registry</code>.</div>
        </div>
    <?php else: ?>
        <?php foreach ($models as $m): ?>
            <div class="col-lg-6">
                <div class="card shadow-sm border-0 h-100 <?= !empty($m['is_active']) ? 'border-top border-primary border-4' : '' ?>">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h5 class="fw-bold mb-1 font-monospace"><?= htmlspecialchars($m['model_version']) ?></h5>
                                <div class="small text-muted">
                                    Kiến trúc: <strong><?= htmlspecialchars($m['architecture']) ?></strong> &bull;
                                    Dataset: <code><?= htmlspecialchars($m['dataset_name']) ?></code>
                                </div>
                            </div>
                            <?php if (!empty($m['is_active'])): ?>
                                <span class="badge bg-success-subtle text-success border border-success">ĐANG KÍCH HOẠT</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">TẠM TẮT</span>
                            <?php endif; ?>
                        </div>

                        <div class="row g-2 text-center small mb-3">
                            <div class="col-4">
                                <div class="p-2 bg-light rounded">
                                    <div class="text-muted">mAP@50</div>
                                    <div class="fw-bold fs-6 text-primary">
                                        <?= $m['map50'] !== null ? number_format((float)$m['map50'] * 100, 1) . '%' : '--' ?>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-2 bg-light rounded">
                                    <div class="text-muted">Ngưỡng mặc định</div>
                                    <div class="fw-bold fs-6"><?= number_format((float)$m['default_conf_threshold'], 2) ?></div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-2 bg-light rounded">
                                    <div class="text-muted">Lượt đã chấm</div>
                                    <div class="fw-bold fs-6"><?= (int)($m['usage_count'] ?? 0) ?></div>
                                </div>
                            </div>
                        </div>

                        <p class="small text-muted mb-3"><?= htmlspecialchars($m['notes'] ?? '') ?></p>

                        <form method="POST" action="index.php?page=models" class="row g-2 align-items-center border-top pt-3">
                            <?= \App\Services\SecurityHelper::csrfField() ?>
                            <input type="hidden" name="update_model_config" value="1">
                            <input type="hidden" name="model_id" value="<?= (int)$m['id'] ?>">

                            <div class="col-5">
                                <label class="form-label small mb-0 text-muted">Ngưỡng tin cậy</label>
                                <input type="number" step="0.05" min="0.05" max="0.99" name="default_conf_threshold" class="form-control form-control-sm" value="<?= number_format((float)$m['default_conf_threshold'], 2) ?>">
                            </div>
                            <div class="col-4 pt-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_active" id="active_<?= (int)$m['id'] ?>" <?= !empty($m['is_active']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="active_<?= (int)$m['id'] ?>">Kích hoạt</label>
                                </div>
                            </div>
                            <div class="col-3 pt-3 text-end">
                                <button type="submit" class="btn btn-primary btn-sm w-100">Lưu</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Khối Active Learning: Các mẫu đã QC kiểm duyệt -->
<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="bi bi-database-check text-success me-1"></i> Dữ liệu đã được QC xác thực (sẵn sàng cho Active Learning)</span>
        <span class="badge bg-primary-subtle text-primary"><?= count($verifiedSamples) ?> dòng nhãn hợp lệ</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light small text-uppercase text-muted">
                <tr>
                    <th>ID</th>
                    <th>Mã sản phẩm</th>
                    <th>Nhãn cuối (QC)</th>
                    <th>Loại lỗi (đã lọc giả)</th>
                    <th>Tọa độ Bounding Box</th>
                    <th>Mô hình gốc</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($verifiedSamples)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted small">Chưa có mẫu xác thực nào.</td></tr>
                <?php else: ?>
                    <?php foreach (array_slice($verifiedSamples, 0, 15) as $vs): ?>
                        <tr class="small">
                            <td class="text-muted">#<?= (int)$vs['id'] ?></td>
                            <td class="fw-bold"><?= htmlspecialchars($vs['product_code']) ?></td>
                            <td>
                                <span class="badge <?= $vs['final_status'] === 'OK' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                    <?= htmlspecialchars($vs['final_status']) ?>
                                </span>
                            </td>
                            <td><?= !empty($vs['defect_code']) ? '<span class="badge bg-dark">' . htmlspecialchars($vs['defect_code']) . '</span>' : '<span class="text-muted">Không lỗi (Background)</span>' ?></td>
                            <td class="font-monospace">
                                <?= $vs['bbox_x1'] !== null ? "[{$vs['bbox_x1']}, {$vs['bbox_y1']}, {$vs['bbox_x2']}, {$vs['bbox_y2']}]" : '--' ?>
                            </td>
                            <td><code><?= htmlspecialchars($vs['model_version'] ?? '--') ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
