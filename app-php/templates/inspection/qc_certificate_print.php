<?php
$pageTitle = 'Phiếu Kiểm Định #' . (int)$inspection['id'];
ob_start();
$normalizedDefects = $normalizedDefects ?? [];
$defects = $defects ?? [];
?>

<div class="mx-auto" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <a href="index.php?page=inspection_detail&id=<?= (int)$inspection['id'] ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Quay lại chi tiết</span>
        </a>
        <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold d-inline-flex align-items-center gap-1" onclick="window.print()">
            <i class="bi bi-printer-fill"></i>
            <span>In phiếu / Lưu PDF</span>
        </button>
    </div>

    <div class="qc-card">
        <div class="qc-card-body p-4 p-md-5">
            <!-- Header -->
            <?php $companyBrand = \App\Services\CompanySettingsService::get(); ?>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-2 mb-3 border-bottom small">
                <div>
                    <div class="fw-bold text-uppercase text-primary"><?= htmlspecialchars((string)$companyBrand['company_name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-muted"><?= htmlspecialchars((string)$companyBrand['plant_name'], ENT_QUOTES, 'UTF-8') ?> · MST: <?= htmlspecialchars((string)$companyBrand['tax_code'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="text-md-end text-muted">
                    <div><?= htmlspecialchars((string)$companyBrand['address'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div>Hotline QA: <?= htmlspecialchars((string)$companyBrand['hotline'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 border-bottom pb-3 mb-4">
                <div>
                    <div class="page-eyebrow mb-1">Phát hiện Khuyết tật Bề mặt QC</div>
                    <h1 class="h4 fw-bold mb-1">PHIẾU KIỂM ĐỊNH CHẤT LƯỢNG BỀ MẶT</h1>
                    <div class="text-muted small">Đề tài 23 (FIT4111) · Kiểm định tự động YOLOv8</div>
                </div>
                <div class="text-md-end font-mono">
                    <div class="fw-bold">Mã phiếu: #QC-<?= str_pad((string)$inspection['id'], 5, '0', STR_PAD_LEFT) ?></div>
                    <div class="small text-muted">Ngày in: <?= date('d/m/Y H:i') ?></div>
                </div>
            </div>

            <!-- Metadata -->
            <div class="row g-3 mb-4 small">
                <div class="col-6 col-md-3">
                    <div class="text-muted">Mã sản phẩm</div>
                    <div class="fw-bold fs-6 font-mono"><?= htmlspecialchars((string)$inspection['product_code'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Mã lô sản xuất</div>
                    <div class="fw-bold font-mono"><?= htmlspecialchars((string)($inspection['batch_no'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Mô hình AI</div>
                    <div class="fw-semibold font-mono"><code><?= htmlspecialchars((string)($inspection['model_version'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></code></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Kết luận cuối (QC)</div>
                    <div class="mt-1">
                        <?php if (($inspection['final_status'] ?? '') === 'OK'): ?>
                            <span class="status-pill status-ok">ĐẠT CHUẨN (OK)</span>
                        <?php elseif (($inspection['final_status'] ?? '') === 'DEFECT'): ?>
                            <span class="status-pill status-defect">KHÔNG ĐẠT (DEFECT)</span>
                        <?php else: ?>
                            <span class="status-pill status-pending">CHƯA CHẤM</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Side-by-side images -->
            <div class="row g-3 mb-4">
                <div class="col-6">
                    <div class="border rounded-3 p-2 text-center" style="background: var(--qc-surface-subtle);">
                        <div class="small fw-bold font-mono mb-2">Ảnh bề mặt gốc</div>
                        <img src="<?= htmlspecialchars((string)$inspection['original_image'], ENT_QUOTES, 'UTF-8') ?>" class="img-fluid rounded" style="max-height: 260px; object-fit: contain;" alt="Original">
                    </div>
                </div>
                <div class="col-6">
                    <div class="border rounded-3 p-2 text-center" style="background: var(--qc-surface-subtle);">
                        <div class="small fw-bold font-mono mb-2">Ảnh khoanh vùng AI</div>
                        <?php if (!empty($inspection['result_image'])): ?>
                            <img src="<?= htmlspecialchars((string)$inspection['result_image'], ENT_QUOTES, 'UTF-8') ?>" class="img-fluid rounded" style="max-height: 260px; object-fit: contain;" alt="AI Result">
                        <?php else: ?>
                            <div class="text-muted small py-5">Chưa có ảnh kết quả AI</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Defects table -->
            <h2 class="fw-bold text-uppercase small text-muted mb-2">Chi tiết khuyết tật ghi nhận</h2>
            <?php if (!empty($normalizedDefects)): ?>
                <div class="table-responsive border rounded-3 mb-4">
                    <table class="table table-modern mb-0 small">
                        <thead>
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
                                <?php
                                    $pCode = (string)($nd['defect_code'] ?? '');
                                    $pVi = !empty($nd['display_name_vi']) && strtolower((string)$nd['display_name_vi']) !== strtolower($pCode)
                                        ? (string)$nd['display_name_vi']
                                        : \App\Services\DefectTranslator::toVietnamese($pCode);
                                ?>
                                <tr>
                                    <td class="fw-bold font-mono"><?= htmlspecialchars($pCode, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($pVi, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="font-mono"><?= number_format((float)$nd['confidence'] * 100, 1) ?>%</td>
                                    <td class="font-mono"><?= number_format((int)$nd['area_px']) ?></td>
                                    <td><?= !empty($nd['is_false_positive']) ? 'Dương tính giả' : 'Lỗi thực tế' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif (!empty($defects)): ?>
                <div class="table-responsive border rounded-3 mb-4">
                    <table class="table table-modern mb-0 small">
                        <thead>
                            <tr><th>#</th><th>Tên lỗi tiếng Việt</th><th>Mã kỹ thuật</th><th>Độ tin cậy</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($defects as $idx => $d): ?>
                                <?php
                                    $dCode = (string)($d['defect_type'] ?? 'unknown');
                                    $dVi = !empty($d['defect_type_vi'])
                                        ? (string)$d['defect_type_vi']
                                        : \App\Services\DefectTranslator::toVietnamese($dCode);
                                ?>
                                <tr>
                                    <td class="font-mono"><?= $idx + 1 ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($dVi, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="font-mono"><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="font-mono"><?= isset($d['confidence']) ? number_format((float)$d['confidence'] * 100, 1) . '%' : '--' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="small text-muted fst-italic mb-4">Không phát hiện khuyết tật bề mặt.</p>
            <?php endif; ?>

            <div class="mb-4 small">
                <strong>Nhận xét &amp; Ghi chú QC:</strong>
                <div class="p-3 border rounded-3 mt-1" style="background: var(--qc-surface-subtle);">
                    <?= nl2br(htmlspecialchars((string)($inspection['operator_note'] ?: 'Không có ghi chú.'), ENT_QUOTES, 'UTF-8')) ?>
                </div>
            </div>

            <?php if (!empty($diagnostics)): ?>
                <div class="row g-2 mb-4 small font-mono">
                    <div class="col-md-4">
                        <div class="p-2 border rounded-3">Mức độ nghiêm trọng: <strong><?= htmlspecialchars((string)$diagnostics['severity_grade'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-2 border rounded-3">Mật độ diện tích lỗi: <strong><?= number_format((float)$diagnostics['coverage_pct'], 2) ?>%</strong></div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-2 border rounded-3">Hướng xử lý: <strong><?= htmlspecialchars((string)$diagnostics['recommended_action'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Cryptographic HMAC-SHA256 Anti-Tamper Verification Stamp -->
            <?php
                $certSignature = $certSignature ?? \App\Services\SecurityHelper::signInspectionCertificate($inspection);
                $verifyRelUrl = 'index.php?page=verify_certificate&id=' . (int)$inspection['id'] . '&sig=' . urlencode($certSignature);
                $bits = '';
                foreach (str_split($certSignature) as $hexCh) {
                    $bits .= str_pad(base_convert($hexCh, 16, 2), 4, '0', STR_PAD_LEFT);
                }
            ?>
            <div class="p-3 border rounded-3 d-flex align-items-center justify-content-between flex-wrap gap-3 mb-2" style="background: var(--qc-surface-subtle);">
                <div class="d-flex align-items-center gap-3">
                    <!-- Self-contained deterministic 11x11 SVG matrix badge (works offline under strict CSP) -->
                    <svg width="68" height="68" viewBox="0 0 11 11" xmlns="http://www.w3.org/2000/svg" class="border rounded bg-white p-1 flex-shrink-0" aria-label="Mã ma trận xác thực HMAC">
                        <rect width="11" height="11" fill="#ffffff"/>
                        <rect x="0" y="0" width="3" height="3" fill="#0f172a"/>
                        <rect x="1" y="1" width="1" height="1" fill="#ffffff"/>
                        <rect x="8" y="0" width="3" height="3" fill="#0f172a"/>
                        <rect x="9" y="1" width="1" height="1" fill="#ffffff"/>
                        <rect x="0" y="8" width="3" height="3" fill="#0f172a"/>
                        <rect x="1" y="9" width="1" height="1" fill="#ffffff"/>
                        <?php
                            $bitIdx = 0;
                            for ($ry = 0; $ry < 11; $ry++) {
                                for ($cx = 0; $cx < 11; $cx++) {
                                    $inFinder = ($cx < 4 && $ry < 4) || ($cx > 6 && $ry < 4) || ($cx < 4 && $ry > 6);
                                    if ($inFinder) continue;
                                    $on = ($bits[$bitIdx % strlen($bits)] ?? '0') === '1';
                                    $bitIdx++;
                                    if ($on) {
                                        echo '<rect x="' . $cx . '" y="' . $ry . '" width="1" height="1" fill="#0f172a"/>';
                                    }
                                }
                            }
                        ?>
                    </svg>
                    <div class="small">
                        <div class="fw-bold"><i class="bi bi-patch-check-fill text-success me-1"></i>Chữ ký số chống giả mạo (HMAC-SHA256)</div>
                        <div class="font-mono text-muted">Signature: <code><?= htmlspecialchars($certSignature, ENT_QUOTES, 'UTF-8') ?></code></div>
                        <div class="small text-muted">Mọi thay đổi trên Mã SP, Lô, Kết luận QC hoặc Số lỗi sẽ làm chữ ký mất hiệu lực.</div>
                    </div>
                </div>
                <a href="<?= htmlspecialchars($verifyRelUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-success btn-sm no-print font-mono">
                    <i class="bi bi-shield-lock me-1"></i>Kiểm tra hiệu lực phiếu
                </a>
            </div>

            <!-- Signatures -->
            <div class="row text-center mt-5 pt-3 small">
                <div class="col-6">
                    <div class="fw-bold">Nhân viên kiểm định (QC Operator)</div>
                    <div class="text-muted mt-1"><?= htmlspecialchars((string)($inspection['operator_name'] ?? 'Hệ thống'), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="mt-5 text-muted">(Ký &amp; ghi rõ họ tên)</div>
                </div>
                <div class="col-6">
                    <div class="fw-bold">Trưởng nhóm duyệt (QC Lead)</div>
                    <div class="text-muted mt-1"><?= htmlspecialchars((string)($inspection['reviewer_name'] ?? 'Chờ xác nhận'), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="mt-5 text-muted">(Ký &amp; ghi rõ họ tên)</div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
