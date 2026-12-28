<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Biên bản Bàn giao Ca #<?= (int)$shift['id'] ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-4 bg-white text-dark">
<div class="container" style="max-width: 900px;">
    <?php $companyBrand = \App\Services\CompanySettingsService::get(); ?>
    <div class="d-flex justify-content-between align-items-center pb-2 mb-3 border-bottom small">
        <div>
            <div class="fw-bold text-uppercase text-primary"><?= htmlspecialchars((string)$companyBrand['company_name'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="text-muted"><?= htmlspecialchars((string)$companyBrand['plant_name'], ENT_QUOTES, 'UTF-8') ?> · MST: <?= htmlspecialchars((string)$companyBrand['tax_code'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="text-end text-muted">
            <div>Hotline QA: <?= htmlspecialchars((string)$companyBrand['hotline'], ENT_QUOTES, 'UTF-8') ?></div>
            <div>Đại diện: <?= htmlspecialchars((string)$companyBrand['director_name'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>
    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
        <div>
            <div class="text-uppercase small fw-bold text-secondary">QMS / MES FACTORY SHIFT HANDOVER REPORT</div>
            <h1 class="h4 fw-bold mb-1">BIÊN BẢN CHỐT SỔ &amp; BÀN GIAO CA SẢN XUẤT</h1>
            <div class="small">Ngày: <strong><?= htmlspecialchars((string)$shift['shift_date'], ENT_QUOTES, 'UTF-8') ?></strong> · Ca: <strong><?= htmlspecialchars((string)$shift['shift_code'], ENT_QUOTES, 'UTF-8') ?></strong> · Dây chuyền: <strong><?= htmlspecialchars((string)$shift['production_line'], ENT_QUOTES, 'UTF-8') ?></strong></div>
        </div>
        <div class="text-end">
            <span class="badge <?= $shift['station_status'] === 'LOCKED' ? 'bg-danger' : 'bg-warning text-dark' ?> fs-6"><?= htmlspecialchars((string)$shift['station_status'], ENT_QUOTES, 'UTF-8') ?></span>
            <div class="mt-2 d-print-none"><button onclick="window.print()" class="btn btn-sm btn-dark">In biên bản</button></div>
        </div>
    </div>

    <div class="row g-3 mb-4 text-center">
        <div class="col-3"><div class="border rounded p-2"><div class="small text-muted">Tổng sản lượng quét</div><div class="h4 fw-bold mb-0"><?= (int)($snapshot['total'] ?? 0) ?></div></div></div>
        <div class="col-3"><div class="border rounded p-2"><div class="small text-muted">Đạt chuẩn (OK)</div><div class="h4 fw-bold text-success mb-0"><?= (int)($snapshot['ok_count'] ?? 0) ?></div></div></div>
        <div class="col-3"><div class="border rounded p-2"><div class="small text-muted">Phát hiện Lỗi</div><div class="h4 fw-bold text-danger mb-0"><?= (int)($snapshot['defect_count'] ?? 0) ?></div></div></div>
        <div class="col-3"><div class="border rounded p-2"><div class="small text-muted">Golden Sample Đầu ca</div><div class="h6 fw-bold mb-0 mt-1"><?= (!empty($shift['golden_ok_passed']) && !empty($shift['golden_ng_passed'])) ? 'ĐẠT (OK+NG)' : 'CHƯA XÁC NHẬN' ?></div></div></div>
    </div>

    <h2 class="h6 fw-bold">1. Danh sách Lô đang tạm giữ (HOLD) cần bàn giao ca sau</h2>
    <table class="table table-sm table-bordered mb-4">
        <thead class="table-light"><tr><th>Mã Lô</th><th>Tên Lô / Vật liệu</th><th>Dây chuyền</th></tr></thead>
        <tbody>
            <?php if (empty($snapshot['hold_batches'])): ?><tr><td colspan="3" class="text-center text-muted">Không có lô nào đang bị HOLD.</td></tr><?php endif; ?>
            <?php foreach (($snapshot['hold_batches'] ?? []) as $hb): ?>
                <tr><td><code><?= htmlspecialchars((string)$hb['batch_no'], ENT_QUOTES, 'UTF-8') ?></code></td><td><?= htmlspecialchars((string)$hb['label'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)$hb['production_line'], ENT_QUOTES, 'UTF-8') ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2 class="h6 fw-bold">2. Hồ sơ NCR chưa đóng &amp; Cảnh báo Andon/OCAP</h2>
    <table class="table table-sm table-bordered mb-4">
        <thead class="table-light"><tr><th>Mã NCR</th><th>Tiêu đề</th><th>Mức độ</th><th>Trạng thái / MRB</th></tr></thead>
        <tbody>
            <?php if (empty($snapshot['open_ncrs'])): ?><tr><td colspan="4" class="text-center text-muted">0 NCR đang mở.</td></tr><?php endif; ?>
            <?php foreach (($snapshot['open_ncrs'] ?? []) as $on): ?>
                <tr><td><code><?= htmlspecialchars((string)$on['ncr_no'], ENT_QUOTES, 'UTF-8') ?></code></td><td><?= htmlspecialchars((string)$on['title'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)$on['severity'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)$on['status'] . ' / ' . $on['disposition'], ENT_QUOTES, 'UTF-8') ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="border rounded p-3 mb-4">
        <div class="fw-bold small mb-1">3. Ghi chú bàn giao của Trưởng ca:</div>
        <div><?= nl2br(htmlspecialchars((string)($shift['handover_notes'] ?: 'Không có ghi chú phát sinh.'), ENT_QUOTES, 'UTF-8')) ?></div>
        <?php if (!empty($shift['lock_signature_hash'])): ?>
            <div class="small text-muted font-monospace mt-2">E-Signature Lock Hash (SHA-256): <?= htmlspecialchars((string)$shift['lock_signature_hash'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
    </div>

    <div class="row text-center mt-5">
        <div class="col-6"><strong>TRƯỞNG CA GIAO</strong><div class="small text-muted">(Ký &amp; ghi rõ họ tên)</div><div class="mt-5 fw-semibold"><?= htmlspecialchars((string)($shift['locked_user_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div></div>
        <div class="col-6"><strong>TRƯỞNG CA NHẬN</strong><div class="small text-muted">(Ký &amp; ghi rõ họ tên)</div></div>
    </div>
</div>
</body>
</html>
