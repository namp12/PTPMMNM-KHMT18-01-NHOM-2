<?php
$pageTitle = 'Vận hành Ca, Golden Sample, Khóa sổ Ca & Cảnh báo Andon/OCAP';
ob_start();
$shifts = $shifts ?? [];
$amendments = $amendments ?? [];
$ocapAlerts = $ocapAlerts ?? [];
$userRole = (string)($_SESSION['user']['role'] ?? 'qc_operator');
$canLead = in_array($userRole, ['qc_lead', 'qa_manager', 'admin'], true);
$canQa = in_array($userRole, ['qa_manager', 'admin'], true);
?>
<div class="page-header">
    <div>
        <div class="page-eyebrow"><i class="bi bi-shield-lock"></i><span>Quản trị Ca Sản xuất, Mẫu Chuẩn Đầu Ca, Khóa Sổ &amp; Dừng Chuyền</span></div>
        <h1 class="page-title">Vận Hành Ca, Khóa Sổ Ca &amp; Cảnh Báo Dừng Chuyền (Andon)</h1>
        <p class="page-subtitle">Kiểm tra <strong>Mẫu chuẩn đầu ca</strong>, chốt sổ đóng băng cuối ca, duyệt phiếu yêu cầu điều chỉnh và xử lý cảnh báo dừng chuyền / chống gian lận</p>
    </div>
</div>

<?php if (!empty($message)): ?><div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

<!-- PHẦN 1: Mở Ca mới & Kiểm tra Golden Sample đầu ca -->
<div class="qc-card mb-4">
    <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-calendar-check text-primary"></i><span>1. Mở Phiên Ca Sản Xuất &amp; Xác Nhận Golden Sample Đầu Ca</span></h2></div>
    <div class="qc-card-body">
        <form method="POST" action="index.php?page=shifts" class="row g-2 align-items-end mb-3">
            <?= \App\Services\SecurityHelper::csrfField() ?>
            <input type="hidden" name="open_shift" value="1">
            <div class="col-md-3">
                <label class="form-label small">Ngày sản xuất</label>
                <input type="date" name="shift_date" class="form-control form-control-sm font-mono" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Ca làm việc</label>
                <select name="shift_code" class="form-select form-select-sm">
                    <option value="CA-SANG">Ca Sáng (06:00 - 14:00)</option>
                    <option value="CA-CHIEU">Ca Chiều (14:00 - 22:00)</option>
                    <option value="CA-DEM">Ca Đêm (22:00 - 06:00)</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Dây chuyền / Trạm Camera</label>
                <input type="text" name="production_line" class="form-control form-control-sm font-mono" value="LINE-STEEL-01" required>
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100 fw-semibold">+ Mở Phiên Ca</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-sm table-modern align-middle mb-0">
                <thead>
                    <tr>
                        <th>Ngày / Ca / Chuyền</th>
                        <th>Golden Sample Đầu Ca</th>
                        <th>Trạng thái Trạm</th>
                        <th>Chữ ký Khóa sổ</th>
                        <th class="text-end">Thao tác Ca &amp; Bàn giao</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($shifts)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Chưa có phiên ca nào. Hãy bấm "+ Mở Phiên Ca" ở trên.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($shifts as $sh): ?>
                        <?php $st = (string)$sh['station_status']; ?>
                        <tr>
                            <td class="font-mono small">
                                <strong><?= htmlspecialchars((string)$sh['shift_date'], ENT_QUOTES, 'UTF-8') ?></strong> · <?= htmlspecialchars((string)$sh['shift_code'], ENT_QUOTES, 'UTF-8') ?>
                                <div class="text-muted"><?= htmlspecialchars((string)$sh['production_line'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td class="small">
                                Mẫu Đạt: <span class="<?= !empty($sh['golden_ok_passed']) ? 'text-success fw-bold' : 'text-danger' ?>"><?= !empty($sh['golden_ok_passed']) ? 'Đạt chuẩn' : 'Chưa thử' ?></span>
                                · Mẫu Lỗi: <span class="<?= !empty($sh['golden_ng_passed']) ? 'text-success fw-bold' : 'text-danger' ?>"><?= !empty($sh['golden_ng_passed']) ? 'Đã bắt lỗi' : 'Chưa thử' ?></span>
                            </td>
                            <td>
                                <span class="status-pill <?= $st === 'STATION_READY' ? 'status-ok' : ($st === 'LOCKED' ? 'status-defect' : 'status-pending') ?>">
                                    <?= htmlspecialchars(\App\Services\DefectTranslator::statusVi($st), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td class="small font-mono text-muted">
                                <?php if ($st === 'LOCKED'): ?>
                                    <div><i class="bi bi-lock-fill text-danger"></i> <?= htmlspecialchars((string)($sh['locked_user_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                    <div style="font-size:0.7rem;">#<?= htmlspecialchars(substr((string)$sh['lock_signature_hash'], 0, 14), ENT_QUOTES, 'UTF-8') ?>...</div>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                    <?php if ($st !== 'LOCKED'): ?>
                                        <form method="POST" action="index.php?page=shifts" class="m-0">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="run_golden_sample" value="1">
                                            <input type="hidden" name="shift_id" value="<?= (int)$sh['id'] ?>">
                                            <button class="btn btn-outline-success btn-sm fw-semibold" title="Chạy kiểm chuẩn 1 mẫu OK + 1 mẫu NG đầu ca">
                                                <i class="bi bi-bullseye"></i> Test Golden Sample
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="index.php?page=shift_handover_print&id=<?= (int)$sh['id'] ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                                        <i class="bi bi-printer"></i> In Bàn giao Ca
                                    </a>
                                </div>
                                <?php if ($canLead && $st !== 'LOCKED'): ?>
                                    <details class="text-start mt-1">
                                        <summary class="small text-danger fw-semibold" style="cursor:pointer"><i class="bi bi-lock"></i> Khóa sổ cuối ca (Shift Lock)</summary>
                                        <form method="POST" action="index.php?page=shifts" class="mt-1 p-2 border rounded-2" style="min-width: 280px;">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="lock_shift" value="1">
                                            <input type="hidden" name="shift_id" value="<?= (int)$sh['id'] ?>">
                                            <input type="text" name="handover_notes" class="form-control form-control-sm mb-1" placeholder="Ghi chú bàn giao ca sau..." required>
                                            <div class="input-group input-group-sm">
                                                <input type="password" name="esign_password" class="form-control" placeholder="Mật khẩu ký khóa ca" required>
                                                <button class="btn btn-danger fw-semibold">Ký Khóa Ca</button>
                                            </div>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- PHẦN 2: Cảnh báo Andon / OCAP & Chống gian lận Anti-Bypass -->
    <div class="col-lg-7" id="ocap">
        <div class="qc-card h-100" style="border-top: 3px solid var(--qc-defect);">
            <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-megaphone-fill text-danger"></i><span>2. Cảnh Báo Dừng Chuyền (Andon / OCAP) &amp; Anti-Bypass</span></h2></div>
            <div class="qc-card-body small">
                <?php if (empty($ocapAlerts)): ?>
                    <p class="text-muted mb-0">Không có cảnh báo bất thường hoặc gian lận nào. Dây chuyền ổn định.</p>
                <?php else: ?>
                    <?php
                        $ruleViMap = [
                            'CONSECUTIVE_DEFECTS'   => '3 lỗi liên tiếp',
                            'SPATIAL_REPEAT_DEFECT' => 'Lặp lỗi cùng vị trí',
                            'DUPLICATE_SHA256_SPOOF'=> 'Chống tải ảnh trùng',
                            'RUBBER_STAMP_OVERRIDE' => 'Bấm đạt hàng loạt bất thường',
                        ];
                    ?>
                    <?php foreach ($ocapAlerts as $al): ?>
                        <div class="p-3 border rounded-3 mb-2" style="background: <?= $al['status'] === 'ACTIVE' ? 'rgba(220,38,38,0.06)' : 'transparent' ?>;">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-2">
                                <div>
                                    <span class="font-mono fw-bold"><?= htmlspecialchars((string)$al['alert_code'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="status-pill <?= $al['severity'] === 'ANDON_STOP' ? 'status-defect' : 'status-pending' ?> ms-1"><?= htmlspecialchars(\App\Services\DefectTranslator::statusVi((string)$al['severity']), ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="badge bg-secondary-subtle text-body border ms-1"><?= htmlspecialchars($ruleViMap[$al['rule_type']] ?? (string)$al['rule_type'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <span class="badge <?= $al['status'] === 'RESOLVED' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>"><?= htmlspecialchars(\App\Services\DefectTranslator::statusVi((string)$al['status']), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="mb-2"><?= htmlspecialchars((string)$al['details'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php if ($canLead && $al['status'] !== 'RESOLVED'): ?>
                                <form method="POST" action="index.php?page=shifts" class="d-flex gap-2 mt-2">
                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                    <input type="hidden" name="resolve_ocap" value="1">
                                    <input type="hidden" name="alert_id" value="<?= (int)$al['id'] ?>">
                                    <input type="hidden" name="alert_status" value="RESOLVED">
                                    <input type="text" name="resolution_note" class="form-control form-control-sm" placeholder="Nhập nguyên nhân &amp; biện pháp khắc phục để mở lại chuyền..." required>
                                    <button class="btn btn-success btn-sm text-nowrap fw-semibold">Xác nhận mở chuyền</button>
                                </form>
                            <?php elseif (!$canLead && $al['status'] !== 'RESOLVED'): ?>
                                <div class="text-warning-emphasis bg-warning-subtle border rounded-2 px-2 py-1 mt-1" style="font-size: 0.8rem;">
                                    <i class="bi bi-lock-fill me-1"></i>Đang đăng nhập bằng quyền <strong>Nhân viên QC</strong> — Hãy chuyển sang tài khoản <strong>Trưởng nhóm QC (<code>qc_lead</code>)</strong> hoặc <strong>Quản trị (<code>admin</code>)</strong> để xác nhận khắc phục &amp; gỡ lệnh dừng chuyền.
                                </div>
                            <?php elseif (!empty($al['resolution_note'])): ?>
                                <div class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>Đã xử lý: <?= htmlspecialchars((string)$al['resolution_note'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- PHẦN 3: Phiếu Yêu cầu Điều chỉnh sau Khóa sổ Ca (Amendment Requests) -->
    <div class="col-lg-5">
        <div class="qc-card h-100">
            <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-file-earmark-lock2 text-warning"></i><span>3. Phiếu Điều Chỉnh Sau Khóa Ca (Amendments)</span></h2></div>
            <div class="qc-card-body small">
                <?php if (empty($amendments)): ?>
                    <p class="text-muted mb-0">Chưa có phiếu yêu cầu điều chỉnh dữ liệu sau khóa sổ ca.</p>
                <?php else: ?>
                    <?php foreach ($amendments as $am): ?>
                        <div class="p-2 border rounded-2 mb-2">
                            <div class="d-flex justify-content-between">
                                <strong class="font-mono">Hồ sơ #<?= (int)$am['inspection_id'] ?> (<?= htmlspecialchars((string)$am['product_code'], ENT_QUOTES, 'UTF-8') ?>)</strong>
                                <span class="status-pill <?= $am['status'] === 'APPROVED' ? 'status-ok' : ($am['status'] === 'REJECTED' ? 'status-defect' : 'status-pending') ?> font-mono"><?= htmlspecialchars((string)$am['status'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="text-muted">Đề xuất đổi: <code><?= htmlspecialchars((string)$am['current_status'], ENT_QUOTES, 'UTF-8') ?> &rarr; <?= htmlspecialchars((string)$am['proposed_status'], ENT_QUOTES, 'UTF-8') ?></code> · bởi <?= htmlspecialchars((string)($am['requester_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="my-1">Lý do: <?= htmlspecialchars((string)$am['reason'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php if ($canQa && $am['status'] === 'PENDING'): ?>
                                <form method="POST" action="index.php?page=shifts" class="mt-1">
                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                    <input type="hidden" name="decide_amendment" value="1">
                                    <input type="hidden" name="amendment_id" value="<?= (int)$am['id'] ?>">
                                    <div class="row g-1">
                                        <div class="col-4">
                                            <select name="decision" class="form-select form-select-sm"><option value="APPROVED">DUYỆT</option><option value="REJECTED">TỪ CHỐI</option></select>
                                        </div>
                                        <div class="col-8"><input name="decision_comment" class="form-control form-control-sm" placeholder="Ý kiến QA Manager..." required></div>
                                        <div class="col-12">
                                            <div class="input-group input-group-sm">
                                                <input type="password" name="esign_password" class="form-control" placeholder="Mật khẩu QA Manager" required>
                                                <button class="btn btn-primary">Ký duyệt</button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
