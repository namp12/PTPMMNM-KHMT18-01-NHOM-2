<?php
$pageTitle = 'Báo Cáo Sáng Giám Đốc';
ob_start();
$company = $company ?? \App\Services\CompanySettingsService::get();
$summary = $summary ?? [];
$orders = $summary['orders'] ?? [];
$holdBatches = $summary['hold_batches'] ?? [];
$shiftKpi = $summary['shift_kpi'] ?? [];
$maintenanceTickets = $maintenanceTickets ?? [];
$recentAlerts = $recentAlerts ?? [];
$fmtVnd = static fn($v) => \App\Services\CompanySettingsService::formatVnd((float)$v);
?>

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-briefcase-fill"></i>
            <span><?= htmlspecialchars((string)$company['company_name'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <h1 class="page-title">Báo Cáo Sáng Cho Ban Giám Đốc</h1>
        <p class="page-subtitle">Tóm tắt trong 10 giây bằng <strong>tiền, tiến độ giao khách, ca lỗi cao nhất</strong> và <strong>hồ sơ chờ duyệt</strong></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=export_shift_kpi_csv" class="btn btn-outline-success btn-sm d-inline-flex align-items-center gap-1 fw-semibold">
            <i class="bi bi-file-earmark-excel"></i>
            <span>Xuất Excel KPI Thưởng/Phạt</span>
        </a>
        <a href="index.php?page=company_settings" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-building-gear"></i>
            <span>Cài đặt Công ty &amp; Zalo</span>
        </a>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
        <i class="bi bi-check-circle-fill me-1"></i><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show py-2 small" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- 4 THẺ TIỀN & TIẾN ĐỘ (XEM TRÊN ĐIỆN THOẠI 10 GIÂY LÀ HIỂU) -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="kpi-card h-100" style="border-top: 3px solid var(--qc-danger);">
            <div class="kpi-label">Thiệt hại hàng lỗi (7 ngày)</div>
            <div class="kpi-value text-danger font-mono" style="font-size: 1.55rem;"><?= $fmtVnd($summary['estimated_loss_7d_vnd'] ?? 0) ?></div>
            <div class="kpi-meta"><?= (int)($summary['defect_7d'] ?? 0) ?> SP lỗi · Tỷ lệ đạt <?= $summary['pass_rate_7d'] ?? 100 ?>%</div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="kpi-card h-100" style="border-top: 3px solid var(--qc-warning);">
            <div class="kpi-label">Đơn hàng sắp trễ hạn</div>
            <div class="kpi-value text-warning font-mono"><?= (int)($summary['at_risk_orders_count'] ?? 0) ?> <span class="fs-6 text-muted">/ <?= count($orders) ?> PO</span></div>
            <div class="kpi-meta"><?= (int)($summary['hold_batches_count'] ?? 0) ?> lô đang bị tạm giữ (HOLD)</div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="kpi-card h-100" style="border-top: 3px solid var(--qc-primary);">
            <div class="kpi-label">Chuyền / Ca lỗi cao nhất</div>
            <?php $ws = $summary['worst_shift'] ?? null; ?>
            <div class="kpi-value" style="font-size: 1.25rem;">
                <?= $ws ? htmlspecialchars($ws['production_line'] . ' · ' . $ws['shift_name'], ENT_QUOTES, 'UTF-8') : 'Chưa phát sinh' ?>
            </div>
            <div class="kpi-meta">
                <?= $ws ? ('Tỷ lệ lỗi ' . $ws['defect_rate_pct'] . '% · ' . $ws['defect_cnt'] . '/' . $ws['total_inspected'] . ' mẫu') : 'Toàn xưởng đang ổn định' ?>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="kpi-card h-100" style="border-top: 3px solid #7c3aed;">
            <div class="kpi-label">Hồ sơ đang chờ Sếp duyệt</div>
            <div class="kpi-value font-mono" style="color: #7c3aed;"><?= (int)($summary['pending_approvals_total'] ?? 0) ?></div>
            <div class="kpi-meta">
                <?= (int)($summary['hold_batches_count'] ?? 0) ?> Lô HOLD · <?= (int)($summary['open_ncr_count'] ?? 0) ?> NCR · <?= (int)($summary['open_complaints_count'] ?? 0) ?> Khiếu nại
            </div>
        </div>
    </div>
</div>

<!-- HÀNG 2: ĐƠN HÀNG KHÁCH HÀNG (PO & HẠN GIAO) + CHỜ DUYỆT -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="qc-card h-100">
            <div class="qc-card-header flex-wrap gap-2">
                <h2 class="qc-card-title">
                    <i class="bi bi-truck text-primary"></i>
                    <span>Tiến Độ Đơn Hàng Khách Hàng (PO &amp; Hạn Giao)</span>
                </h2>
                <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#newPoForm">
                    <i class="bi bi-plus-lg me-1"></i>Thêm Đơn Hàng PO
                </button>
            </div>
            <div class="collapse border-bottom p-3" id="newPoForm" style="background: var(--qc-surface-subtle);">
                <form method="POST" action="index.php?page=executive" class="row g-2 align-items-end">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_order" value="1">
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Số Đơn Hàng (PO) *</label>
                        <input type="text" name="po_number" class="form-control form-control-sm font-mono" placeholder="PO-HONDA-2026-02" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Tên Khách Hàng *</label>
                        <input type="text" name="customer_name" class="form-control form-control-sm" placeholder="Honda Vietnam" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">SL Đặt</label>
                        <input type="number" name="ordered_qty" class="form-control form-control-sm" value="200" min="1" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Hạn Giao *</label>
                        <input type="date" name="due_date" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Lưu Đơn PO</button>
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="product_spec" class="form-control form-control-sm" placeholder="Quy cách sản phẩm (VD: Thép tấm SS400 1.2mm)">
                    </div>
                    <div class="col-md-3">
                        <input type="number" name="unit_price_vnd" class="form-control form-control-sm" value="<?= (int)$company['default_unit_price_vnd'] ?>" placeholder="Đơn giá (VNĐ)">
                    </div>
                    <div class="col-md-3">
                        <select name="priority" class="form-select form-select-sm">
                            <option value="NORMAL">Ưu tiên: Bình thường</option>
                            <option value="HIGH">Ưu tiên: Cao</option>
                            <option value="URGENT">Ưu tiên: Gấp</option>
                        </select>
                    </div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-modern mb-0">
                    <thead>
                        <tr>
                            <th>Đơn PO &amp; Khách hàng</th>
                            <th>Tiến độ đạt / Đặt</th>
                            <th>Hạn giao</th>
                            <th>Giá trị đơn</th>
                            <th>Cảnh báo tiến độ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Chưa có đơn hàng PO nào.</td></tr>
                        <?php else: ?>
                            <?php foreach ($orders as $o): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold font-mono text-primary"><?= htmlspecialchars($o['po_number'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="small fw-semibold"><?= htmlspecialchars($o['customer_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars($o['product_spec'], ENT_QUOTES, 'UTF-8') ?> (<?= (int)$o['batch_count'] ?> lô)</div>
                                    </td>
                                    <td style="min-width:150px;">
                                        <div class="d-flex justify-content-between small font-mono mb-1">
                                            <span class="text-success fw-bold"><?= (int)$o['ok_qty'] ?> Đạt</span>
                                            <span class="text-muted">/ <?= (int)$o['ordered_qty'] ?></span>
                                        </div>
                                        <div class="progress" style="height:6px;">
                                            <div class="progress-bar <?= !empty($o['is_at_risk']) ? 'bg-danger' : 'bg-success' ?>" style="width: <?= (float)$o['progress_pct'] ?>%;"></div>
                                        </div>
                                        <div class="text-muted mt-1" style="font-size:0.73rem;">Thiếu <?= (int)$o['remaining_qty'] ?> · Lỗi <?= (int)$o['defect_qty'] ?></div>
                                    </td>
                                    <td class="font-mono small">
                                        <div><?= date('d/m/Y', strtotime((string)$o['due_date'])) ?></div>
                                        <span class="badge <?= (int)$o['days_left'] <= 2 ? 'bg-danger' : 'bg-secondary' ?>">
                                            <?= (int)$o['days_left'] < 0 ? ('Trễ ' . abs((int)$o['days_left']) . ' ngày') : ('Còn ' . (int)$o['days_left'] . ' ngày') ?>
                                        </span>
                                    </td>
                                    <td class="font-mono small fw-semibold"><?= $fmtVnd($o['order_value']) ?></td>
                                    <td>
                                        <?php if ((int)$o['remaining_qty'] === 0): ?>
                                            <span class="status-pill status-ok">Đủ hàng xuất</span>
                                        <?php elseif (!empty($o['is_at_risk'])): ?>
                                            <span class="status-pill status-defect">
                                                <i class="bi bi-exclamation-triangle-fill"></i> Nguy cơ trễ hạn
                                            </span>
                                            <?php if ((int)$o['hold_batches'] > 0): ?>
                                                <div class="text-danger mt-1" style="font-size:0.72rem;">Kẹt <?= (int)$o['hold_batches'] ?> lô HOLD</div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="status-pill status-neutral">Đúng tiến độ</span>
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

    <!-- CỘT PHẢI: HỒ SƠ CHỜ SẾP DUYỆT & BẮN ZALO/TELEGRAM -->
    <div class="col-lg-4">
        <div class="qc-card mb-4">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-clipboard2-check-fill text-danger"></i>
                    <span>Cần Giám Đốc Quyết Định</span>
                </h2>
            </div>
            <div class="qc-card-body">
                <?php if (empty($holdBatches)): ?>
                    <div class="small text-success mb-2"><i class="bi bi-check-circle-fill me-1"></i>Không có lô nào đang bị tạm giữ (HOLD).</div>
                <?php else: ?>
                    <?php foreach ($holdBatches as $hb): ?>
                        <div class="p-2 mb-2 rounded-3 border d-flex justify-content-between align-items-center gap-2" style="background: rgba(220,38,38,0.04);">
                            <div>
                                <div class="fw-bold font-mono small text-danger"><?= htmlspecialchars($hb['batch_no'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars((string)($hb['production_line'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · PO: <?= htmlspecialchars((string)($hb['po_number'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$hb['batch_no']) ?>" class="btn btn-outline-danger btn-sm py-1 px-2">Xử lý</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <div class="d-grid gap-2 mt-3">
                    <a href="index.php?page=ncr" class="btn btn-outline-primary btn-sm">Mở Hồ sơ Lỗi NCR (<?= (int)($summary['open_ncr_count'] ?? 0) ?> đang mở)</a>
                    <a href="index.php?page=complaints" class="btn btn-outline-warning btn-sm">Mở Khiếu nại Khách hàng (<?= (int)($summary['open_complaints_count'] ?? 0) ?>)</a>
                </div>
            </div>
        </div>

        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-send-exclamation-fill text-primary"></i>
                    <span>Bắn Cảnh Báo Zalo / Telegram</span>
                </h2>
            </div>
            <div class="qc-card-body">
                <p class="small text-muted mb-2">Tự động gửi tin cho Ban Giám đốc &amp; Quản đốc khi dừng chuyền hoặc gọi Tổ Bảo trì.</p>
                <form method="POST" action="index.php?page=executive" class="d-flex gap-2 mb-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="test_alert" value="1">
                    <select name="alert_channel" class="form-select form-select-sm">
                        <option value="ZALO">Nhóm Zalo</option>
                        <option value="TELEGRAM">Nhóm Telegram</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap">Gửi thử ngay</button>
                </form>
                <?php if (!empty($recentAlerts)): ?>
                    <div class="small fw-semibold text-muted mb-1">Tin cảnh báo gần nhất:</div>
                    <?php foreach (array_slice($recentAlerts, 0, 3) as $al): ?>
                        <div class="border-top pt-2 mt-2" style="font-size:0.78rem;">
                            <span class="badge bg-dark"><?= htmlspecialchars($al['channel'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="badge <?= $al['delivery_status'] === 'SENT' ? 'bg-success' : 'bg-info text-dark' ?>"><?= htmlspecialchars($al['delivery_status'], ENT_QUOTES, 'UTF-8') ?></span>
                            <div class="fw-semibold mt-1"><?= htmlspecialchars($al['title'], ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- HÀNG 3: BẢNG KPI THƯỞNG/PHẠT THEO CA + GỌI TỔ BẢO TRÌ MÁY -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="qc-card h-100">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-trophy-fill text-warning"></i>
                    <span>Bảng Xếp Hạng KPI Thưởng / Phạt Theo Ca</span>
                </h2>
                <a href="index.php?page=export_shift_kpi_csv" class="btn btn-outline-success btn-sm py-0 px-2">CSV</a>
            </div>
            <div class="table-responsive">
                <table class="table table-modern mb-0">
                    <thead>
                        <tr>
                            <th>Chuyền / Ca</th>
                            <th>Đạt / Tổng</th>
                            <th>Tỷ lệ đạt</th>
                            <th>Thiệt hại</th>
                            <th>Xếp loại</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($shiftKpi)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Chưa có dữ liệu kiểm định theo ca.</td></tr>
                        <?php else: ?>
                            <?php foreach ($shiftKpi as $sk): ?>
                                <tr>
                                    <td class="small">
                                        <div class="fw-bold font-mono"><?= htmlspecialchars($sk['production_line'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-muted"><?= htmlspecialchars($sk['shift_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="font-mono small"><?= (int)$sk['ok_cnt'] ?> / <?= (int)$sk['total_inspected'] ?></td>
                                    <td class="font-mono fw-bold"><?= (float)$sk['pass_rate_pct'] ?>%</td>
                                    <td class="font-mono small text-danger"><?= $fmtVnd($sk['est_loss_vnd']) ?></td>
                                    <td><span class="status-pill <?= htmlspecialchars($sk['kpi_badge'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sk['kpi_tier'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="qc-card h-100">
            <div class="qc-card-header flex-wrap gap-2">
                <h2 class="qc-card-title">
                    <i class="bi bi-wrench-adjustable-circle-fill text-danger"></i>
                    <span>Phiếu Gọi Tổ Bảo Trì &amp; Thời Gian Dừng Máy</span>
                </h2>
                <button class="btn btn-outline-danger btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#newMaintForm">
                    <i class="bi bi-telephone-outbound-fill me-1"></i>Gọi Bảo Trì Ngay
                </button>
            </div>
            <?php if (!empty($downtimeByLine)): ?>
                <div class="px-3 py-2 border-bottom d-flex flex-wrap gap-2 align-items-center small" style="background: rgba(220,38,38,0.03);">
                    <span class="text-muted fw-semibold">Tổng dừng máy theo chuyền:</span>
                    <?php foreach ($downtimeByLine as $dt): ?>
                        <span class="badge bg-danger-subtle text-danger border font-mono">
                            <?= htmlspecialchars((string)$dt['production_line'], ENT_QUOTES, 'UTF-8') ?>: <?= (int)$dt['total_downtime_min'] ?> phút (<?= (int)$dt['ticket_count'] ?> lần)
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="collapse border-bottom p-3" id="newMaintForm" style="background: var(--qc-surface-subtle);">
                <form method="POST" action="index.php?page=executive" class="row g-2">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_maintenance" value="1">
                    <div class="col-md-4">
                        <input type="text" name="production_line" class="form-control form-control-sm font-mono" value="LINE-STEEL-01" placeholder="Dây chuyền" required>
                    </div>
                    <div class="col-md-4">
                        <input type="text" name="equipment_name" class="form-control form-control-sm" value="Trục cán / Con lăn số 2" placeholder="Tên máy / bộ phận" required>
                    </div>
                    <div class="col-md-4">
                        <select name="severity" class="form-select form-select-sm">
                            <option value="CRITICAL">Khẩn cấp (Dừng chuyền)</option>
                            <option value="HIGH">Cao (Sửa trong ca)</option>
                            <option value="MEDIUM">Trung bình</option>
                        </select>
                    </div>
                    <div class="col-md-9">
                        <input type="text" name="issue_summary" class="form-control form-control-sm" placeholder="Mô tả sự cố (VD: Lỗi vết xước lặp lại cùng tọa độ do mẻ trục cán)" required>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-danger btn-sm w-100 fw-semibold">Phát lệnh sửa</button>
                    </div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-modern mb-0">
                    <thead>
                        <tr>
                            <th>Mã phiếu &amp; Máy</th>
                            <th>Sự cố</th>
                            <th>Downtime</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($maintenanceTickets)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">Chưa có phiếu gọi bảo trì nào.</td></tr>
                        <?php else: ?>
                            <?php foreach ($maintenanceTickets as $mt): ?>
                                <tr>
                                    <td class="small">
                                        <div class="fw-bold font-mono"><?= htmlspecialchars($mt['ticket_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-muted"><?= htmlspecialchars($mt['production_line'] . ' · ' . $mt['equipment_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="small"><?= htmlspecialchars($mt['issue_summary'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="font-mono small">
                                        <?php if ($mt['status'] === 'RESOLVED'): ?>
                                            <span class="status-pill status-ok"><?= (int)$mt['downtime_minutes'] ?> phút</span>
                                        <?php else: ?>
                                            <span class="status-pill status-defect">Đang dừng máy</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($mt['status'] !== 'RESOLVED'): ?>
                                            <form method="POST" action="index.php?page=executive" class="m-0">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="resolve_maintenance" value="1">
                                                <input type="hidden" name="ticket_id" value="<?= (int)$mt['id'] ?>">
                                                <input type="hidden" name="resolution_note" value="Tổ bảo trì đã khắc phục xong">
                                                <button type="submit" class="btn btn-success btn-sm py-0 px-2">Sửa xong</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="small text-muted">Đã đóng</span>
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

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
