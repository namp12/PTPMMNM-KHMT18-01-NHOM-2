<?php
$pageTitle = 'Chi tiết kiểm định #' . (int)$inspection['id'];
ob_start();
$normalizedDefects = $normalizedDefects ?? [];
$defects = $defects ?? [];
$history = $history ?? [];
$hasResultImg = !empty($inspection['result_image']);
$lockedShift = $lockedShift ?? null;
$shiftAmendments = $shiftAmendments ?? [];
$isShiftLocked = !empty($lockedShift);
?>

<!-- Page Header -->
<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-cpu"></i>
            <span>Hồ sơ #QC-<?= str_pad((string)$inspection['id'], 5, '0', STR_PAD_LEFT) ?></span>
        </div>
        <h1 class="page-title d-flex align-items-center flex-wrap gap-2">
            <span class="font-mono"><?= htmlspecialchars((string)$inspection['product_code'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php if (($inspection['final_status'] ?? '') === 'OK'): ?>
                <span class="status-pill status-ok"><i class="bi bi-check-circle-fill"></i> Đạt chuẩn (OK)</span>
            <?php elseif (($inspection['final_status'] ?? '') === 'DEFECT'): ?>
                <span class="status-pill status-defect"><i class="bi bi-exclamation-octagon-fill"></i> Không đạt (DEFECT)</span>
            <?php else: ?>
                <span class="status-pill status-pending"><i class="bi bi-hourglass-split"></i> Chưa chấm</span>
            <?php endif; ?>
        </h1>
        <p class="page-subtitle font-mono">
            Lô: <?= htmlspecialchars((string)($inspection['batch_no'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?>
            · Tạo lúc: <?= !empty($inspection['created_at']) ? date('d/m/Y H:i', strtotime((string)$inspection['created_at'])) : '--' ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($isShiftLocked): ?>
            <span class="btn btn-outline-danger btn-sm disabled d-inline-flex align-items-center gap-1 fw-semibold" title="Ca sản xuất đã khóa sổ, dữ liệu bị đóng băng">
                <i class="bi bi-lock-fill"></i>
                <span>Đã đóng băng (Shift Lock)</span>
            </span>
        <?php else: ?>
            <form method="POST" action="index.php?page=inspection_retry" class="m-0">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$inspection['id'] ?>">
                <input type="hidden" name="confidence_threshold" value="<?= htmlspecialchars((string)($defaultThreshold ?? '0.45'), ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 fw-semibold" title="Quét lại ảnh gốc bằng mô hình AI hiện tại">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>Chạy test lại AI</span>
                </button>
            </form>
        <?php endif; ?>
        <a href="index.php?page=inspection_print&id=<?= (int)$inspection['id'] ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-printer"></i>
            <span>In phiếu QC</span>
        </a>
        <?php if (($inspection['final_status'] ?? '') === 'DEFECT'): ?>
            <a href="index.php?page=inspection_create&rework_of=<?= (int)$inspection['id'] ?><?= !empty($inspection['ncr_id']) ? ('&ncr_id=' . (int)$inspection['ncr_id']) : '' ?>"
               class="btn btn-outline-warning btn-sm d-inline-flex align-items-center gap-1 fw-semibold">
                <i class="bi bi-tools"></i>
                <span>Kiểm định lại sau Rework</span>
            </a>
        <?php endif; ?>
        <a href="<?= htmlspecialchars((string)($ncrOpenUrl ?? ('index.php?page=ncr&inspection_id=' . (int)$inspection['id'])), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-danger btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-clipboard2-pulse"></i>
            <span>Mở NCR</span>
        </a>
        <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Danh sách</span>
        </a>
    </div>
</div>

<?php if (($_GET['status'] ?? '') === 'retry_success'): ?>
    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-check-circle-fill"></i>
        <div>Đã <strong>chạy test lại mô hình AI</strong> trên ảnh gốc và cập nhật danh sách khuyết tật mới thành công!</div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php elseif (!empty($_GET['warning'])): ?>
    <div class="alert alert-warning alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div><?= htmlspecialchars((string)$_GET['warning'], ENT_QUOTES, 'UTF-8') ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if (!empty($message)): ?>
    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-check-circle-fill"></i>
        <div><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if (!empty($overrideError)): ?>
    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div><?= htmlspecialchars((string)$overrideError, ENT_QUOTES, 'UTF-8') ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if ($isShiftLocked): ?>
    <div class="alert alert-danger border-danger shadow-sm mb-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <div class="fw-bold"><i class="bi bi-lock-fill me-1"></i>HỒ SƠ ĐÃ ĐÓNG BĂNG DO KHÓA SỔ CA SẢN XUẤT (SHIFT LOCK)</div>
                <div class="small mt-1">
                    Hồ sơ này thuộc phiên ca <code class="font-mono"><?= htmlspecialchars((string)$lockedShift['shift_code'], ENT_QUOTES, 'UTF-8') ?></code>
                    ngày <code class="font-mono"><?= htmlspecialchars((string)$lockedShift['shift_date'], ENT_QUOTES, 'UTF-8') ?></code>
                    (Dây chuyền: <code><?= htmlspecialchars((string)$lockedShift['production_line'], ENT_QUOTES, 'UTF-8') ?></code>,
                    Chữ ký khóa sổ: <code>#<?= htmlspecialchars(substr((string)($lockedShift['lock_signature_hash'] ?? ''), 0, 14), ENT_QUOTES, 'UTF-8') ?>...</code>).
                    Mọi thao tác sửa trực tiếp hoặc chạy lại AI đều bị khóa. Để thay đổi kết luận, hãy lập <strong>Phiếu yêu cầu điều chỉnh (Amendment Request)</strong> ở cột bên phải để QA Manager ký số phê duyệt.
                </div>
            </div>
            <a href="index.php?page=shifts" class="btn btn-outline-danger btn-sm fw-semibold">Xem Sổ Ca &amp; Bàn giao</a>
        </div>
    </div>
<?php endif; ?>

<?php if (($inspection['ai_status'] ?? '') === 'PENDING' || ($inspection['ai_status'] ?? '') === 'ERROR'): ?>
    <div class="qc-card mb-4 p-3 d-flex justify-content-between align-items-center flex-wrap gap-3" style="border-left: 4px solid var(--qc-pending);">
        <div class="d-flex align-items-center gap-2 small">
            <i class="bi bi-exclamation-circle-fill fs-5" style="color: var(--qc-pending);"></i>
            <span>Sản phẩm hiện đang ở trạng thái <strong>Chưa chấm / Lỗi kết nối AI</strong>. Bạn có thể chạy lại phân tích ngay trên ảnh gốc đã lưu.</span>
        </div>
        <form method="POST" action="index.php?page=inspection_retry" class="m-0">
            <?= \App\Services\SecurityHelper::csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$inspection['id'] ?>">
            <button type="submit" class="btn btn-warning btn-sm fw-semibold">
                <i class="bi bi-arrow-clockwise me-1"></i> Thử lại chấm AI ngay
            </button>
        </form>
    </div>
<?php endif; ?>

<!-- Industrial Severity Disposition & Optical Image Quality Diagnostics -->
<?php if (!empty($diagnostics)): ?>
    <?php
        $recAction = (string)($diagnostics['recommended_action'] ?? 'PASS');
        $sevGrade = (string)($diagnostics['severity_grade'] ?? 'NONE');
        $covPct = (float)($diagnostics['coverage_pct'] ?? 0);
        $lightSt = (string)($diagnostics['lighting_status'] ?? 'NORMAL');
        $actionPill = $recAction === 'PASS' ? 'status-ok' : ($recAction === 'REWORK' ? 'status-pending' : 'status-defect');
        $actionVi = match ($recAction) {
            'PASS'   => 'PASS — Cho phép xuất xưởng',
            'REWORK' => 'REWORK — Đưa về trạm gia công / đánh bóng lại',
            default  => 'SCRAP — Loại bỏ phế phẩm / cô lập lô',
        };
        $lightVi = match ($lightSt) {
            'UNDEREXPOSED' => 'Thiếu sáng (Auto-CLAHE hỗ trợ)',
            'OVEREXPOSED'  => 'Cháy sáng / Lóa bề mặt',
            'LOW_CONTRAST' => 'Tương phản thấp (Auto-CLAHE hỗ trợ)',
            default        => 'Chiếu sáng đạt chuẩn',
        };
    ?>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="qc-card h-100 p-3">
                <div class="small text-muted mb-1"><i class="bi bi-shield-exclamation me-1"></i>Khuyến nghị xử lý công nghiệp</div>
                <div class="mt-1">
                    <span class="status-pill <?= $actionPill ?> font-mono"><?= htmlspecialchars($actionVi, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="small text-muted font-mono mt-2">
                    Cấp độ nghiêm trọng: <strong><?= htmlspecialchars($sevGrade, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="qc-card h-100 p-3">
                <div class="small text-muted mb-1"><i class="bi bi-bounding-box me-1"></i>Mật độ diện tích khuyết tật</div>
                <div class="h5 fw-bold font-mono mb-1"><?= number_format($covPct, 2) ?>% bề mặt</div>
                <div class="progress" style="height: 6px;">
                    <div class="progress-bar <?= $covPct >= 5 ? 'bg-danger' : ($covPct > 0 ? 'bg-warning' : 'bg-success') ?>"
                         style="width: <?= min(100, max(2, $covPct * 4)) ?>%;"></div>
                </div>
                <div class="small text-muted font-mono mt-2">
                    Kích thước ảnh: <?= (int)$diagnostics['width'] ?>&times;<?= (int)$diagnostics['height'] ?> px · <?= (int)$diagnostics['active_defect_count'] ?> vùng lỗi thực
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="qc-card h-100 p-3">
                <div class="small text-muted mb-1"><i class="bi bi-brightness-high me-1"></i>Cổng chất lượng ảnh (Image Quality Gate)</div>
                <div class="mt-1">
                    <span class="status-pill <?= $lightSt === 'NORMAL' ? 'status-ok' : 'status-pending' ?> font-mono">
                        <?= htmlspecialchars($lightVi, ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>
                <div class="small text-muted font-mono mt-2">
                    Độ sáng TB: <strong><?= $diagnostics['mean_brightness'] !== null ? $diagnostics['mean_brightness'] : '--' ?></strong>/255
                    · Độ tương phản (&sigma;): <strong><?= $diagnostics['contrast_std'] !== null ? $diagnostics['contrast_std'] : '--' ?></strong>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- QMS Evidence Integrity, Business Rules Verdict & Visual Boundary Guide -->
<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="qc-card h-100 p-3" style="border-left: 4px solid <?= !empty($evidenceIntegrity['is_valid']) ? 'var(--qc-ok)' : 'var(--qc-defect)' ?>;">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="small fw-semibold"><i class="bi bi-shield-lock-fill text-success me-1"></i>Toàn vẹn bằng chứng ảnh gốc (Evidence Integrity)</span>
                <span class="status-pill <?= !empty($evidenceIntegrity['is_valid']) ? 'status-ok' : 'status-defect' ?> font-mono">
                    <?= htmlspecialchars((string)($evidenceIntegrity['status'] ?? 'UNKNOWN'), ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <div class="small text-muted mb-1"><?= htmlspecialchars((string)($evidenceIntegrity['label_vi'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="small font-mono text-muted text-truncate" title="<?= htmlspecialchars((string)($evidenceIntegrity['actual_sha256'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                SHA-256: <?= htmlspecialchars((string)($evidenceIntegrity['actual_sha256'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?>
            </div>
            <?php if (!empty($inspection['rework_of_inspection_id'])): ?>
                <div class="mt-2 small">
                    <span class="badge bg-info-subtle text-info-emphasis border font-mono">
                        Rework từ hồ sơ <a href="index.php?page=inspection_detail&id=<?= (int)$inspection['rework_of_inspection_id'] ?>">#<?= (int)$inspection['rework_of_inspection_id'] ?></a>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="qc-card h-100 p-3" style="border-left: 4px solid var(--qc-accent);">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="small fw-semibold"><i class="bi bi-rulers text-primary me-1"></i>Phán quyết QMS &amp; Visual Boundary Guide</span>
                <?php $bVerdict = (string)($inspection['business_verdict'] ?? ($inspection['final_status'] === 'OK' ? 'AUTO_PASS' : 'REVIEW_REQUIRED')); ?>
                <span class="status-pill <?= in_array($bVerdict, ['AUTO_PASS', 'PASS_AFTER_REWORK'], true) ? 'status-ok' : ($bVerdict === 'FAIL_RULE' ? 'status-defect' : 'status-pending') ?> font-mono">
                    <?= htmlspecialchars($bVerdict, ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <div class="small text-muted mb-1">
                Tiêu chuẩn áp dụng:
                <a href="index.php?page=standards" class="font-mono fw-semibold text-decoration-none">
                    <?= htmlspecialchars((string)($appliedStandard['standard_code'] ?? 'STD-DEFAULT'), ENT_QUOTES, 'UTF-8') ?>
                </a>
                <?php if (!empty($inspection['ai_bypassed'])): ?>
                    <span class="badge bg-warning text-dark font-mono ms-1">AI_BYPASSED (Manual Fallback)</span>
                <?php endif; ?>
            </div>
            <?php if (!empty($inspection['rule_violation_summary'])): ?>
                <div class="small font-mono text-danger mb-1"><?= htmlspecialchars((string)$inspection['rule_violation_summary'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if (!empty($appliedStandard['visual_guide_notes'])): ?>
                <div class="small text-muted border-top pt-1 mt-1">
                    <strong>Limit Sample:</strong> <?= htmlspecialchars((string)$appliedStandard['visual_guide_notes'], ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Optical Studio Viewer -->
<div class="qc-card mb-4 overflow-hidden"
     x-data="{
        viewMode: '<?= $hasResultImg ? 'both' : 'original' ?>',
        zoom: 1,
        split: 50
     }">
    <div class="qc-card-header flex-wrap">
        <h2 class="qc-card-title">
            <i class="bi bi-aspect-ratio text-primary"></i>
            <span>Phòng đối chiếu quang học</span>
        </h2>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group btn-group-sm" role="group" aria-label="Chế độ hiển thị ảnh">
                <?php if ($hasResultImg): ?>
                    <button type="button" class="btn" :class="viewMode === 'both' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewMode = 'both'">Song song</button>
                    <button type="button" class="btn" :class="viewMode === 'slider' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewMode = 'slider'">Thanh kéo</button>
                    <button type="button" class="btn" :class="viewMode === 'result' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewMode = 'result'">Ảnh AI</button>
                <?php endif; ?>
                <button type="button" class="btn" :class="viewMode === 'original' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewMode = 'original'">Ảnh gốc</button>
            </div>

            <div class="btn-group btn-group-sm" role="group" aria-label="Phóng to thu nhỏ">
                <button type="button" class="btn btn-outline-secondary" @click="zoom = Math.max(1, +(zoom - 0.25).toFixed(2))" aria-label="Thu nhỏ"><i class="bi bi-zoom-out"></i></button>
                <button type="button" class="btn btn-outline-secondary font-mono" @click="zoom = 1" x-text="Math.round(zoom * 100) + '%'"></button>
                <button type="button" class="btn btn-outline-secondary" @click="zoom = Math.min(2.5, +(zoom + 0.25).toFixed(2))" aria-label="Phóng to"><i class="bi bi-zoom-in"></i></button>
            </div>
        </div>
    </div>

    <div class="qc-card-body p-3">
        <div class="studio-viewer">
            <!-- Side-by-Side View -->
            <div class="row g-3" x-show="viewMode === 'both'" x-cloak>
                <div class="col-md-6">
                    <div class="small font-mono text-white-50 mb-2">ẢNH GỐC ĐẦU VÀO</div>
                    <div class="studio-img-wrap">
                        <img src="<?= htmlspecialchars((string)$inspection['original_image'], ENT_QUOTES, 'UTF-8') ?>"
                             alt="Ảnh bề mặt gốc"
                             :style="'transform: scale(' + zoom + ');'">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="small font-mono text-white-50 mb-2">KẾT QUẢ KHOANH VÙNG CỦA AI</div>
                    <div class="studio-img-wrap d-flex align-items-center justify-content-center" style="min-height: 260px;">
                        <?php if ($hasResultImg): ?>
                            <img src="<?= htmlspecialchars((string)$inspection['result_image'], ENT_QUOTES, 'UTF-8') ?>"
                                 alt="Ảnh khoanh vùng lỗi AI"
                                 :style="'transform: scale(' + zoom + ');'">
                        <?php else: ?>
                            <span class="text-white-50 small">Chưa có ảnh kết quả từ AI</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Interactive Before/After Comparison Slider -->
            <?php if ($hasResultImg): ?>
                <div x-show="viewMode === 'slider'" x-cloak>
                    <div class="ba-container">
                        <img src="<?= htmlspecialchars((string)$inspection['result_image'], ENT_QUOTES, 'UTF-8') ?>"
                             class="ba-img-base"
                             alt="Ảnh AI">
                        <div class="ba-layer-before" :style="'clip-path: inset(0 ' + (100 - split) + '% 0 0);'">
                            <img src="<?= htmlspecialchars((string)$inspection['original_image'], ENT_QUOTES, 'UTF-8') ?>"
                                 class="ba-img-overlay"
                                 alt="Ảnh gốc">
                        </div>
                        <span class="ba-label" style="left: 12px;">GỐC</span>
                        <span class="ba-label" style="right: 12px;">AI KHOANH VÙNG</span>
                        <div class="ba-divider" :style="'left: ' + split + '%;'">
                            <div class="ba-handle"><i class="bi bi-arrows-expand-vertical" style="transform: rotate(90deg);"></i></div>
                        </div>
                    </div>
                    <div class="mt-3 d-flex align-items-center gap-3">
                        <span class="small font-mono text-white-50">Gốc</span>
                        <input type="range" class="form-range flex-fill" min="0" max="100" x-model="split" aria-label="Thanh trượt so sánh ảnh gốc và ảnh AI">
                        <span class="small font-mono text-white-50">AI</span>
                    </div>
                </div>

                <!-- AI Output Only -->
                <div x-show="viewMode === 'result'" x-cloak>
                    <div class="studio-img-wrap text-center">
                        <img src="<?= htmlspecialchars((string)$inspection['result_image'], ENT_QUOTES, 'UTF-8') ?>"
                             alt="Ảnh kết quả AI"
                             :style="'transform: scale(' + zoom + ');'">
                    </div>
                </div>
            <?php endif; ?>

            <!-- Original Only -->
            <div x-show="viewMode === 'original'" x-cloak>
                <div class="studio-img-wrap text-center">
                    <img src="<?= htmlspecialchars((string)$inspection['original_image'], ENT_QUOTES, 'UTF-8') ?>"
                         alt="Ảnh gốc"
                         :style="'transform: scale(' + zoom + ');'">
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Lower 2-Column Analytical & Review Workspace -->
<div class="row g-4">
    <!-- Left Column: AI Metrics, Defects Table & Audit History -->
    <div class="col-lg-7">
        <div class="qc-card mb-4">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-cpu text-primary"></i>
                    <span>Kết quả phân tích mô hình AI</span>
                </h2>
                <span class="status-pill status-neutral font-mono"><?= htmlspecialchars((string)($inspection['model_version'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="qc-card-body">
                <div class="row g-2 mb-4 text-center">
                    <div class="col-6 col-sm-3">
                        <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                            <div class="small text-muted mb-1">Phân loại AI</div>
                            <div class="fw-bold font-mono" style="color: <?= ($inspection['ai_status'] ?? '') === 'DEFECT' ? 'var(--qc-defect)' : (($inspection['ai_status'] ?? '') === 'OK' ? 'var(--qc-ok)' : 'var(--qc-pending)') ?>;">
                                <?= ($inspection['ai_status'] ?? '') === 'PENDING' ? 'Chưa chấm' : htmlspecialchars((string)($inspection['ai_status'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                            <div class="small text-muted mb-1">Số khuyết tật</div>
                            <div class="fw-bold font-mono"><?= (int)($inspection['defect_count'] ?? 0) ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                            <div class="small text-muted mb-1">Tin cậy Max</div>
                            <div class="fw-bold font-mono">
                                <?= ($inspection['confidence_score'] ?? null) !== null ? number_format((float)$inspection['confidence_score'] * 100, 1) . '%' : '--' ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                            <div class="small text-muted mb-1">Độ trễ</div>
                            <div class="fw-bold font-mono">
                                <?= isset($inspection['processing_time_ms']) && $inspection['processing_time_ms'] !== null ? number_format((float)$inspection['processing_time_ms'], 1) . ' ms' : '--' ?>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($normalizedDefects)): ?>
                    <h3 class="small fw-bold text-uppercase text-muted mb-2">Chi tiết vùng lỗi (chuẩn hóa CSDL)</h3>
                    <div class="table-responsive border rounded-3 mb-3">
                        <table class="table table-modern mb-0">
                            <thead>
                                <tr>
                                    <th>Loại lỗi</th>
                                    <th>Độ tin cậy</th>
                                    <th>Tọa độ &amp; Diện tích</th>
                                    <th class="text-end">Dương tính giả</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($normalizedDefects as $nd): ?>
                                    <?php
                                        $ndCode = (string)($nd['defect_code'] ?? 'unknown');
                                        $ndRawVi = trim((string)($nd['display_name_vi'] ?? ''));
                                        $ndVi = ($ndRawVi !== '' && strtolower($ndRawVi) !== strtolower(str_replace(['_', '-'], ' ', $ndCode)) && strtolower($ndRawVi) !== strtolower($ndCode))
                                            ? $ndRawVi
                                            : \App\Services\DefectTranslator::toVietnamese($ndCode);
                                    ?>
                                    <tr class="<?= !empty($nd['is_false_positive']) ? 'opacity-50' : '' ?>">
                                        <td>
                                            <div class="fw-bold text-danger"><?= htmlspecialchars($ndVi, ENT_QUOTES, 'UTF-8') ?></div>
                                            <span class="status-pill status-neutral font-mono mt-1" style="font-size: 0.72rem;"><?= htmlspecialchars($ndCode, ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td class="fw-semibold font-mono"><?= number_format((float)$nd['confidence'] * 100, 1) ?>%</td>
                                        <td class="font-mono small">
                                            [<?= (int)$nd['bbox_x1'] ?>, <?= (int)$nd['bbox_y1'] ?>, <?= (int)$nd['bbox_x2'] ?>, <?= (int)$nd['bbox_y2'] ?>]
                                            <div class="text-muted"><?= number_format((int)$nd['area_px']) ?> px²</div>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($isShiftLocked): ?>
                                                <span class="badge bg-secondary-subtle text-muted border font-mono"><i class="bi bi-lock-fill"></i> Đã khóa</span>
                                            <?php else: ?>
                                                <form method="POST" action="index.php?page=inspection_detail&id=<?= (int)$inspection['id'] ?>" class="m-0">
                                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                                    <input type="hidden" name="toggle_fp_defect_id" value="<?= (int)$nd['id'] ?>">
                                                    <input type="hidden" name="new_fp_state" value="<?= !empty($nd['is_false_positive']) ? '0' : '1' ?>">
                                                    <button type="submit" class="btn btn-sm <?= !empty($nd['is_false_positive']) ? 'btn-secondary' : 'btn-outline-warning' ?>">
                                                        <?= !empty($nd['is_false_positive']) ? 'Đã đánh dấu giả' : 'Đánh dấu giả' ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif (!empty($defects)): ?>
                    <h3 class="small fw-bold text-uppercase text-muted mb-2">Danh sách vùng lỗi đã khoanh</h3>
                    <div class="table-responsive border rounded-3 mb-3">
                        <table class="table table-modern mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Loại khuyết tật</th>
                                    <th>Độ tin cậy</th>
                                    <th>Tọa độ Bounding Box</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($defects as $idx => $d): ?>
                                    <?php
                                        $rawCode = (string)($d['defect_type'] ?? 'unknown');
                                        $rawVi = !empty($d['defect_type_vi'])
                                            ? (string)$d['defect_type_vi']
                                            : \App\Services\DefectTranslator::toVietnamese($rawCode);
                                    ?>
                                    <tr>
                                        <td class="font-mono"><?= $idx + 1 ?></td>
                                        <td>
                                            <div class="fw-bold text-danger"><?= htmlspecialchars($rawVi, ENT_QUOTES, 'UTF-8') ?></div>
                                            <span class="status-pill status-neutral font-mono mt-1" style="font-size: 0.72rem;"><?= htmlspecialchars($rawCode, ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td class="font-mono"><?= isset($d['confidence']) ? number_format((float)$d['confidence'] * 100, 1) . '%' : '--' ?></td>
                                        <td class="font-mono small">
                                            <?php
                                                $box = $d['box'] ?? [];
                                                if (isset($box['x1'])) {
                                                    echo '[' . (int)$box['x1'] . ', ' . (int)$box['y1'] . ', ' . (int)$box['x2'] . ', ' . (int)$box['y2'] . ']';
                                                } else {
                                                    echo htmlspecialchars((string)json_encode($box), ENT_QUOTES, 'UTF-8');
                                                }
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="p-3 rounded-3 small text-muted mb-3" style="background: var(--qc-surface-subtle);">
                        Không ghi nhận khung lỗi nào trên bề mặt sản phẩm.
                    </div>
                <?php endif; ?>

                <div class="pt-3 border-top small">
                    <div class="fw-semibold mb-1">Ghi chú vận hành:</div>
                    <p class="mb-0 text-muted"><?= nl2br(htmlspecialchars((string)($inspection['operator_note'] ?: 'Không có ghi chú.'), ENT_QUOTES, 'UTF-8')) ?></p>
                </div>
            </div>
        </div>

        <!-- Audit Timeline -->
        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-clock-history text-primary"></i>
                    <span>Lịch sử chấm điểm &amp; Chỉnh sửa nhãn</span>
                </h2>
            </div>
            <div class="qc-card-body">
                <?php if (empty($history)): ?>
                    <p class="text-muted small mb-0">Chưa có lịch sử thao tác nào được ghi lại.</p>
                <?php else: ?>
                    <ul class="timeline-list">
                        <?php foreach ($history as $log): ?>
                            <li class="timeline-item">
                                <span class="timeline-dot"></span>
                                <div class="d-flex justify-content-between align-items-baseline gap-2">
                                    <span class="fw-semibold small"><?= htmlspecialchars((string)($log['action'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="text-muted font-mono" style="font-size: 0.74rem;"><?= !empty($log['created_at']) ? date('d/m/Y H:i', strtotime((string)$log['created_at'])) : '' ?></span>
                                </div>
                                <div class="small text-muted mt-1">
                                    <?php if (!empty($log['previous_status']) || !empty($log['new_status'])): ?>
                                        <span class="font-mono">
                                            <code><?= htmlspecialchars((string)($log['previous_status'] ?? 'NONE'), ENT_QUOTES, 'UTF-8') ?></code>
                                            &rarr;
                                            <code><?= htmlspecialchars((string)($log['new_status'] ?? 'NONE'), ENT_QUOTES, 'UTF-8') ?></code>
                                        </span><br>
                                    <?php endif; ?>
                                    Thực hiện bởi: <strong><?= htmlspecialchars((string)($log['user_name'] ?? 'Hệ thống AI'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <?php if (!empty($log['reason'])): ?>
                                        <div class="fst-italic mt-1">"<?= htmlspecialchars((string)$log['reason'], ENT_QUOTES, 'UTF-8') ?>"</div>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Column: QC Override & Re-analyze Controls (or Shift Lock Amendment Request) -->
    <div class="col-lg-5">
        <?php if ($isShiftLocked): ?>
            <div class="qc-card mb-4" style="border-top: 3px solid var(--qc-defect);">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-file-earmark-lock2-fill text-danger"></i>
                        <span>Lập Phiếu Yêu Cầu Điều Chỉnh (Amendment Request)</span>
                    </h2>
                </div>
                <div class="qc-card-body">
                    <p class="small text-muted mb-3">
                        Ca sản xuất đã chốt sổ bàn giao nên không thể ghi đè trực tiếp. Phiếu điều chỉnh sẽ được gửi tới <strong>QA Manager</strong> ký số E-Signature phê duyệt tại trang <a href="index.php?page=shifts">Vận hành Ca</a>.
                    </p>
                    <form method="POST" action="index.php?page=inspection_detail&id=<?= (int)$inspection['id'] ?>">
                        <?= \App\Services\SecurityHelper::csrfField() ?>
                        <input type="hidden" name="create_shift_amendment" value="1">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Kết quả đề xuất điều chỉnh sang:</label>
                            <select name="proposed_status" class="form-select form-select-sm font-mono">
                                <option value="OK" <?= ($inspection['final_status'] ?? '') !== 'OK' ? 'selected' : '' ?>>OK — Đạt chuẩn</option>
                                <option value="DEFECT" <?= ($inspection['final_status'] ?? '') === 'OK' ? 'selected' : '' ?>>DEFECT — Không đạt / Có lỗi</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Lý do &amp; Bằng chứng yêu cầu điều chỉnh sau khóa ca <span class="text-danger">*</span></label>
                            <textarea name="amendment_reason" class="form-control form-control-sm" rows="3" required placeholder="Nêu rõ căn cứ kỹ thuật / biên bản phúc tra cần QA Manager duyệt sửa sau khóa ca..."></textarea>
                        </div>
                        <button type="submit" class="btn btn-danger btn-sm w-100 fw-semibold">
                            <i class="bi bi-send-check me-1"></i> Gửi Phiếu Điều Chỉnh tới QA Manager
                        </button>
                    </form>

                    <?php if (!empty($shiftAmendments)): ?>
                        <hr>
                        <div class="small fw-semibold mb-2">Lịch sử Phiếu điều chỉnh của hồ sơ này:</div>
                        <?php foreach ($shiftAmendments as $am): ?>
                            <div class="p-2 border rounded-2 mb-2 small">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="font-mono fw-bold">#AMEND-<?= (int)$am['id'] ?> (&rarr; <?= htmlspecialchars((string)$am['proposed_status'], ENT_QUOTES, 'UTF-8') ?>)</span>
                                    <span class="status-pill <?= $am['status'] === 'APPROVED' ? 'status-ok' : ($am['status'] === 'REJECTED' ? 'status-defect' : 'status-pending') ?> font-mono"><?= htmlspecialchars((string)$am['status'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div class="text-muted mt-1"><?= htmlspecialchars((string)$am['reason'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if (!empty($am['decision_comment'])): ?>
                                    <div class="font-mono text-primary mt-1">QA Manager (<?= htmlspecialchars((string)($am['decider_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>): <?= htmlspecialchars((string)$am['decision_comment'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
        <div class="qc-card qc-inspector mb-4" style="border-top: 3px solid var(--qc-accent);">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-pencil-square text-primary"></i>
                    <span>Xác nhận / Sửa nhãn QC thủ công</span>
                </h2>
            </div>
            <div class="qc-card-body">
                <p class="small text-muted mb-3">
                    Nếu AI (<code><?= htmlspecialchars((string)($inspection['model_version'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></code>) nhận diện chưa chính xác, nhân viên QC đối chiếu ảnh và ghi đè kết luận cuối cùng vào nhật ký.
                </p>

                <form id="qcOverrideForm" method="POST" action="index.php?page=inspection_detail&id=<?= (int)$inspection['id'] ?>">
                    <?= \App\Services\SecurityHelper::csrfField() ?>

                    <div class="mb-3">
                        <label class="form-label">Chọn kết luận cuối cùng:</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="w-100 p-3 rounded-3 border d-flex align-items-center gap-2 cursor-pointer" for="status_ok" style="background: var(--qc-ok-soft); border-color: var(--qc-ok-border) !important;">
                                    <input class="form-check-input m-0" type="radio" name="override_status" id="status_ok" value="OK" <?= ($inspection['final_status'] ?? '') === 'OK' ? 'checked' : '' ?>>
                                    <span class="fw-bold small" style="color: var(--qc-ok);">ĐẠT CHUẨN (OK)</span>
                                </label>
                            </div>
                            <div class="col-6">
                                <label class="w-100 p-3 rounded-3 border d-flex align-items-center gap-2 cursor-pointer" for="status_defect" style="background: var(--qc-defect-soft); border-color: var(--qc-defect-border) !important;">
                                    <input class="form-check-input m-0" type="radio" name="override_status" id="status_defect" value="DEFECT" <?= ($inspection['final_status'] ?? '') === 'DEFECT' ? 'checked' : '' ?>>
                                    <span class="fw-bold small" style="color: var(--qc-defect);">CÓ LỖI (DEFECT)</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="override_reason" class="form-label">Lý do chỉnh sửa / Nhận xét QC <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="override_reason" name="override_reason" rows="3" required placeholder="VD: Bề mặt có vệt phản chiếu ánh sáng đèn, thực tế không bị rỗ khí..."></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 fw-semibold">
                        <i class="bi bi-save me-1"></i> Lưu kết luận kiểm định
                    </button>
                </form>
            </div>
        </div>

        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-sliders text-info"></i>
                    <span>Chạy test lại bằng AI (Tuỳ chỉnh tham số)</span>
                </h2>
            </div>
            <div class="qc-card-body">
                <p class="small text-muted mb-3">
                    Quét lại trên ảnh gốc với ngưỡng tin cậy mới hoặc bật các chế độ nâng cao (CLAHE, SAHI, TTA, Ensemble) khi đổi mô hình AI.
                </p>
                <form method="POST" action="index.php?page=inspection_retry">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int)$inspection['id'] ?>">

                    <div class="mb-3">
                        <label for="reanalyze_threshold" class="form-label">Ngưỡng tin cậy mới (0.05 – 0.99)</label>
                        <input type="number"
                               step="0.05"
                               min="0.05"
                               max="0.99"
                               id="reanalyze_threshold"
                               name="confidence_threshold"
                               class="form-control form-control-sm font-mono"
                               value="<?= htmlspecialchars((string)($defaultThreshold ?? '0.45'), ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="reanalyze_clahe" name="enhance_contrast" value="1">
                        <label class="form-check-label small fw-semibold" for="reanalyze_clahe">Tăng cường tương phản CLAHE</label>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="reanalyze_sahi" name="tiled_inference" value="1">
                        <label class="form-check-label small fw-semibold" for="reanalyze_sahi">Quét siêu chi tiết (Hybrid SAHI)</label>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="reanalyze_tta" name="use_tta" value="1">
                        <label class="form-check-label small fw-semibold" for="reanalyze_tta">Tăng cường đa góc nhìn (TTA + WBF)</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="reanalyze_ensemble" name="ensemble" value="1">
                        <label class="form-check-label small fw-semibold" for="reanalyze_ensemble">Tổ hợp đa mô hình (Ensemble)</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 btn-sm fw-semibold">
                        <i class="bi bi-arrow-repeat me-1"></i> Chạy test lại AI ngay
                    </button>
                </form>
            </div>
        </div>

        <!-- Manual Bounding Box Annotator -->
        <div class="qc-card mt-4"
             x-data="{
                openAnnotator: false,
                drawing: false,
                startX: 0, startY: 0,
                box: { x1: 0, y1: 0, x2: 0, y2: 0 },
                disp: { x: 0, y: 0, w: 0, h: 0 },
                onDown(e) {
                    const r = this.$refs.imgEl.getBoundingClientRect();
                    this.drawing = true;
                    this.startX = e.clientX - r.left;
                    this.startY = e.clientY - r.top;
                    this.disp = { x: this.startX, y: this.startY, w: 0, h: 0 };
                },
                onMove(e) {
                    if (!this.drawing) return;
                    const r = this.$refs.imgEl.getBoundingClientRect();
                    const cx = Math.max(0, Math.min(r.width, e.clientX - r.left));
                    const cy = Math.max(0, Math.min(r.height, e.clientY - r.top));
                    this.disp = {
                        x: Math.min(this.startX, cx),
                        y: Math.min(this.startY, cy),
                        w: Math.abs(cx - this.startX),
                        h: Math.abs(cy - this.startY)
                    };
                },
                onUp() {
                    if (!this.drawing) return;
                    this.drawing = false;
                    const img = this.$refs.imgEl;
                    const sx = (img.naturalWidth || img.clientWidth) / Math.max(1, img.clientWidth);
                    const sy = (img.naturalHeight || img.clientHeight) / Math.max(1, img.clientHeight);
                    this.box = {
                        x1: Math.round(this.disp.x * sx),
                        y1: Math.round(this.disp.y * sy),
                        x2: Math.round((this.disp.x + this.disp.w) * sx),
                        y2: Math.round((this.disp.y + this.disp.h) * sy)
                    };
                }
             }">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-bounding-box text-primary"></i>
                    <span>Khoanh vùng lỗi thủ công</span>
                </h2>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="openAnnotator = !openAnnotator" x-text="openAnnotator ? 'Thu gọn' : 'Mở công cụ'"></button>
            </div>
            <div class="qc-card-body" x-show="openAnnotator" x-cloak>
                <p class="small text-muted mb-2">Kéo chuột trực tiếp trên ảnh gốc để vẽ khung vùng lỗi mà AI bỏ sót:</p>
                <div class="position-relative d-inline-block w-100 mb-3 user-select-none"
                     style="cursor: crosshair; background: #090d16; border-radius: 8px; overflow: hidden;"
                     @mousedown.prevent="onDown($event)"
                     @mousemove.window="onMove($event)"
                     @mouseup.window="onUp()">
                    <img x-ref="imgEl"
                         src="<?= htmlspecialchars((string)$inspection['original_image'], ENT_QUOTES, 'UTF-8') ?>"
                         alt="Ảnh gốc để khoanh vùng"
                         class="w-100 d-block"
                         draggable="false">
                    <div x-show="disp.w > 2 && disp.h > 2"
                         class="position-absolute border border-2 border-warning"
                         style="background: rgba(245, 158, 11, 0.22); pointer-events: none;"
                         :style="`left:${disp.x}px; top:${disp.y}px; width:${disp.w}px; height:${disp.h}px;`"></div>
                </div>

                <form method="POST" action="index.php?page=inspection_detail&id=<?= (int)$inspection['id'] ?>">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="bbox_x1" :value="box.x1">
                    <input type="hidden" name="bbox_y1" :value="box.y1">
                    <input type="hidden" name="bbox_x2" :value="box.x2">
                    <input type="hidden" name="bbox_y2" :value="box.y2">

                    <div class="mb-2">
                        <label class="form-label small" for="manual_defect_code">Loại khuyết tật</label>
                        <select id="manual_defect_code" name="manual_defect_code" class="form-select form-select-sm" required>
                            <?php foreach (['crazing','inclusion','patches','pitted_surface','rolled-in_scale','scratches','crease','crescent_gap','oil_spot','punching_hole','rolled_pit','silk_spot','waist_folding','water_spot','welding_line'] as $dc): ?>
                                <option value="<?= $dc ?>"><?= htmlspecialchars(\App\Services\DefectTranslator::formatLabel($dc), ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="small font-mono text-muted mb-3">
                        BBox: [<span x-text="box.x1"></span>, <span x-text="box.y1"></span>, <span x-text="box.x2"></span>, <span x-text="box.y2"></span>]
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100" :disabled="box.x2 <= box.x1 || box.y2 <= box.y1">
                        <i class="bi bi-plus-square me-1"></i> Lưu vùng lỗi thủ công
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
