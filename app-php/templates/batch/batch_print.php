<?php
$pageTitle = 'Biên bản Nghiệm thu Lô ' . (string)$batch['batch_no'];
ob_start();
$inspected = (int)($batch['inspected_count'] ?? 0);
$target = max(1, (int)($batch['target_quantity'] ?? 1));
$okCount = (int)($batch['ok_count'] ?? 0);
$defCount = (int)($batch['defect_count'] ?? 0);
$defRate = $inspected > 0 ? round(($defCount / $inspected) * 100, 1) : 0.0;
$batchStatus = (string)($batch['status'] ?? 'IN_PROGRESS');
$coaGate = $coaGate ?? ['eligible' => false, 'open_ncr_count' => 0, 'open_ncrs' => [], 'reasons' => []];
$coaEligible = !empty($coaGate['eligible']);
$coaSignature = $coaSignature ?? ($batch['coa_signature_hash'] ?? null);
$approvals = $approvals ?? [];
?>

<div class="mx-auto" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <div class="d-flex gap-2">
            <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-arrow-left"></i>
                <span>Quay lại QMS Lô</span>
            </a>
            <a href="index.php?page=batches" class="btn btn-outline-secondary btn-sm">Danh sách Lô</a>
        </div>
        <?php if ($coaEligible): ?>
            <button type="button" class="btn btn-success btn-sm px-4 fw-semibold d-inline-flex align-items-center gap-1" onclick="window.print()">
                <i class="bi bi-printer-fill"></i>
                <span>In Chứng nhận CoA / CoC (PDF)</span>
            </button>
        <?php else: ?>
            <span class="btn btn-danger btn-sm disabled px-3 fw-semibold">
                <i class="bi bi-lock-fill me-1"></i> Khóa phát hành CoA / CoC
            </span>
        <?php endif; ?>
    </div>

    <?php if (!$coaEligible): ?>
        <div class="qc-card border-danger shadow-sm">
            <div class="qc-card-header bg-danger text-white">
                <h2 class="qc-card-title text-white mb-0">
                    <i class="bi bi-shield-lock-fill me-1"></i>
                    <span>CỔNG CHẶN XUẤT XƯỞNG B2B (CoA / CoC RELEASE GATE BLOCKED)</span>
                </h2>
            </div>
            <div class="qc-card-body p-4">
                <p class="fw-semibold text-danger mb-2">
                    Hệ thống QMS đã chặn phát hành Giấy chứng nhận chất lượng xuất xưởng (CoA / CoC) cho lô <code class="font-mono"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?></code> vì chưa thỏa mãn điều kiện pháp lý B2B:
                </p>
                <ul class="small mb-3">
                    <?php foreach (($coaGate['reasons'] ?? []) as $rsn): ?>
                        <li class="mb-1 text-danger fw-semibold"><?= htmlspecialchars((string)$rsn, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>

                <?php if (!empty($coaGate['open_ncrs'])): ?>
                    <div class="p-3 border rounded-3 mb-3" style="background: rgba(220,38,38,0.05);">
                        <div class="small fw-bold mb-2">Danh sách hồ sơ NCR đang mở trên lô này (bắt buộc xử lý &amp; ký đóng trước khi cấp CoA):</div>
                        <?php foreach ($coaGate['open_ncrs'] as $oncr): ?>
                            <div class="d-flex justify-content-between align-items-center small border-bottom py-1">
                                <span>
                                    <code class="font-mono fw-bold"><?= htmlspecialchars((string)$oncr['ncr_no'], ENT_QUOTES, 'UTF-8') ?></code>
                                    · <?= htmlspecialchars((string)$oncr['title'], ENT_QUOTES, 'UTF-8') ?>
                                    (<span class="text-danger font-mono"><?= htmlspecialchars((string)$oncr['status'], ENT_QUOTES, 'UTF-8') ?></span> · MRB: <code><?= htmlspecialchars((string)$oncr['disposition'], ENT_QUOTES, 'UTF-8') ?></code>)
                                </span>
                                <a href="index.php?page=ncr" class="btn btn-outline-danger btn-sm py-0 px-2">Xử lý NCR &rarr;</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2">
                    <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="btn btn-primary btn-sm fw-semibold">
                        <i class="bi bi-pen me-1"></i>Tới trang QMS Lô để ký duyệt RELEASED
                    </a>
                    <a href="index.php?page=ncr" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-clipboard2-pulse me-1"></i>Quản lý &amp; Đóng NCR
                    </a>
                    <a href="index.php?page=suppliers" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-truck me-1"></i>Kiểm tra Nhà cung cấp (IQC)
                    </a>
                </div>
            </div>
        </div>
    <?php else: ?>
    <div class="qc-card">
        <div class="qc-card-body p-4 p-md-5">
            <?php $companyBrand = \App\Services\CompanySettingsService::get(); ?>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-2 mb-3 border-bottom" style="font-size:0.82rem;">
                <div>
                    <div class="fw-bold text-uppercase text-primary"><?= htmlspecialchars((string)$companyBrand['company_name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-muted"><?= htmlspecialchars((string)$companyBrand['plant_name'], ENT_QUOTES, 'UTF-8') ?> · MST: <?= htmlspecialchars((string)$companyBrand['tax_code'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-muted"><?= htmlspecialchars((string)$companyBrand['address'], ENT_QUOTES, 'UTF-8') ?> · Hotline: <?= htmlspecialchars((string)$companyBrand['hotline'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <a href="index.php?page=batch_qr_label&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" target="_blank" class="btn btn-outline-dark btn-sm no-print">
                    <i class="bi bi-qr-code me-1"></i>In Tem QR Dán Kiện
                </a>
            </div>
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 border-bottom pb-3 mb-4">
                <div>
                    <div class="page-eyebrow mb-1">CERTIFICATE OF ANALYSIS &amp; CONFORMANCE (CoA / CoC)</div>
                    <h1 class="h4 fw-bold mb-1">GIẤY CHỨNG NHẬN CHẤT LƯỢNG LÔ XUẤT XƯỞNG (B2B CoA / CoC)</h1>
                    <div class="text-muted small"> Xác thực tự động QMS · 0 Open NCR · Đã phê duyệt RELEASED</div>
                </div>
                <div class="text-md-end font-mono">
                    <div class="fw-bold">Số lô: <?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="small text-muted">Số PO: <?= htmlspecialchars((string)($batch['po_number'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="small text-muted">Cấp lúc: <?= htmlspecialchars((string)($batch['coa_issued_at'] ?? date('Y-m-d H:i:s')), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>

            <div class="p-3 rounded-3 border mb-4 small" style="background: var(--qc-surface-subtle);">
                <div class="row g-2">
                    <div class="col-md-4"><strong>Nhà cung cấp phôi (IQC):</strong> <?= htmlspecialchars((string)($batch['supplier_name'] ?: 'Nội bộ'), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="col-md-4"><strong>Mã cuộn phôi (Material Lot):</strong> <code class="font-mono"><?= htmlspecialchars((string)($batch['material_lot'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></code></div>
                    <div class="col-md-4"><strong>Kiểm soát NCR tồn đọng:</strong> <span class="text-success fw-bold font-mono">0 OPEN NCR (VERIFIED)</span></div>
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

            <?php if (!empty($coaSignature)): ?>
                <div class="p-3 rounded-3 border mt-4 small font-mono" style="background: var(--qc-surface-subtle);">
                    <div class="fw-bold text-success mb-1"><i class="bi bi-patch-check-fill me-1"></i>DẤU XÁC THỰC B2B HMAC-SHA256 &amp; CHỮ KÝ ĐIỆN TỬ (E-SIGNATURE):</div>
                    <div class="text-break">CoA HMAC-SHA256: <strong><?= htmlspecialchars((string)$coaSignature, ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <?php foreach ($approvals as $ap): ?>
                        <div class="text-muted mt-1">
                            &bull; [<?= htmlspecialchars((string)$ap['approval_type'], ENT_QUOTES, 'UTF-8') ?>]
                            Ký bởi <strong><?= htmlspecialchars((string)($ap['approver_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                            lúc <?= htmlspecialchars((string)$ap['signed_at'], ENT_QUOTES, 'UTF-8') ?>
                            · Hash: <code><?= htmlspecialchars(substr((string)($ap['signature_hash'] ?? ''), 0, 20), ENT_QUOTES, 'UTF-8') ?>...</code>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="row text-center mt-5 pt-3 small">
                <div class="col-6">
                    <div class="fw-bold">Trưởng ca kiểm định (QC Lead)</div>
                    <div class="mt-5 text-muted">(Ký &amp; ghi rõ họ tên)</div>
                </div>
                <div class="col-6">
                    <div class="fw-bold">Giám đốc Chất lượng (QA Manager)</div>
                    <div class="mt-5 text-muted">(Ký phê duyệt CoA/CoC &amp; Đóng dấu)</div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
