<?php
$pageTitle = "Đăng nhập - QC Surface Defect Detection";
ob_start();
?>
<div class="row justify-content-center align-items-center" style="min-height: 70vh;">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <div class="text-center mb-4">
                    <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex p-3 mb-2">
                        <i class="bi bi-shield-check fs-2"></i>
                    </div>
                    <h4 class="fw-bold mb-1">Cổng Kiểm Định QC</h4>
                    <p class="text-muted small">Hệ thống nhận diện khuyết tật bề mặt vật liệu</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger py-2 small" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="index.php?page=login">
                    <div class="mb-3">
                        <label for="username" class="form-label fw-semibold small">Tên đăng nhập</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                            <input type="text" class="form-control" id="username" name="username" placeholder="qc_operator" required autofocus>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label fw-semibold small">Mật khẩu</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-key"></i></span>
                            <input type="password" class="form-control" id="password" name="password" placeholder="••••••••" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Đăng nhập hệ thống
                    </button>
                </form>

                <div class="mt-4 p-3 bg-light rounded small text-muted">
                    <div class="fw-bold mb-1"><i class="bi bi-info-circle me-1"></i> Tài khoản chạy thử nghiệm:</div>
                    <div>QC Operator: <code>qc_operator</code> / <code>password123</code></div>
                    <div>QC Lead: <code>qc_lead</code> / <code>password123</code></div>
                    <div>Quản trị: <code>admin</code> / <code>admin123</code></div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
