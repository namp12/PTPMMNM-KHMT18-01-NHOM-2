<?php
$pageTitle = 'NCR, MRB & CAPA (Phê duyệt 3 cấp)';
ob_start();
$ncrs = $ncrs ?? [];
$users = $users ?? [];
$statuses = \App\Models\NcrModel::STATUSES;
$dispositions = \App\Models\NcrModel::DISPOSITIONS;
$linkedInspectionId = (int)($_GET['inspection_id'] ?? 0);
$prefillInspection = $prefillInspection ?? null;
$userRole = (string)($_SESSION['user']['role'] ?? 'qc_operator');
$isLeadUp = in_array($userRole, ['qc_lead', 'qa_manager', 'admin'], true);
$isQaUp = in_array($userRole, ['qa_manager', 'admin'], true);
?>
<div class="page-header">
    <div>
        <div class="page-eyebrow"><i class="bi bi-clipboard2-pulse"></i><span>Quản lý Sự cố Không phù hợp (NCR), Xử lý MRB &amp; Khắc phục CAPA</span></div>
        <h1 class="page-title">Quản Lý Hồ Sơ Lỗi (NCR), MRB &amp; CAPA</h1>
        <p class="page-subtitle">Phân vai 3 cấp: <strong>Nhân viên QC</strong> (báo cáo/sửa lại) &rarr; <strong>Trưởng nhóm QC</strong> (cách ly/khắc phục) &rarr; <strong>Quản lý QA</strong> (quyết định hủy/nhượng bộ &amp; ký số đóng hồ sơ)</p>
    </div>
</div>

<?php if (!empty($message)): ?><div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="qc-card">
            <div class="qc-card-header"><h2 class="qc-card-title"><i class="bi bi-plus-circle text-primary"></i> Mở hồ sơ NCR mới</h2></div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=ncr">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="create_ncr" value="1">
                    <?php if ($linkedInspectionId > 0): ?>
                        <input type="hidden" name="inspection_id" value="<?= $linkedInspectionId ?>">
                        <div class="alert alert-info py-2 small">Liên kết trực tiếp với hồ sơ kiểm định <code>#<?= $linkedInspectionId ?></code>.</div>
                    <?php endif; ?>
                    <input class="form-control form-control-sm mb-2" name="title" placeholder="Tiêu đề không phù hợp *" required>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <select class="form-select form-select-sm" name="severity">
                                <option value="LOW">Mức độ: Thấp</option>
                                <option value="MEDIUM" selected>Mức độ: Trung bình</option>
                                <option value="HIGH">Mức độ: Cao</option>
                                <option value="CRITICAL">Mức độ: Nghiêm trọng</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <select class="form-select form-select-sm" name="disposition">
                                <option value="PENDING">Chờ MRB</option>
                                <option value="QUARANTINE">Cách ly (Quarantine)</option>
                                <option value="REWORK">Rework (Sửa &amp; Quét lại)</option>
                                <option value="REINSPECT">Kiểm tra lại</option>
                                <option value="SCRAP">Scrap (Hủy)</option>
                                <option value="USE_AS_IS">Use-As-Is (Nhượng bộ)</option>
                                <option value="RETURN_TO_VENDOR">RTV (Trả NCC)</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><input class="form-control form-control-sm font-mono" name="batch_no" value="<?= htmlspecialchars((string)($prefillInspection['batch_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Mã lô"></div>
                        <div class="col-6"><input class="form-control form-control-sm font-mono" name="product_code" value="<?= htmlspecialchars((string)($prefillInspection['product_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Mã SP"></div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><input class="form-control form-control-sm font-mono" name="production_line" placeholder="Dây chuyền (LINE-01)"></div>
                        <div class="col-6"><input class="form-control form-control-sm" name="quarantine_location" placeholder="Khu cách ly (KHO-HOLD-A)"></div>
                    </div>
                    <input class="form-control form-control-sm font-mono mb-2" name="defect_code" placeholder="Mã lỗi vi phạm (VD: crazing, scratches)">
                    <textarea class="form-control form-control-sm mb-2" name="description" rows="3" placeholder="Mô tả bằng chứng, tiêu chuẩn bị vi phạm..." required></textarea>
                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <select class="form-select form-select-sm" name="owner_id">
                                <option value="0">-- Người phụ trách --</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars((string)$u['full_name'] . ' (' . $u['role'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-5"><input type="date" class="form-control form-control-sm" name="due_date"></div>
                    </div>
                    <button class="btn btn-primary btn-sm w-100 fw-semibold">Mở hồ sơ NCR</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <?php if (empty($ncrs)): ?>
            <div class="qc-card p-4 text-center text-muted">Chưa có hồ sơ NCR nào.</div>
        <?php endif; ?>

        <?php foreach ($ncrs as $n): ?>
            <?php
                $nst = (string)$n['status'];
                $ndisp = (string)$n['disposition'];
                $ncrStepVi = [
                    'OPEN'                => '1. Đang mở',
                    'UNDER_REVIEW'        => '2. Đang thẩm định',
                    'CONTAINED'           => '3. Đã cách ly hàng lỗi',
                    'ROOT_CAUSE_ANALYSIS' => '4. Phân tích nguyên nhân gốc',
                    'CORRECTIVE_ACTION'   => '5. Đang khắc phục',
                    'VERIFICATION'        => '6. Chờ kiểm chứng hiệu quả',
                    'CLOSED'              => '7. Đã đóng hồ sơ',
                ];
                $dispViMap = [
                    'PENDING'          => 'Chờ hội đồng quyết định',
                    'QUARANTINE'       => 'Cách ly kho tạm giữ',
                    'REWORK'           => 'Sửa lại & quét kiểm tra lại',
                    'REINSPECT'        => 'Kiểm tra lại',
                    'SCRAP'            => 'Hủy bỏ phế phẩm',
                    'USE_AS_IS'        => 'Chấp nhận giao (Nhượng bộ)',
                    'RETURN_TO_VENDOR' => 'Trả lại nhà cung cấp',
                ];
                $actTypeVi = [
                    'CONTAINMENT'  => 'Ngăn chặn tức thời',
                    'CORRECTIVE'   => 'Khắc phục gốc',
                    'PREVENTIVE'   => 'Phòng ngừa tái diễn',
                    'VERIFICATION' => 'Kiểm chứng hiệu quả',
                ];
            ?>
            <div class="qc-card mb-3">
                <div class="qc-card-header flex-wrap gap-2">
                    <div>
                        <span class="font-mono fw-bold"><?= htmlspecialchars((string)$n['ncr_no'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="status-pill <?= in_array($n['severity'], ['HIGH','CRITICAL'], true) ? 'status-defect' : 'status-pending' ?> ms-1"><?= htmlspecialchars(\App\Services\DefectTranslator::severityVi((string)$n['severity']), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="status-pill <?= $nst === 'CLOSED' ? 'status-ok' : 'status-accent' ?> ms-1"><?= htmlspecialchars($ncrStepVi[$nst] ?? \App\Services\DefectTranslator::statusVi($nst), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge bg-warning-subtle text-warning-emphasis border ms-1">Xử lý: <?= htmlspecialchars($dispViMap[$ndisp] ?? \App\Services\DefectTranslator::statusVi($ndisp), ENT_QUOTES, 'UTF-8') ?></span>
                        <a href="index.php?page=ncr_8d_print&id=<?= (int)$n['id'] ?>" target="_blank" class="btn btn-outline-dark btn-sm py-0 px-2 ms-2" title="Xuất báo cáo 8D chuẩn gửi khách hàng / Ban Giám đốc">
                            <i class="bi bi-file-earmark-medical me-1"></i>Xuất Báo cáo 8D
                        </a>
                        <div class="fw-semibold mt-1"><?= htmlspecialchars((string)$n['title'], ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="small font-mono text-muted text-end">
                        Lô: <strong><?= htmlspecialchars((string)($n['batch_no'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></strong>
                        · SP: <strong><?= htmlspecialchars((string)($n['product_code'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></strong>
                        <?php if (!empty($n['quarantine_location'])): ?>
                            <div>Cách ly: <code><?= htmlspecialchars((string)$n['quarantine_location'], ENT_QUOTES, 'UTF-8') ?></code></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="qc-card-body small">
                    <p class="text-muted mb-2"><?= nl2br(htmlspecialchars((string)$n['description'], ENT_QUOTES, 'UTF-8')) ?></p>

                    <!-- Rework Loop Status Banner -->
                    <?php if ($ndisp === 'REWORK'): ?>
                        <div class="p-2 rounded-2 border mb-2 d-flex justify-content-between align-items-center flex-wrap gap-2" style="background: var(--qc-surface-subtle);">
                            <div>
                                <i class="bi bi-arrow-repeat text-warning me-1"></i><strong>Vòng lặp Rework bắt buộc:</strong>
                                <?php if (!empty($n['rework_inspection_id']) && ($n['rework_final_status'] ?? '') === 'OK'): ?>
                                    <span class="status-pill status-ok font-mono ms-1">PASS_AFTER_REWORK (#<?= (int)$n['rework_inspection_id'] ?>)</span>
                                <?php elseif (!empty($n['rework_inspection_id'])): ?>
                                    <span class="status-pill status-defect font-mono ms-1">Rework #<?= (int)$n['rework_inspection_id'] ?> chưa đạt (<?= htmlspecialchars((string)$n['rework_final_status'], ENT_QUOTES, 'UTF-8') ?>)</span>
                                <?php else: ?>
                                    <span class="text-danger">Chưa có hồ sơ kiểm định lại đạt chuẩn sau Rework.</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($nst !== 'CLOSED' && !empty($n['inspection_id'])): ?>
                                <a href="index.php?page=inspection_create&rework_of=<?= (int)$n['inspection_id'] ?>&ncr_id=<?= (int)$n['id'] ?>" class="btn btn-warning btn-sm py-0">
                                    <i class="bi bi-camera"></i> Quét kiểm tra lại sau Rework
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- CAPA Actions List -->
                    <?php if (!empty($n['actions'])): ?>
                        <div class="mb-2">
                            <div class="fw-semibold mb-1">Danh sách hành động CAPA (<?= count($n['actions']) ?>):</div>
                            <?php foreach ($n['actions'] as $act): ?>
                                <div class="d-flex justify-content-between align-items-center border-bottom py-1 gap-2">
                                    <div>
                                        <span class="badge bg-secondary-subtle text-body border"><?= htmlspecialchars($actTypeVi[$act['action_type']] ?? (string)$act['action_type'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span><?= htmlspecialchars((string)$act['description'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="text-muted">(<?= htmlspecialchars(\App\Services\DefectTranslator::statusVi((string)$act['status']), ENT_QUOTES, 'UTF-8') ?>)</span>
                                    </div>
                                    <?php if ($isLeadUp && $nst !== 'CLOSED' && $act['status'] !== 'COMPLETED'): ?>
                                        <form method="POST" action="index.php?page=ncr" class="m-0">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="update_capa_action" value="1">
                                            <input type="hidden" name="action_id" value="<?= (int)$act['id'] ?>">
                                            <input type="hidden" name="action_status" value="COMPLETED">
                                            <button class="btn btn-outline-success btn-sm py-0 px-2" title="Đánh dấu hoàn tất CAPA">&check; Hoàn tất</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Workflow & MRB Controls -->
                    <?php if ($nst !== 'CLOSED'): ?>
                        <div class="d-flex flex-wrap gap-2 align-items-center mt-2 pt-2 border-top">
                            <?php if ($isLeadUp): ?>
                                <form method="POST" action="index.php?page=ncr" class="d-inline-flex gap-1">
                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                    <input type="hidden" name="update_ncr_status" value="1">
                                    <input type="hidden" name="ncr_id" value="<?= (int)$n['id'] ?>">
                                    <select class="form-select form-select-sm" name="status">
                                        <?php foreach ($statuses as $s): ?>
                                            <?php if ($s !== 'CLOSED'): ?>
                                                <option value="<?= $s ?>" <?= $s === $nst ? 'selected' : '' ?>><?= htmlspecialchars($ncrStepVi[$s] ?? $s, ENT_QUOTES, 'UTF-8') ?></option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-outline-primary btn-sm text-nowrap">Chuyển bước</button>
                                </form>
                            <?php endif; ?>

                            <details>
                                <summary class="text-primary fw-semibold" style="cursor:pointer">+ Thêm Khắc phục (CAPA) / Quyết định Xử lý / Ký số Đóng hồ sơ</summary>
                                <div class="row g-3 mt-1 p-3 border rounded-3">
                                    <!-- Add CAPA -->
                                    <div class="col-md-6">
                                        <div class="fw-semibold mb-1">1. Ghi nhận hành động khắc phục (CAPA)</div>
                                        <form method="POST" action="index.php?page=ncr">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="add_ncr_action" value="1">
                                            <input type="hidden" name="ncr_id" value="<?= (int)$n['id'] ?>">
                                            <select class="form-select form-select-sm mb-1" name="action_type">
                                                <option value="CONTAINMENT">Ngăn chặn tức thời</option>
                                                <option value="CORRECTIVE" selected>Khắc phục nguyên nhân gốc</option>
                                                <option value="PREVENTIVE">Phòng ngừa tái diễn</option>
                                                <option value="VERIFICATION">Kiểm chứng hiệu quả</option>
                                            </select>
                                            <textarea class="form-control form-control-sm mb-1" name="action_description" rows="2" placeholder="Nhập nội dung hành động khắc phục..." required></textarea>
                                            <div class="d-flex gap-1">
                                                <select class="form-select form-select-sm" name="owner_id">
                                                    <option value="0">-- Người phụ trách --</option>
                                                    <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars((string)$u['full_name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                                                </select>
                                                <input type="date" class="form-control form-control-sm" name="due_date">
                                                <button class="btn btn-primary btn-sm">Lưu</button>
                                            </div>
                                        </form>
                                    </div>

                                    <!-- MRB & RCA -->
                                    <?php if ($isLeadUp): ?>
                                        <div class="col-md-6">
                                            <div class="fw-semibold mb-1">2. Quyết định xử lý hàng lỗi &amp; Nguyên nhân gốc</div>
                                            <form method="POST" action="index.php?page=ncr">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="update_mrb_rca" value="1">
                                                <input type="hidden" name="ncr_id" value="<?= (int)$n['id'] ?>">
                                                <div class="row g-1 mb-1">
                                                    <div class="col-6">
                                                        <select class="form-select form-select-sm" name="disposition">
                                                            <?php foreach ($dispositions as $dp): ?>
                                                                <option value="<?= $dp ?>" <?= $dp === $ndisp ? 'selected' : '' ?>><?= htmlspecialchars($dispViMap[$dp] ?? $dp, ENT_QUOTES, 'UTF-8') ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-6">
                                                        <input class="form-control form-control-sm" name="quarantine_location" value="<?= htmlspecialchars((string)($n['quarantine_location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Vị trí cách ly">
                                                    </div>
                                                </div>
                                                <input class="form-control form-control-sm mb-1" name="root_cause" value="<?= htmlspecialchars((string)($n['root_cause'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Nguyên nhân gốc (tại sao phát sinh lỗi)...">
                                                <div class="input-group input-group-sm">
                                                    <input type="password" class="form-control" name="esign_password" placeholder="Mật khẩu Quản lý QA (nếu Hủy/Nhượng bộ)">
                                                    <button class="btn btn-outline-warning fw-semibold">Lưu quyết định</button>
                                                </div>
                                            </form>
                                        </div>
                                    <?php endif; ?>

                                    <!-- QA Manager Closure with E-Signature -->
                                    <?php if ($isQaUp): ?>
                                        <div class="col-12 border-top pt-2">
                                            <div class="fw-semibold text-success mb-1"><i class="bi bi-pen-fill me-1"></i>3. Phê duyệt Đóng hồ sơ bằng Chữ ký số (Quản lý QA)</div>
                                            <form method="POST" action="index.php?page=ncr" class="row g-2">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="update_ncr_status" value="1">
                                                <input type="hidden" name="ncr_id" value="<?= (int)$n['id'] ?>">
                                                <input type="hidden" name="status" value="CLOSED">
                                                <div class="col-md-5">
                                                    <input class="form-control form-control-sm" name="meaning_of_signature" value="Tôi (Quản lý QA) xác nhận toàn bộ biện pháp khắc phục đã hoàn tất và phê duyệt đóng hồ sơ NCR." required>
                                                </div>
                                                <div class="col-md-4">
                                                    <input class="form-control form-control-sm" name="approval_comment" placeholder="Nhận xét thẩm tra đóng hồ sơ..." required>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="input-group input-group-sm">
                                                        <input type="password" class="form-control" name="esign_password" placeholder="Mật khẩu ký số" required>
                                                        <button class="btn btn-success fw-semibold">Ký Đóng</button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </details>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($n['approvals'])): ?>
                        <div class="mt-2 pt-2 border-top text-muted">
                            <?php foreach ($n['approvals'] as $ap): ?>
                                <div class="font-mono" style="font-size: 0.73rem;">
                                    <i class="bi bi-patch-check-fill text-success"></i>
                                    <?= htmlspecialchars((string)$ap['approval_type'], ENT_QUOTES, 'UTF-8') ?> bởi <strong><?= htmlspecialchars((string)($ap['approver_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                                    (<?= htmlspecialchars((string)$ap['approval_level'], ENT_QUOTES, 'UTF-8') ?>) · Hash: <?= htmlspecialchars(substr((string)$ap['signature_hash'], 0, 16), ENT_QUOTES, 'UTF-8') ?>...
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
