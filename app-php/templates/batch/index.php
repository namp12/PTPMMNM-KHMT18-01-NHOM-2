<?php
$pageTitle = "Quản lý Lô sản xuất & Danh mục Khuyết tật";
ob_start();
?>

<div x-data="{ activeTab: 'batches', showCreateForm: false, statusFilter: 'ALL' }" class="pb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-layers-fill text-primary me-2"></i>Quản lý Lô sản xuất &amp; Danh mục Lỗi</h4>
            <p class="text-muted small mb-0">Theo dõi tiến độ kiểm định theo lô, tự động tạm giữ lô (HOLD) khi vượt ngưỡng lỗi</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm" @click="activeTab = 'batches'; showCreateForm = !showCreateForm">
                <i class="bi bi-plus-circle me-1"></i> Tạo lô sản xuất mới
            </button>
            <a href="index.php?page=inspection_batch" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-images me-1"></i> Kiểm định hàng loạt
            </a>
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

    <!-- Tabs chuyển nhanh bằng Alpine.js -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <button type="button" class="nav-link" :class="activeTab === 'batches' ? 'active fw-bold' : ''" @click="activeTab = 'batches'">
                <i class="bi bi-box-seam me-1"></i> Lô sản xuất (<?= count($batches) ?>)
            </button>
        </li>
        <li class="nav-item">
            <button type="button" class="nav-link" :class="activeTab === 'catalog' ? 'active fw-bold' : ''" @click="activeTab = 'catalog'">
                <i class="bi bi-journal-medical me-1"></i> Danh mục 6 loại lỗi NEU-DET (<?= count($defectCatalog) ?>)
            </button>
        </li>
    </ul>

    <!-- TAB 1: Lô sản xuất -->
    <div x-show="activeTab === 'batches'">
        <!-- Bộ lọc nhanh trạng thái lô -->
        <div class="d-flex gap-2 mb-3 flex-wrap">
            <button type="button" class="btn btn-sm" :class="statusFilter === 'ALL' ? 'btn-dark' : 'btn-outline-secondary'" @click="statusFilter = 'ALL'">Tất cả lô</button>
            <button type="button" class="btn btn-sm" :class="statusFilter === 'IN_PROGRESS' ? 'btn-primary' : 'btn-outline-primary'" @click="statusFilter = 'IN_PROGRESS'">Đang chạy</button>
            <button type="button" class="btn btn-sm" :class="statusFilter === 'COMPLETED' ? 'btn-success' : 'btn-outline-success'" @click="statusFilter = 'COMPLETED'">Hoàn tất</button>
            <button type="button" class="btn btn-sm" :class="statusFilter === 'HOLD' ? 'btn-danger' : 'btn-outline-danger'" @click="statusFilter = 'HOLD'">Tạm giữ (HOLD)</button>
        </div>

        <!-- Form tạo lô mới (collapsible) -->
        <div class="card shadow-sm border-0 mb-4" x-show="showCreateForm" x-cloak>
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-plus-square text-primary me-1"></i> Khai báo lô sản xuất mới
            </div>
            <div class="card-body">
                <form method="POST" action="index.php?page=batches" class="row g-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_batch" value="1">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Mã lô <span class="text-danger">*</span></label>
                        <input type="text" name="batch_no" class="form-control" placeholder="BATCH-2026-E1" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Vật liệu <span class="text-danger">*</span></label>
                        <input type="text" name="material_type" class="form-control" placeholder="Thép tấm cán nguội SS400" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold small">Dây chuyền</label>
                        <input type="text" name="production_line" class="form-control" value="LINE-STEEL-01">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold small">Ca làm việc</label>
                        <select name="shift_code" class="form-select">
                            <option value="CA-SANG">Ca sáng</option>
                            <option value="CA-CHIEU">Ca chiều</option>
                            <option value="CA-DEM">Ca đêm</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold small">Sản lượng mục tiêu</label>
                        <input type="number" name="target_quantity" class="form-control" value="100" min="1">
                    </div>
                    <div class="col-12 text-end">
                        <button type="button" class="btn btn-light btn-sm" @click="showCreateForm = false">Đóng</button>
                        <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Lưu lô sản xuất</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Bảng danh sách Lô sản xuất -->
        <div class="card shadow-sm border-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th>Mã Lô &amp; Vật liệu</th>
                            <th>Dây chuyền / Ca</th>
                            <th>Tiến độ quét</th>
                            <th>Kết quả (Đạt / Lỗi)</th>
                            <th>Trạng thái lô</th>
                            <th class="text-end">Thao tác QC</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($batches)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">Chưa có lô sản xuất nào.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($batches as $b): ?>
                                <?php
                                    $inspected = (int)$b['inspected_count'];
                                    $target = max(1, (int)$b['target_quantity']);
                                    $okCount = (int)$b['ok_count'];
                                    $defCount = (int)$b['defect_count'];
                                    $defRate = $inspected > 0 ? round(($defCount / $inspected) * 100, 1) : 0.0;
                                ?>
                                <tr x-show="statusFilter === 'ALL' || statusFilter === '<?= htmlspecialchars($b['status']) ?>'">
                                    <td>
                                        <div class="fw-bold text-dark">
                                            <a href="index.php?page=inspection&keyword=<?= urlencode($b['batch_no']) ?>" class="text-decoration-none">
                                                <?= htmlspecialchars($b['batch_no']) ?>
                                            </a>
                                        </div>
                                        <div class="small text-muted"><?= htmlspecialchars($b['material_type'] ?? '') ?></div>
                                    </td>
                                    <td class="small">
                                        <div><code><?= htmlspecialchars($b['production_line'] ?? '') ?></code></div>
                                        <span class="text-muted"><?= htmlspecialchars($b['shift_code'] ?? '') ?></span>
                                    </td>
                                    <td class="small">
                                        <strong><?= $inspected ?></strong> / <?= $target ?> sản phẩm
                                        <div class="progress mt-1" style="height: 6px; width: 120px;">
                                            <div class="progress-bar" style="width: <?= min(100, round(($inspected / $target) * 100)) ?>%"></div>
                                        </div>
                                    </td>
                                    <td class="small">
                                        <span class="text-success fw-semibold"><?= $okCount ?> Đạt</span> &bull;
                                        <span class="text-danger fw-semibold"><?= $defCount ?> Lỗi (<?= $defRate ?>%)</span>
                                    </td>
                                    <td>
                                        <?php if ($b['status'] === 'COMPLETED'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success">HOÀN TẤT</span>
                                        <?php elseif ($b['status'] === 'HOLD'): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger">TẠM GIỮ (HOLD)</span>
                                        <?php else: ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary">ĐANG CHẠY</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                            <a href="index.php?page=export_csv&keyword=<?= urlencode($b['batch_no']) ?>" class="btn btn-outline-success btn-sm" title="Xuất CSV riêng lô này">
                                                <i class="bi bi-download"></i> CSV
                                            </a>
                                            <form method="POST" action="index.php?page=batches" class="d-inline">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="evaluate_hold_batch" value="1">
                                                <input type="hidden" name="batch_no" value="<?= htmlspecialchars($b['batch_no']) ?>">
                                                <input type="hidden" name="max_defect_pct" value="10">
                                                <button type="submit" class="btn btn-outline-warning text-dark btn-sm" title="Kiểm tra ngưỡng lỗi 10% (sp_evaluate_batch_hold)">
                                                    <i class="bi bi-shield-exclamation"></i> Check ngưỡng
                                                </button>
                                            </form>
                                            <form method="POST" action="index.php?page=batches" class="d-inline">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="update_batch_status" value="1">
                                                <input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
                                                <input type="hidden" name="new_status" value="<?= $b['status'] === 'COMPLETED' ? 'IN_PROGRESS' : 'COMPLETED' ?>">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm">
                                                    <?= $b['status'] === 'COMPLETED' ? 'Mở lại' : 'Hoàn tất' ?>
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

    <!-- TAB 2: Danh mục 6 loại lỗi NEU-DET -->
    <div x-show="activeTab === 'catalog'" x-cloak>
        <div class="row g-3">
            <?php if (empty($defectCatalog)): ?>
                <div class="col-12">
                    <div class="alert alert-info">Chưa có dữ liệu danh mục lỗi trong bảng <code>defect_catalog</code>. Hãy chạy lại <code>setup_db</code>.</div>
                </div>
            <?php else: ?>
                <?php foreach ($defectCatalog as $dc): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <span class="badge bg-dark font-monospace"><?= htmlspecialchars($dc['code']) ?></span>
                                        <h6 class="fw-bold mt-2 mb-0"><?= htmlspecialchars($dc['display_name_vi']) ?></h6>
                                    </div>
                                    <?php
                                        $sev = $dc['severity_level'];
                                        $sevClass = $sev === 'CRITICAL' || $sev === 'HIGH' ? 'bg-danger-subtle text-danger' : ($sev === 'MEDIUM' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-info-subtle text-info-emphasis');
                                    ?>
                                    <span class="badge <?= $sevClass ?>"><?= htmlspecialchars($sev) ?></span>
                                </div>
                                <p class="small text-muted mb-2"><?= htmlspecialchars($dc['description'] ?? '') ?></p>
                                <div class="p-2 bg-light rounded small">
                                    <strong class="text-primary">Khuyến nghị xử lý:</strong><br>
                                    <?= htmlspecialchars($dc['recommended_action'] ?? 'Kiểm tra lại công đoạn sản xuất.') ?>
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
