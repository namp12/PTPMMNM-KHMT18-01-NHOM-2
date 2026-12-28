<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Báo cáo 8D — <?= htmlspecialchars((string)$ncr['ncr_no'], ENT_QUOTES, 'UTF-8') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-4 bg-white text-dark">
<div class="container" style="max-width: 920px;">
    <?php $companyBrand = \App\Services\CompanySettingsService::get(); ?>
    <div class="d-flex justify-content-between align-items-center pb-2 mb-3 border-bottom small">
        <div>
            <div class="fw-bold text-uppercase text-primary"><?= htmlspecialchars((string)$companyBrand['company_name'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="text-muted"><?= htmlspecialchars((string)$companyBrand['plant_name'], ENT_QUOTES, 'UTF-8') ?> · MST: <?= htmlspecialchars((string)$companyBrand['tax_code'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="text-end text-muted">
            <div><?= htmlspecialchars((string)$companyBrand['address'], ENT_QUOTES, 'UTF-8') ?></div>
            <div>Hotline QA: <?= htmlspecialchars((string)$companyBrand['hotline'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>
    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
        <div>
            <div class="text-uppercase small fw-bold text-secondary">B2B QUALITY ASSURANCE — 8 DISCIPLINES (8D) PROBLEM SOLVING REPORT</div>
            <h1 class="h4 fw-bold mb-1">BÁO CÁO KHẮC PHỤC SỰ CỐ CHẤT LƯỢNG THEO CHUẨN 8D</h1>
            <div class="small font-monospace">Mã hồ sơ: <strong><?= htmlspecialchars((string)$ncr['ncr_no'], ENT_QUOTES, 'UTF-8') ?></strong> · Lô: <strong><?= htmlspecialchars((string)($ncr['batch_no'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></strong> · Mã SP: <strong><?= htmlspecialchars((string)($ncr['product_code'] ?: 'N/A'), ENT_QUOTES, 'UTF-8') ?></strong></div>
        </div>
        <div class="text-end">
            <span class="badge <?= $ncr['status'] === 'CLOSED' ? 'bg-success' : 'bg-danger' ?> fs-6"><?= htmlspecialchars((string)$ncr['status'], ENT_QUOTES, 'UTF-8') ?></span>
            <div class="mt-2 d-print-none"><button onclick="window.print()" class="btn btn-sm btn-dark">In / Xuất PDF 8D</button></div>
        </div>
    </div>

    <?php
        $containActions = array_filter($actions, static fn($a) => $a['action_type'] === 'CONTAINMENT');
        $correctiveActions = array_filter($actions, static fn($a) => $a['action_type'] === 'CORRECTIVE');
        $preventiveActions = array_filter($actions, static fn($a) => $a['action_type'] === 'PREVENTIVE');
        $verifyActions = array_filter($actions, static fn($a) => $a['action_type'] === 'VERIFICATION');
    ?>

    <table class="table table-bordered small align-middle">
        <tbody>
            <tr>
                <th class="table-light" style="width: 24%;">D1. Đội ngũ xử lý (Team)</th>
                <td>Người phát hiện: <strong><?= htmlspecialchars((string)($ncr['reporter_name'] ?: 'QC Operator'), ENT_QUOTES, 'UTF-8') ?></strong> · Chủ trì xử lý (Owner): <strong><?= htmlspecialchars((string)($ncr['owner_name'] ?: 'QC Lead'), ENT_QUOTES, 'UTF-8') ?></strong> · Hội đồng MRB &amp; QA Manager phê duyệt.</td>
            </tr>
            <tr>
                <th class="table-light">D2. Mô tả sự cố (Problem Description)</th>
                <td>
                    <div class="fw-bold"><?= htmlspecialchars((string)$ncr['title'], ENT_QUOTES, 'UTF-8') ?> (Mức độ: <?= htmlspecialchars((string)$ncr['severity'], ENT_QUOTES, 'UTF-8') ?>)</div>
                    <div><?= nl2br(htmlspecialchars((string)$ncr['description'], ENT_QUOTES, 'UTF-8')) ?></div>
                    <div class="text-muted mt-1 font-monospace">Mã lỗi: <?= htmlspecialchars((string)($ncr['defect_code'] ?: '—'), ENT_QUOTES, 'UTF-8') ?> · Tiêu chuẩn vi phạm: <?= htmlspecialchars((string)($ncr['violated_standard_code'] ?: 'STD-STEEL-PILOT-V1'), ENT_QUOTES, 'UTF-8') ?></div>
                </td>
            </tr>
            <tr>
                <th class="table-light">D3. Ngăn chặn tức thời &amp; Cách ly (Containment)</th>
                <td>
                    <div>Quyết định MRB: <strong><?= htmlspecialchars((string)$ncr['disposition'], ENT_QUOTES, 'UTF-8') ?></strong> · Vị trí cách ly: <code><?= htmlspecialchars((string)($ncr['quarantine_location'] ?: 'KHO-QUARANTINE-HOLD'), ENT_QUOTES, 'UTF-8') ?></code></div>
                    <?php foreach ($containActions as $ca): ?><div>• <?= htmlspecialchars((string)$ca['description'] . ' [' . $ca['status'] . ']', ENT_QUOTES, 'UTF-8') ?></div><?php endforeach; ?>
                </td>
            </tr>
            <tr>
                <th class="table-light">D4. Nguyên nhân gốc (Root Cause - 5 Whys)</th>
                <td><?= nl2br(htmlspecialchars((string)($ncr['root_cause'] ?: 'Đang thu thập dữ liệu phân tích 5-Whys / Ishikawa trên dây chuyền.'), ENT_QUOTES, 'UTF-8')) ?></td>
            </tr>
            <tr>
                <th class="table-light">D5. Hành động khắc phục (Corrective Actions)</th>
                <td>
                    <?php if (empty($correctiveActions)): ?>Chưa ghi nhận hành động khắc phục dài hạn.<?php endif; ?>
                    <?php foreach ($correctiveActions as $ca): ?><div>• <?= htmlspecialchars((string)$ca['description'] . ' (Owner: ' . ($ca['owner_name'] ?: 'QC') . ' — ' . $ca['status'] . ')', ENT_QUOTES, 'UTF-8') ?></div><?php endforeach; ?>
                </td>
            </tr>
            <tr>
                <th class="table-light">D6. Thẩm tra hiệu quả &amp; Rework Verification</th>
                <td>
                    <?php if (!empty($ncr['rework_inspection_id'])): ?>
                        <div>Hồ sơ quét lại sau Rework: <strong>#<?= (int)$ncr['rework_inspection_id'] ?></strong> — Kết quả: <strong><?= htmlspecialchars((string)($ncr['rework_verdict'] ?: $ncr['rework_final_status']), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    <?php endif; ?>
                    <?php foreach ($verifyActions as $va): ?><div>• <?= htmlspecialchars((string)$va['description'] . ' [' . $va['status'] . ']', ENT_QUOTES, 'UTF-8') ?></div><?php endforeach; ?>
                    <?php if (empty($ncr['rework_inspection_id']) && empty($verifyActions)): ?>Chờ thẩm tra thực tế trên lô kế tiếp.<?php endif; ?>
                </td>
            </tr>
            <tr>
                <th class="table-light">D7. Phòng ngừa tái diễn (Preventive Actions)</th>
                <td>
                    <?php if (empty($preventiveActions)): ?>Cập nhật mẫu lỗi vào tập Active Learning &amp; rà soát quy tắc `inspection_standards`.<?php endif; ?>
                    <?php foreach ($preventiveActions as $pa): ?><div>• <?= htmlspecialchars((string)$pa['description'] . ' [' . $pa['status'] . ']', ENT_QUOTES, 'UTF-8') ?></div><?php endforeach; ?>
                </td>
            </tr>
            <tr>
                <th class="table-light">D8. Phê duyệt đóng &amp; Chữ ký điện tử (Closure)</th>
                <td>
                    <?php if (empty($approvals)): ?>
                        <span class="text-danger">Hồ sơ chưa được QA Manager ký số đóng.</span>
                    <?php else: ?>
                        <?php foreach ($approvals as $ap): ?>
                            <div class="mb-1">
                                <strong><?= htmlspecialchars((string)$ap['approval_type'], ENT_QUOTES, 'UTF-8') ?></strong> bởi <?= htmlspecialchars((string)($ap['approver_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string)$ap['approved_at'], ENT_QUOTES, 'UTF-8') ?>)<br>
                                <em>"<?= htmlspecialchars((string)$ap['meaning_of_signature'], ENT_QUOTES, 'UTF-8') ?>"</em> — Nhận xét: <?= htmlspecialchars((string)$ap['comment'], ENT_QUOTES, 'UTF-8') ?><br>
                                <span class="font-monospace text-muted" style="font-size:0.75rem;">SHA-256 Chain Hash: <?= htmlspecialchars((string)$ap['signature_hash'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </td>
            </tr>
        </tbody>
    </table>
</div>
</body>
</html>
