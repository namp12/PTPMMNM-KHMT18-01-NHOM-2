<?php
$pageTitle = 'Đổi mật khẩu cá nhân';
ob_start();
?>

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-key-fill"></i>
            <span>Bảo mật tài khoản</span>
        </div>
        <h1 class="page-title">Đổi Mật khẩu Cá nhân</h1>
        <p class="page-subtitle">Cập nhật mật khẩu mới (tối thiểu 8 ký tự, gồm cả chữ cái và chữ số)</p>
    </div>
    <a href="index.php?page=dashboard" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Tổng quan
    </a>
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

<div class="qc-card" style="max-width: 520px;">
    <div class="qc-card-header">
        <h2 class="qc-card-title">
            <i class="bi bi-shield-lock text-primary"></i>
            <span>Thông tin mật khẩu</span>
        </h2>
    </div>
    <div class="qc-card-body">
        <form method="POST" action="index.php?page=change_password">
            <?= \App\Services\SecurityHelper::csrfField() ?>
            <div class="mb-3">
                <label class="form-label" for="current_password">Mật khẩu hiện tại <span class="text-danger">*</span></label>
                <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
            </div>
            <div class="mb-3">
                <label class="form-label" for="new_password">Mật khẩu mới <span class="text-danger">*</span></label>
                <input type="password" id="new_password" name="new_password" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
            <div class="mb-4">
                <label class="form-label" for="confirm_password">Xác nhận mật khẩu mới <span class="text-danger">*</span></label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary fw-semibold px-4">
                <i class="bi bi-check2-circle me-1"></i> Cập nhật mật khẩu
            </button>
        </form>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
