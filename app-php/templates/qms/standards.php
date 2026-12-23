<?php
$pageTitle = 'Tiêu chuẩn Kiểm tra & Business Rules';
ob_start();
$standards = $standards ?? [];
$defectCatalog = $defectCatalog ?? [];
$userRole = (string)($_SESSION['user']['role'] ?? 'qc_operator');
$canEdit = in_array($userRole, ['qc_lead', 'qa_manager', 'admin'], true);
$canApprove = in_array($userRole, ['qa_manager', 'admin'], true);
?>
<div x-data="{ showCreate: false }">
    <div class="page-header">
        <div>
            <div class="page-eyebrow"><i class="bi bi-rulers"></i><span>QMS / Inspection Standards &amp; Visual Boundary Guide</span></div>
            <h1 class="page-title">Tiêu Chuẩn Kiểm Tra &amp; Business Rules</h1>
            <p class="page-subtitle">Cấu hình ngưỡng lỗi, vùng cấm, chế độ lấy mẫu AQL/100% và hướng dẫn giới hạn trực quan (OK / Limit Sample / NG)</p>
        </div>
        <?php if ($canEdit): ?>
            <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 px-3" @click="showCreate = !showCreate">
                <i class="bi bi-plus-circle"></i><span>Tạo tiêu chuẩn mới</span>
            </button>
        <?php endif; ?>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <!-- PHÂN HỆ MÔ PHỎNG TÁC ĐỘNG TRƯỚC KHI ĐỔI TIÊU CHUẨN / NGƯỠNG MODEL (REPLAY & IMPACT SIMULATION) -->
    <div class="qc-card mb-4" style="border-top: 3px solid #6366f1;">
        <div class="qc-card-header flex-wrap gap-2">
            <div>
                <h2 class="qc-card-title mb-0"><i class="bi bi-Activity bi-cpu-fill text-primary"></i><span>Mô Phỏng Tác Động Trên Tập Dữ Liệu Lịch Sử Đã QC Duyệt (Replay &amp; Impact Simulation)</span></h2>
                <div class="small text-muted mt-1">Chạy đối chiếu thử nghiệm Tiêu chuẩn / Ngưỡng AI mới trên dữ liệu lịch sử để đo lường biến động <strong>Đạt &harr; Lỗi</strong>, <strong>Escape Rate (Lọt lỗi)</strong> và <strong>False Positive (Báo giả)</strong> trước khi QA Manager ký số ban hành</div>
            </div>
        </div>
        <div class="qc-card-body">
            <form method="POST" action="index.php?page=standards" class="row g-2 align-items-end">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="run_impact_simulation" value="1">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Bộ tiêu chuẩn thử nghiệm</label>
                    <select name="sim_standard_id" class="form-select form-select-sm font-mono">
                        <?php foreach ($standards as $sOpt): ?>
                            <option value="<?= (int)$sOpt['id'] ?>"><?= htmlspecialchars((string)$sOpt['standard_code'] . ' (' . $sOpt['status'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                        <option value="0">-- Cấu hình giả lập tùy chỉnh --</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Ngưỡng cắt AI (Conf)</label>
                    <input type="number" step="0.05" min="0.05" max="0.99" name="sim_ai_threshold" class="form-control form-control-sm font-mono" value="<?= htmlspecialchars((string)($_POST['sim_ai_threshold'] ?? '0.45'), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Ngưỡng UNCERTAIN</label>
                    <input type="number" step="0.05" min="0.05" max="0.99" name="sim_min_review_conf" class="form-control form-control-sm font-mono" placeholder="Theo tiêu chuẩn" value="<?= htmlspecialchars((string)($_POST['sim_min_review_conf'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-semibold">Max lỗi</label>
                    <input type="number" min="0" name="sim_max_defect_count" class="form-control form-control-sm font-mono" placeholder="Auto" value="<?= htmlspecialchars((string)($_POST['sim_max_defect_count'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Max diện tích (%)</label>
                    <input type="number" step="0.1" min="0.1" name="sim_max_area_pct" class="form-control form-control-sm font-mono" placeholder="Theo STD" value="<?= htmlspecialchars((string)($_POST['sim_max_area_pct'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                        <i class="bi bi-play-circle-fill me-1"></i>Chạy Mô phỏng
                    </button>
                </div>
            </form>

            <?php if (!empty($simulationReport)): ?>
                <?php $sim = $simulationReport; ?>
                <hr>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div class="small font-mono">
                        Kết quả Replay cho <strong><?= htmlspecialchars((string)$sim['standard_code'], ENT_QUOTES, 'UTF-8') ?></strong>
                        (AI Threshold = <code><?= number_format((float)$sim['ai_threshold'], 2) ?></code>)
                        trên <strong><?= (int)$sim['total_samples'] ?></strong> hồ sơ lịch sử (trong đó <strong><?= (int)$sim['human_verified_count'] ?></strong> mẫu đã có QC duyệt tay)
                    </div>
                    <span class="status-pill <?= str_starts_with((string)$sim['risk_advisory'], 'CẢNH BÁO') ? 'status-defect' : 'status-ok' ?> font-mono">
                        <?= htmlspecialchars((string)$sim['risk_advisory'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>

                <div class="row g-3 mb-3 text-center">
                    <div class="col-6 col-md-3">
                        <div class="p-3 border rounded-3 h-100" style="background: var(--qc-surface-subtle);">
                            <div class="small text-muted">Đổi từ ĐẠT &rarr; LỖI</div>
                            <div class="h4 fw-bold font-mono text-danger mb-0"><?= (int)$sim['ok_to_defect'] ?> SP</div>
                            <div class="small text-muted">Siết chặt hơn hiện tại</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 border rounded-3 h-100" style="background: var(--qc-surface-subtle);">
                            <div class="small text-muted">Đổi từ LỖI &rarr; ĐẠT</div>
                            <div class="h4 fw-bold font-mono text-success mb-0"><?= (int)$sim['defect_to_ok'] ?> SP</div>
                            <div class="small text-muted">Nới lỏng / trong Limit Sample</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 border rounded-3 h-100" style="background: var(--qc-surface-subtle);">
                            <div class="small text-muted">Tỷ lệ Lọt lỗi (Escape Rate)</div>
                            <div class="h5 fw-bold font-mono mb-0 <?= (float)$sim['delta_escape_pct'] > 0 ? 'text-danger' : 'text-success' ?>">
                                <?= number_format((float)$sim['current_escape_rate_pct'], 2) ?>% &rarr; <?= number_format((float)$sim['candidate_escape_pct'], 2) ?>%
                            </div>
                            <div class="small font-mono text-muted">&Delta; <?= ((float)$sim['delta_escape_pct'] >= 0 ? '+' : '') . number_format((float)$sim['delta_escape_pct'], 2) ?>%</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 border rounded-3 h-100" style="background: var(--qc-surface-subtle);">
                            <div class="small text-muted">Tỷ lệ Báo giả (False Positive)</div>
                            <div class="h5 fw-bold font-mono mb-0 <?= (float)$sim['delta_fp_pct'] > 0 ? 'text-warning' : 'text-success' ?>">
                                <?= number_format((float)$sim['current_fp_rate_pct'], 2) ?>% &rarr; <?= number_format((float)$sim['candidate_fp_pct'], 2) ?>%
                            </div>
                            <div class="small font-mono text-muted">&Delta; <?= ((float)$sim['delta_fp_pct'] >= 0 ? '+' : '') . number_format((float)$sim['delta_fp_pct'], 2) ?>% · Tự động hóa: <?= number_format((float)$sim['auto_decision_rate_pct'], 1) ?>%</div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($sim['changed_samples'])): ?>
                    <div class="small fw-semibold mb-1">Danh sách mẫu bị thay đổi phán quyết khi áp dụng cấu hình mới (<?= count($sim['changed_samples']) ?> mẫu tiêu biểu):</div>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-sm table-modern mb-0 small">
                            <thead>
                                <tr>
                                    <th>Mã SP / Lô</th>
                                    <th>Ground Truth QC</th>
                                    <th>Hiện tại &rarr; Mô phỏng</th>
                                    <th>QMS Verdict mới</th>
                                    <th>Max Conf</th>
                                    <th>Căn cứ quy tắc</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sim['changed_samples'] as $cs): ?>
                                    <tr>
                                        <td class="font-mono">
                                            <a href="index.php?page=inspection_detail&id=<?= (int)$cs['id'] ?>" class="fw-semibold text-decoration-none"><?= htmlspecialchars((string)$cs['product_code'], ENT_QUOTES, 'UTF-8') ?></a>
                                            <span class="text-muted">(<?= htmlspecialchars((string)$cs['batch_no'], ENT_QUOTES, 'UTF-8') ?>)</span>
                                        </td>
                                        <td class="font-mono">
                                            <?= htmlspecialchars((string)$cs['ground_truth'], ENT_QUOTES, 'UTF-8') ?>
                                            <?php if (!empty($cs['human_reviewed'])): ?><span class="badge bg-info-subtle text-info-emphasis border">QC Reviewed</span><?php endif; ?>
                                        </td>
                                        <td class="font-mono fw-bold">
                                            <span class="<?= $cs['old_status'] === 'OK' ? 'text-success' : 'text-danger' ?>"><?= htmlspecialchars((string)$cs['old_status'], ENT_QUOTES, 'UTF-8') ?></span>
                                            &rarr;
                                            <span class="<?= $cs['new_status'] === 'OK' ? 'text-success' : 'text-danger' ?>"><?= htmlspecialchars((string)$cs['new_status'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td><span class="badge bg-secondary-subtle text-body border font-mono"><?= htmlspecialchars((string)$cs['new_verdict'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td class="font-mono"><?= number_format((float)$cs['max_confidence'] * 100, 1) ?>%</td>
                                        <td class="text-muted"><?= htmlspecialchars((string)$cs['reason'], ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="small text-muted fst-italic">Không có sản phẩm nào bị đảo phán quyết giữa cấu hình hiện tại và cấu hình thử nghiệm này.</div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canEdit): ?>
        <div class="qc-card mb-4" x-show="showCreate" x-cloak style="border-top: 3px solid var(--qc-accent);">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-file-earmark-medical text-primary"></i><span>Khởi tạo phiên bản Tiêu chuẩn kiểm tra (DRAFT)</span></h2>
                <button type="button" class="btn-close" @click="showCreate = false"></button>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=standards" class="row g-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_standard" value="1">
                    <div class="col-md-3">
                        <label class="form-label">Mã tiêu chuẩn *</label>
                        <input class="form-control font-mono" name="standard_code" placeholder="STD-ALU-2026-V1" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tên tiêu chuẩn *</label>
                        <input class="form-control" name="title" placeholder="Tiêu chuẩn Bề mặt Nhôm Tấm 6061" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Mẫu mã SP (Pattern)</label>
                        <input class="form-control font-mono" name="product_pattern" value="ALU-*">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">Version</label>
                        <input class="form-control font-mono" name="version" value="1.0">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Chế độ Sampling</label>
                        <select class="form-select" name="sampling_mode">
                            <option value="INLINE_100">100% Inline</option>
                            <option value="AQL_LOT">Lot Sampling (AQL)</option>
                            <option value="TIGHTENED_100">Tightened 100%</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Số lỗi tối đa</label>
                        <input type="number" class="form-control font-mono" name="max_defect_count" value="0" min="0">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Diện tích tối đa (%)</label>
                        <input type="number" step="0.1" class="form-control font-mono" name="max_defect_area_pct" value="2.0">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Ngưỡng UNCERTAIN</label>
                        <input type="number" step="0.05" class="form-control font-mono" name="min_review_confidence" value="0.50">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Ngưỡng Auto-Decision (&ge;)</label>
                        <input type="number" step="0.05" class="form-control font-mono" name="auto_pass_confidence" value="0.85">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Ngưỡng HOLD Lô (% lỗi)</label>
                        <input type="number" step="0.5" class="form-control font-mono" name="hold_defect_rate_pct" value="10.0">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Visual Boundary Guide (OK / Limit Sample / NG)</label>
                        <textarea class="form-control" name="visual_guide_notes" rows="2" placeholder="Mô tả ranh giới trực quan cho QC đối chiếu..."></textarea>
                    </div>
                    <div class="col-12 text-end">
                        <button class="btn btn-primary btn-sm px-4 fw-semibold">Lưu bản nháp (DRAFT)</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach ($standards as $std): ?>
        <?php
            $st = (string)$std['status'];
            $pill = $st === 'ACTIVE' ? 'status-ok' : ($st === 'DRAFT' ? 'status-pending' : 'status-info');
        ?>
        <div class="qc-card mb-4">
            <div class="qc-card-header flex-wrap gap-2">
                <div>
                    <span class="font-mono fw-bold me-2"><?= htmlspecialchars((string)$std['standard_code'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="status-pill <?= $pill ?> font-mono"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge bg-secondary-subtle text-body border font-mono ms-1">v<?= htmlspecialchars((string)$std['version'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge bg-primary-subtle text-primary border font-mono ms-1">Pattern: <?= htmlspecialchars((string)$std['product_pattern'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge bg-info-subtle text-info-emphasis border font-mono ms-1"><?= htmlspecialchars((string)$std['sampling_mode'], ENT_QUOTES, 'UTF-8') ?></span>
                    <div class="small text-muted mt-1"><?= htmlspecialchars((string)($std['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="small font-mono text-muted">
                    Max lỗi: <strong><?= (int)$std['max_defect_count'] ?></strong> · Max diện tích: <strong><?= number_format((float)$std['max_defect_area_pct'], 2) ?>%</strong> ·
                    Band review: <strong><?= number_format((float)$std['min_review_confidence'], 2) ?>–<?= number_format((float)$std['auto_pass_confidence'], 2) ?></strong> ·
                    HOLD Lô: <strong>&gt;<?= number_format((float)$std['hold_defect_rate_pct'], 1) ?>%</strong>
                </div>
            </div>
            <div class="qc-card-body">
                <?php if (!empty($std['visual_guide_notes'])): ?>
                    <div class="p-3 rounded-3 mb-3 border" style="background: var(--qc-surface-subtle);">
                        <div class="small fw-semibold mb-1"><i class="bi bi-eye text-primary me-1"></i>Visual Boundary Guide (Hướng dẫn mẫu giới hạn):</div>
                        <div class="small text-muted"><?= nl2br(htmlspecialchars((string)$std['visual_guide_notes'], ENT_QUOTES, 'UTF-8')) ?></div>
                    </div>
                <?php endif; ?>

                <div class="table-responsive mb-3">
                    <table class="table table-sm table-modern mb-0">
                        <thead>
                            <tr>
                                <th>Lớp lỗi</th>
                                <th>Mức độ</th>
                                <th>Số lỗi cho phép</th>
                                <th>Diện tích đơn tối đa</th>
                                <th>Vùng cấm</th>
                                <th>Conf tối thiểu</th>
                                <th>Hành động khi vi phạm</th>
                                <th>Ghi chú Limit Sample</th>
                                <?php if ($canEdit): ?><th class="text-end">Xóa</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($std['rules'])): ?>
                                <tr><td colspan="9" class="text-center text-muted small py-2">Chưa có quy tắc chi tiết (áp dụng ngưỡng chung của tiêu chuẩn).</td></tr>
                            <?php else: ?>
                                <?php foreach ($std['rules'] as $r): ?>
                                    <tr>
                                        <td class="font-mono fw-semibold"><?= htmlspecialchars((string)$r['defect_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="status-pill <?= in_array($r['severity'], ['HIGH','CRITICAL'], true) ? 'status-defect' : 'status-pending' ?>"><?= htmlspecialchars((string)$r['severity'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td class="font-mono"><?= (int)$r['max_allowed_count'] ?></td>
                                        <td class="font-mono"><?= number_format((float)$r['max_single_area_pct'], 2) ?>%</td>
                                        <td class="font-mono"><?= htmlspecialchars((string)$r['forbidden_zone'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="font-mono"><?= number_format((float)$r['min_confidence'], 2) ?></td>
                                        <td><span class="badge bg-danger-subtle text-danger border font-mono"><?= htmlspecialchars((string)$r['violation_action'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td class="small text-muted"><?= htmlspecialchars((string)($r['visual_limit_note'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <?php if ($canEdit): ?>
                                            <td class="text-end">
                                                <form method="POST" action="index.php?page=standards" class="d-inline">
                                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                                    <input type="hidden" name="delete_rule" value="1">
                                                    <input type="hidden" name="rule_id" value="<?= (int)$r['id'] ?>">
                                                    <button class="btn btn-outline-danger btn-sm py-0 px-2" title="Xóa quy tắc">&times;</button>
                                                </form>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <?php if ($canEdit): ?>
                        <details>
                            <summary class="small text-primary fw-semibold" style="cursor:pointer">+ Thêm quy tắc lớp lỗi (Business Rule)</summary>
                            <form method="POST" action="index.php?page=standards" class="row g-2 mt-2 p-2 border rounded-3">
                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                <input type="hidden" name="add_rule" value="1">
                                <input type="hidden" name="standard_id" value="<?= (int)$std['id'] ?>">
                                <div class="col-md-2">
                                    <input class="form-control form-control-sm font-mono" name="defect_code" list="defect_codes_list" placeholder="crazing / *" required>
                                </div>
                                <div class="col-md-2">
                                    <select class="form-select form-select-sm" name="severity"><option>LOW</option><option>MEDIUM</option><option selected>HIGH</option><option>CRITICAL</option></select>
                                </div>
                                <div class="col-md-1">
                                    <input type="number" class="form-control form-control-sm font-mono" name="max_allowed_count" value="0" min="0" title="Số lỗi cho phép">
                                </div>
                                <div class="col-md-2">
                                    <input type="number" step="0.1" class="form-control form-control-sm font-mono" name="max_single_area_pct" value="1.5" title="Max % diện tích">
                                </div>
                                <div class="col-md-2">
                                    <select class="form-select form-select-sm" name="forbidden_zone">
                                        <option value="NONE">Không cấm vùng</option>
                                        <option value="ANY">Cấm toàn bề mặt</option>
                                        <option value="CENTER">Cấm vùng TÂM</option>
                                        <option value="BORDER">Cấm vùng RÌA</option>
                                        <option value="LEFT">Mép TRÁI</option>
                                        <option value="RIGHT">Mép PHẢI</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <select class="form-select form-select-sm" name="violation_action">
                                        <option value="QC_REVIEW">Bắt buộc QC Review</option>
                                        <option value="HOLD_BATCH">Tạm giữ lô (HOLD)</option>
                                        <option value="OPEN_NCR">Tự động mở NCR</option>
                                        <option value="SCRAP">Đề xuất SCRAP</option>
                                    </select>
                                </div>
                                <div class="col-md-9">
                                    <input class="form-control form-control-sm" name="visual_limit_note" placeholder="Ghi chú Limit Sample cho lỗi này...">
                                </div>
                                <div class="col-md-3 text-end">
                                    <button class="btn btn-outline-primary btn-sm w-100">Thêm Rule</button>
                                </div>
                            </form>
                        </details>
                    <?php endif; ?>

                    <?php if ($canApprove): ?>
                        <details>
                            <summary class="small text-success fw-semibold" style="cursor:pointer">
                                <i class="bi bi-pen"></i> Ký số E-Signature phê duyệt / thu hồi (QA Manager)
                            </summary>
                            <form method="POST" action="index.php?page=standards" class="mt-2 p-2 border rounded-3" style="min-width: 320px;">
                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                <input type="hidden" name="approve_standard" value="1">
                                <input type="hidden" name="standard_id" value="<?= (int)$std['id'] ?>">
                                <select class="form-select form-select-sm mb-1" name="target_status">
                                    <option value="ACTIVE" <?= $st !== 'ACTIVE' ? 'selected' : '' ?>>Phát hành hiệu lực (ACTIVE)</option>
                                    <option value="RETIRED" <?= $st === 'ACTIVE' ? 'selected' : '' ?>>Thu hồi / Ngưng hiệu lực (RETIRED)</option>
                                </select>
                                <input class="form-control form-control-sm mb-1" name="meaning_of_signature" value="Tôi (QA Manager) phê duyệt ban hành tiêu chuẩn kiểm tra chất lượng này." required>
                                <input class="form-control form-control-sm mb-1" name="approval_comment" placeholder="Nhận xét phê duyệt..." required>
                                <div class="input-group input-group-sm">
                                    <input type="password" class="form-control" name="esign_password" placeholder="Mật khẩu xác thực E-Signature" required>
                                    <button class="btn btn-success fw-semibold">Ký duyệt</button>
                                </div>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <datalist id="defect_codes_list">
        <option value="*"></option>
        <?php foreach ($defectCatalog as $dc): ?>
            <option value="<?= htmlspecialchars((string)$dc['code'], ENT_QUOTES, 'UTF-8') ?>"></option>
        <?php endforeach; ?>
    </datalist>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
