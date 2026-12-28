<?php
$company = $company ?? \App\Services\CompanySettingsService::get();
$batch = $batch ?? null;
$approvals = $approvals ?? [];
$publicUrl = $publicUrl ?? '';
$isLabelPrint = $isLabelPrint ?? false;
$qrImgUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . rawurlencode($publicUrl);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isLabelPrint ? 'In Tem QR Dán Kiện Hàng' : 'Chứng Nhận Chất Lượng Lô Hàng' ?> — <?= htmlspecialchars((string)$company['company_name'], ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #f1f5f9; font-family: system-ui, -apple-system, sans-serif; }
        .qr-sticker { max-width: 440px; border: 2px dashed #0f172a; border-radius: 14px; background: #fff; }
        .cert-card { max-width: 680px; border-radius: 16px; background: #fff; border: 1px solid #cbd5e1; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .qr-sticker, .cert-card { box-shadow: none !important; margin: 0 auto !important; }
        }
    </style>
</head>
<body class="p-3 p-md-4">

<div class="no-print text-center mb-3 d-flex justify-content-center gap-2">
    <button onclick="window.print()" class="btn btn-primary btn-sm px-3"><i class="bi bi-printer-fill me-1"></i>In Tem / Chứng Nhận</button>
    <?php if ($batch): ?>
        <a href="index.php?page=batch_detail&batch_no=<?= urlencode((string)$batch['batch_no']) ?>" class="btn btn-outline-secondary btn-sm">Quay lại Lô</a>
    <?php endif; ?>
</div>

<?php if (!$batch): ?>
    <div class="cert-card mx-auto p-4 text-center shadow-sm">
        <i class="bi bi-exclamation-triangle-fill text-danger fs-1"></i>
        <h4 class="mt-2 fw-bold">Không tìm thấy mã lô hàng</h4>
        <p class="text-muted small mb-0">Mã QR không tồn tại trong hệ thống chứng nhận chất lượng của <?= htmlspecialchars((string)$company['company_name'], ENT_QUOTES, 'UTF-8') ?>.</p>
    </div>
<?php elseif ($isLabelPrint): ?>
    <!-- TEM MÃ QR KHỔ NHỎ DÁN THẲNG LÊN KIỆN / CUỘN HÀNG -->
    <div class="qr-sticker mx-auto p-3 shadow-sm">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
            <div>
                <div class="fw-bold" style="font-size:0.85rem;"><?= htmlspecialchars((string)$company['company_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-muted" style="font-size:0.72rem;"><?= htmlspecialchars((string)$company['plant_name'], ENT_QUOTES, 'UTF-8') ?> · MST: <?= htmlspecialchars((string)$company['tax_code'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <span class="badge bg-success">QC VERIFIED</span>
        </div>
        <div class="row g-2 align-items-center">
            <div class="col-5 text-center">
                <img src="<?= htmlspecialchars($qrImgUrl, ENT_QUOTES, 'UTF-8') ?>"
                     alt="QR Chứng nhận Lô"
                     class="img-fluid border rounded p-1 bg-white"
                     onerror="this.style.display='none'; document.getElementById('qrOfflineBox').classList.remove('d-none');">
                <div id="qrOfflineBox" class="d-none border rounded p-2 bg-light font-monospace" style="font-size:0.7rem;">
                    <i class="bi bi-qr-code fs-2 d-block text-dark"></i>
                    <div><strong><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <div class="text-muted">Chế độ Offline</div>
                </div>
                <div class="text-muted mt-1" style="font-size:0.65rem;">Quét QR xem CoA online</div>
            </div>
            <div class="col-7 small">
                <div class="text-muted" style="font-size:0.7rem;">MÃ LÔ (LOT / BATCH)</div>
                <div class="fw-bold fs-5 font-monospace text-primary"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="mt-1"><strong>Sản phẩm:</strong> <?= htmlspecialchars((string)($batch['material_type'] ?? 'Thép tiêu chuẩn'), ENT_QUOTES, 'UTF-8') ?></div>
                <div><strong>Đơn PO:</strong> <?= htmlspecialchars((string)($batch['po_number'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></div>
                <div><strong>Chuyền/Ca:</strong> <?= htmlspecialchars((string)(($batch['production_line'] ?? '') . ' / ' . ($batch['shift_code'] ?? '')), ENT_QUOTES, 'UTF-8') ?></div>
                <div><strong>Trạng thái:</strong> <span class="badge <?= $batch['status'] === 'RELEASED' || $batch['status'] === 'COMPLETED' ? 'bg-success' : 'bg-warning text-dark' ?>"><?= htmlspecialchars(\App\Services\DefectTranslator::statusVi((string)$batch['status']), ENT_QUOTES, 'UTF-8') ?></span></div>
                <div class="text-muted mt-1" style="font-size:0.7rem;">Ngày xuất tem: <?= date('d/m/Y H:i') ?></div>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- TRANG CHỨNG NHẬN CÔNG KHAI CHO KHÁCH HÀNG QUÉT QR BẰNG ĐIỆN THOẠI -->
    <?php
    $total = (int)($batch['total_scanned'] ?? 0);
    $ok = (int)($batch['ok_count'] ?? 0);
    $passRate = $total > 0 ? round(($ok / $total) * 100, 1) : 100.0;
    $isReleased = in_array((string)$batch['status'], ['RELEASED', 'COMPLETED', 'CLOSED'], true);
    ?>
    <div class="cert-card mx-auto p-4 shadow-sm">
        <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
            <div>
                <div class="text-uppercase fw-bold text-primary small"><?= htmlspecialchars((string)$company['company_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-muted small"><?= htmlspecialchars((string)$company['plant_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-muted" style="font-size:0.78rem;"><?= htmlspecialchars((string)$company['address'], ENT_QUOTES, 'UTF-8') ?> · MST: <?= htmlspecialchars((string)$company['tax_code'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <span class="badge <?= $isReleased ? 'bg-success' : 'bg-warning text-dark' ?> fs-6 px-3 py-2">
                <?= $isReleased ? 'ĐẠT CHUẨN XUẤT XƯỞNG' : htmlspecialchars(\App\Services\DefectTranslator::statusVi((string)$batch['status']), ENT_QUOTES, 'UTF-8') ?>
            </span>
        </div>

        <h4 class="fw-bold mb-1">Chứng Nhận Chất Lượng Lô Hàng (e-CoA)</h4>
        <p class="text-muted small mb-3">Xác thực trực tuyến minh bạch cho đối tác &amp; khách hàng nhận hàng.</p>

        <div class="row g-3 mb-3 small">
            <div class="col-6">
                <div class="p-3 rounded-3 bg-light border">
                    <div class="text-muted">Mã Lô sản xuất</div>
                    <div class="fw-bold fs-5 font-monospace text-primary"><?= htmlspecialchars((string)$batch['batch_no'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
            <div class="col-6">
                <div class="p-3 rounded-3 bg-light border">
                    <div class="text-muted">Tỷ lệ đạt chuẩn QC</div>
                    <div class="fw-bold fs-5 font-monospace text-success"><?= $passRate ?>% <span class="fs-6 text-muted">(<?= $ok ?>/<?= $total ?>)</span></div>
                </div>
            </div>
            <div class="col-md-6"><strong>Tên lô / Vật liệu:</strong> <?= htmlspecialchars((string)($batch['batch_name'] ?: $batch['material_type'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="col-md-6"><strong>Đơn hàng (PO):</strong> <?= htmlspecialchars((string)($batch['po_number'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="col-md-6"><strong>Dây chuyền / Ca:</strong> <?= htmlspecialchars((string)(($batch['production_line'] ?? 'N/A') . ' / ' . ($batch['shift_code'] ?? 'N/A')), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="col-md-6"><strong>Nhà cung cấp phôi:</strong> <?= htmlspecialchars((string)($batch['supplier_name'] ?: 'Nội bộ'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>

        <?php if (!empty($approvals)): ?>
            <div class="p-3 rounded-3 border bg-light small mb-3">
                <div class="fw-bold mb-1"><i class="bi bi-pen-fill text-primary me-1"></i>Chữ ký điện tử phê duyệt xuất xưởng:</div>
                <?php foreach (array_slice($approvals, 0, 2) as $ap): ?>
                    <div>• <strong><?= htmlspecialchars((string)($ap['approver_name'] ?? 'QA Manager'), ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars((string)($ap['approval_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?>) — <?= htmlspecialchars((string)($ap['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center border-top pt-3 small text-muted">
            <div>Đại diện pháp lý: <strong><?= htmlspecialchars((string)$company['director_name'], ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div>Hotline QA: <strong><?= htmlspecialchars((string)$company['hotline'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        </div>
    </div>
<?php endif; ?>
</body>
</html>
