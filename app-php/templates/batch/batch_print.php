<?php
$pageTitle = 'Biên bản Nghiệm thu Lô ' . (string)$batch['batch_no'];
ob_start();
$inspected = (int)($batch['inspected_count'] ?? 0);
$target = max(1, (int)($batch['target_quantity'] ?? 1));
$okCount = (int)($batch['ok_count'] ?? 0);
$defCount = (int)($batch['defect_count'] ?? 0);
$defRate = $inspected > 0 ? round(($defCount / $inspected) * 100, 1) : 0.0;
$batchStatus = (string)($batch['status'] ?? 'IN_PROGRESS');
?>

<div class="mx-auto" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <a href="index.php?page=batches" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Quay lại Quản lý Lô</span>
        </a>
        <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold d-inline-flex align-items-center gap-1" onclick="window.print()">
            <i class="bi bi-printer-fill"></i>
            <span>In biên bản / Lưu PDF</span>
        </button>
    </div>

    <div class="qc-card">
        <div class="qc-card-body p-4 p-md-5">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 border-bottom pb-3 mb-4">
                <div>
                    <div class="page-eyebrow mb-1">Phát hiện Khuyết tật Bề mặt QC</div>
                    <h1 class="h4 fw-bold mb-1">BIÊN BẢN NGHIỆM THU CHẤT LƯỢNG LÔ SẢN XUẤT</h1>
                    <div class="text-muted small">Đề tài 23 (FIT4111) · Kiểm định tự động YOLOv8</div>
                </div>
                <div class="text-md-end font-mono">
                    <div class="fw-bold">Mã lô: <?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="small text-muted">Ngày in: <?= date('d/m/Y H:i') ?></div>
                </div>
            </div>

            <div class="row g-3 mb-4 small">
                <div class="col-6 col-md-3">
                    <div class="text-muted">Vật liệu</div>
                    <div class="fw-bold"><?= htmlspecialchars((string)($batch['material_type'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Dây chuyền / Ca</div>
                    <div class="fw-bold font-mono"><?= htmlspecialchars((string)($batch['production_line'] ?? '--'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($batch['shift_code'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Tiến độ quét</div>
                    <div class="fw-bold font-mono"><?= $inspected ?> / <?= $target ?> mẫu</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Trạng thái lô</div>
                    <div class="mt-1">
                        <?php if ($batchStatus === 'COMPLETED'): ?>
                            <span class="status-pill status-ok">HOÀN TẤT</span>
                        <?php elseif ($batchStatus === 'HOLD'): ?>
                            <span class="status-pill status-defect">TẠM GIỮ (HOLD)</span>
                        <?php else: ?>
                            <span class="status-pill status-accent">ĐANG CHẠY</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-4 text-center">
                <div class="col-4">
                    <div class="p-3 rounded-3 border" style="background: var(--qc-surface-subtle);">
                        <div class="small text-muted">Mẫu đạt chuẩn (OK)</div>
                        <div class="fs-4 fw-bold font-mono" style="color: var(--qc-ok);"><?= $okCount ?></div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="p-3 rounded-3 border" style="background: var(--qc-surface-subtle);">
                        <div class="small text-muted">Mẫu có lỗi (DEFECT)</div>
                        <div class="fs-4 fw-bold font-mono" style="color: var(--qc-defect);"><?= $defCount ?></div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="p-3 rounded-3 border" style="background: var(--qc-surface-subtle);">
                        <div class="small text-muted">Tỷ lệ lỗi lô</div>
                        <div class="fs-4 fw-bold font-mono"><?= $defRate ?>%</div>
                    </div>
                </div>
            </div>

            <?php if (!empty($batchHeatmap) && !empty($batchHeatmap['grid'])): ?>
                <?php
                    $bpGrid = $batchHeatmap['grid'];
                    $bpMax = max(1, (int)($batchHeatmap['max_cell'] ?? 1));
                ?>
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <h2 class="fw-bold text-uppercase small text-muted mb-0">Bản đồ nhiệt phân bố vị trí khuyết tật của lô (8&times;6)</h2>
                        <span class="small font-mono">
                            Tổng vùng lỗi: <strong><?= (int)($batchHeatmap['total_boxes'] ?? 0) ?></strong> ·
                            Điểm nóng: <strong class="text-danger"><?= htmlspecialchars((string)($batchHeatmap['hotspot_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                        </span>
                    </div>
                    <div class="p-2 rounded-3 border" style="background: var(--qc-surface-subtle);">
                        <?php foreach ($bpGrid as $rIdx => $rowCells): ?>
                            <div class="d-flex gap-1 mb-1">
                                <?php foreach ($rowCells as $cIdx => $cnt): ?>
                                    <?php
                                        $ratio = ((int)$cnt) / $bpMax;
                                        $alpha = (int)$cnt === 0 ? 0.07 : round(0.18 + 0.78 * $ratio, 2);
                                        $bg = (int)$cnt === 0
                                            ? "rgba(148, 163, 184, {$alpha})"
                                            : ($ratio >= 0.65 ? "rgba(220, 38, 38, {$alpha})" : "rgba(234, 88, 12, {$alpha})");
                                        $fg = $ratio >= 0.5 && (int)$cnt > 0 ? '#ffffff' : 'inherit';
                                    ?>
                                    <div class="flex-fill text-center rounded-2 py-1 font-mono small fw-semibold"
                                         style="background: <?= $bg ?>; color: <?= $fg ?>; font-size: 0.75rem;">
                                        <?= (int)$cnt ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <h2 class="fw-bold text-uppercase small text-muted mb-2">Danh sách mẫu đã kiểm định trong lô (<?= count($items) ?>)</h2>
            <div class="table-responsive border rounded-3 mb-4">
                <table class="table table-modern mb-0 small">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Mã sản phẩm</th>
                            <th>Kết luận QC</th>
                            <th>Số lỗi</th>
                            <th>Tin cậy Max</th>
                            <th>Thời gian quét</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">Chưa có mẫu nào trong lô này.</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $idx => $it): ?>
                                <tr>
                                    <td class="font-mono"><?= $idx + 1 ?></td>
                                    <td class="fw-semibold font-mono"><?= htmlspecialchars((string)$it['product_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <?php if (($it['final_status'] ?? '') === 'OK'): ?>
                                            <span class="status-pill status-ok">OK</span>
                                        <?php elseif (($it['final_status'] ?? '') === 'DEFECT'): ?>
                                            <span class="status-pill status-defect">DEFECT</span>
                                        <?php else: ?>
                                            <span class="status-pill status-pending">PENDING</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-mono"><?= (int)($it['defect_count'] ?? 0) ?></td>
                                    <td class="font-mono"><?= ($it['confidence_score'] ?? null) !== null ? number_format((float)$it['confidence_score'] * 100, 1) . '%' : '--' ?></td>
                                    <td class="font-mono text-muted"><?= !empty($it['created_at']) ? date('d/m/Y H:i', strtotime((string)$it['created_at'])) : '--' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="row text-center mt-5 pt-3 small">
                <div class="col-6">
                    <div class="fw-bold">Nhân viên kiểm định (QC Operator)</div>
                    <div class="mt-5 text-muted">(Ký &amp; ghi rõ họ tên)</div>
                </div>
                <div class="col-6">
                    <div class="fw-bold">Trưởng nhóm duyệt (QC Lead)</div>
                    <div class="mt-5 text-muted">(Ký &amp; ghi rõ họ tên)</div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
