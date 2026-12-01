<?php
$pageTitle = "Đăng nhập - QC Surface Defect Detection";
ob_start();
?>
<div class="row justify-content-center align-items-center" style="min-height: 76vh;">
    <div class="col-lg-9 col-xl-8">
        <div class="card shadow-lg border-0 overflow-hidden">
            <div class="row g-0">
                <!-- Left Hero Panel -->
                <div class="col-md-5 login-hero p-4 p-lg-5 d-flex flex-column justify-content-between">
                    <div>
                        <span class="badge bg-white bg-opacity-10 border border-light border-opacity-25 mb-3 px-3 py-2">
                            <i class="bi bi-cpu me-1"></i> ĐỀ TÀI 23 &bull; FIT4111
                        </span>
                        <h3 class="fw-bold mb-3">Kiểm Định Bề Mặt Thông Minh</h3>
                        <p class="small text-white-50 mb-4">
                            Tự động phát hiện 6 nhóm khuyết tật bề mặt công nghiệp (vết xước, vết rạn, rỗ khí, tạp chất, vảy cán, mảng bám) và lưu vết đánh giá QC.
                        </p>
                    </div>
                    <div class="small text-white-50">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="bi bi-check2-circle text-info"></i> Đối chiếu song song &amp; Zoom ảnh
                        </div>
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="bi bi-check2-circle text-info"></i> Chấm lại khi dịch vụ AI phục hồi
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-check2-circle text-info"></i> Dashboard lô hàng &amp; Xuất CSV/In phiếu
                        </div>
                    </div>
                </div>

                <!-- Right Login Form -->
                <div class="col-md-7 bg-white p-4 p-lg-5" x-data="{ showPass: false }">
                    <div class="mb-4">
                        <h4 class="fw-bold mb-1">Đăng nhập hệ thống QC</h4>
                        <p class="text-muted small mb-0">Vui lòng nhập tài khoản nhân viên kiểm định chất lượng</p>
                    </div>

                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger py-2 small" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="index.php?page=login">
                        <?= \App\Services\SecurityHelper::csrfField() ?>

                        <div class="mb-3">
                            <label for="username" class="form-label fw-semibold small">Tên đăng nhập</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                                <input type="text" class="form-control" id="username" name="username" maxlength="50" autocomplete="username" placeholder="Nhập tài khoản QC" required autofocus>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="password" class="form-label fw-semibold small">Mật khẩu</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-key"></i></span>
                                <input :type="showPass ? 'text' : 'password'"
                                       class="form-control"
                                       id="password"
                                       name="password"
                                       maxlength="128"
                                       autocomplete="current-password"
                                       placeholder="••••••••"
                                       required>
                                <button type="button" class="btn btn-outline-secondary" @click="showPass = !showPass" title="Hiện / ẩn mật khẩu">
                                    <i class="bi" :class="showPass ? 'bi-eye-slash' : 'bi-eye'"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold shadow-sm">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Đăng nhập vào cổng QC
                        </button>
                    </form>

                    <div class="mt-4 p-3 bg-light rounded-3 small text-muted">
                        <i class="bi bi-shield-lock-fill text-primary me-1"></i>
                        Được bảo vệ bởi CSRF Token, HttpOnly Cookie, BCRYPT và tự động tạm khóa sau 5 lần nhập sai.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
