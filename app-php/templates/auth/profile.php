<?php
$pageTitle = 'Hồ sơ Cá nhân';
ob_start();
$profile = $profile ?? [];
$myStats = $myStats ?? ['uploaded' => 0, 'overrides' => 0];
?>

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-person-badge-fill"></i>
            <span>Tài khoản của tôi</span>
        </div>
        <h1 class="page-title">Hồ sơ Cá nhân</h1>
        <p class="page-subtitle">Cập nhật thông tin hiển thị và xem thống kê hoạt động kiểm định của bạn</p>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php?page=change_password" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-key me-1"></i> Đổi mật khẩu
        </a>
        <a href="index.php?page=dashboard" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Tổng quan
        </a>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-person-lines-fill text-primary"></i>
                    <span>Thông tin tài khoản</span>
                </h2>
                <span class="status-pill status-accent font-mono"><?= htmlspecialchars((string)($profile['role'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=profile">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <div class="mb-3">
                        <label class="form-label" for="prof_username">Tên đăng nhập</label>
                        <input type="text" id="prof_username" class="form-control font-mono" value="<?= htmlspecialchars((string)($profile['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" disabled>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="prof_fullname">Họ và tên hiển thị <span class="text-danger">*</span></label>
                        <input type="text" id="prof_fullname" name="full_name" class="form-control" value="<?= htmlspecialchars((string)($profile['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="100" required>
                    </div>
                    <button type="submit" class="btn btn-primary fw-semibold px-4">
                        <i class="bi bi-save me-1"></i> Lưu thay đổi
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="qc-card h-100">
            <div class="qc-card-header">
                <h2 class="qc-card-title">
                    <i class="bi bi-bar-chart-line text-primary"></i>
                    <span>Thống kê hoạt động cá nhân</span>
                </h2>
            </div>
            <div class="qc-card-body">
                <div class="row g-3 text-center">
                    <div class="col-6">
                        <div class="p-3 rounded-3 border" style="background: var(--qc-surface-subtle);">
                            <div class="small text-muted mb-1">Mẫu đã quét</div>
                            <div class="fs-3 fw-bold font-mono text-primary"><?= (int)$myStats['uploaded'] ?></div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 rounded-3 border" style="background: var(--qc-surface-subtle);">
                            <div class="small text-muted mb-1">Lần sửa nhãn QC</div>
                            <div class="fs-3 fw-bold font-mono" style="color: var(--qc-pending);"><?= (int)$myStats['overrides'] ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
