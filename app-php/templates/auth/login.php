<?php
$pageTitle = 'Đăng nhập hệ thống';
ob_start();
?>

<div class="login-shell" x-data="{ username: '<?= htmlspecialchars((string)($_POST['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>', password: '', showPw: false, fillDemo(u) { this.username = u; this.password = 'password'; } }">
    <!-- Left Architectural Brand Panel -->
    <section class="login-brand-panel" aria-label="Giới thiệu hệ thống">
        <div>
            <div class="d-flex align-items-center gap-3 mb-5">
                <span class="qc-brand-mark" style="width: 42px; height: 42px; font-size: 1.25rem;">
                    <i class="bi bi-eye-fill"></i>
                </span>
                <div>
                    <div class="fw-bold fs-5 text-white" style="letter-spacing: -0.02em;">QC Khuyết tật Bề mặt</div>
                    <div class="font-mono text-uppercase" style="font-size: 0.72rem; color: #94a3b8; letter-spacing: 0.08em;">
                        Nền tảng Thị giác AI Công nghiệp
                    </div>
                </div>
            </div>

            <div class="my-4" style="max-width: 500px;">
                <span class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill font-mono mb-3"
                      style="font-size: 0.72rem; background: rgba(99, 102, 241, 0.16); color: #a5b4fc; border: 1px solid rgba(99, 102, 241, 0.35);">
                    <i class="bi bi-cpu-fill"></i> YOLOv8 + CLAHE + MYSQL AUDIT
                </span>
                <h1 class="fw-bold text-white mb-3" style="font-size: 2.25rem; letter-spacing: -0.03em; line-height: 1.18;">
                    Kiểm định khuyết tật bề mặt chính xác theo thời gian thực.
                </h1>
                <p style="color: #94a3b8; font-size: 0.96rem; line-height: 1.65;">
                    Phát hiện tự động 6 nhóm lỗi bề mặt công nghiệp, hiệu chỉnh ngưỡng tin cậy động, so sánh trực quan Trước / Sau và lưu vết kiểm định chuẩn ISO cho từng lô sản xuất.
                </p>
            </div>
        </div>

        <div class="row g-3" style="max-width: 520px;">
            <div class="col-6">
                <div class="p-3 rounded-3" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(148,163,184,0.16);">
                    <div class="font-mono fw-bold fs-4 text-white">6 Classes</div>
                    <div class="small" style="color: #94a3b8;">Crazing · Inclusion · Patches · Pitted · Rolled · Scratches</div>
                </div>
            </div>
            <div class="col-6">
                <div class="p-3 rounded-3" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(148,163,184,0.16);">
                    <div class="font-mono fw-bold fs-4 text-white">Active QC</div>
                    <div class="small" style="color: #94a3b8;">Xác nhận thủ công, Hold lô hàng &amp; xuất dataset YOLO</div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center pt-3 border-top" style="border-color: rgba(148,163,184,0.14) !important; color: #64748b; font-size: 0.78rem;">
            <span>FIT4111 · Topic 23 · Nhóm 2</span>
            <span class="font-mono">PHP 8 + FastAPI</span>
        </div>
    </section>

    <!-- Right Sign-In Form Panel -->
    <section class="login-form-panel">
        <div class="login-card">
            <div class="d-flex align-items-center gap-2 d-lg-none mb-4">
                <span class="qc-brand-mark"><i class="bi bi-eye-fill"></i></span>
                <div>
                    <div class="fw-bold">QC Khuyết tật Bề mặt</div>
                    <div class="font-mono text-muted" style="font-size: 0.68rem;">THỊ GIÁC MÁY YOLOv8</div>
                </div>
            </div>

            <div class="mb-4">
                <h2 class="fw-bold mb-1" style="font-size: 1.4rem; letter-spacing: -0.02em;">Đăng nhập hệ thống</h2>
                <p class="text-muted small mb-0">Sử dụng tài khoản vận hành QC hoặc quản trị viên để tiếp tục.</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger d-flex align-items-start gap-2 py-2 px-3 small" role="alert">
                    <i class="bi bi-exclamation-octagon-fill mt-1 flex-shrink-0"></i>
                    <div><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="index.php?page=login" class="needs-validation" novalidate>
                <?= \App\Services\SecurityHelper::csrfField() ?>

                <div class="mb-3">
                    <label for="username" class="form-label">Tên đăng nhập</label>
                    <div class="input-group">
                        <span class="input-group-text bg-transparent"><i class="bi bi-person text-muted"></i></span>
                        <input type="text"
                               class="form-control"
                               id="username"
                               name="username"
                               x-model="username"
                               placeholder="vd: qc_operator"
                               autocomplete="username"
                               required
                               autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">Mật khẩu</label>
                    <div class="input-group">
                        <span class="input-group-text bg-transparent"><i class="bi bi-lock text-muted"></i></span>
                        <input :type="showPw ? 'text' : 'password'"
                               class="form-control"
                               id="password"
                               name="password"
                               x-model="password"
                               placeholder="Nhập mật khẩu"
                               autocomplete="current-password"
                               required>
                        <button type="button"
                                class="btn btn-outline-secondary"
                                @click="showPw = !showPw"
                                :aria-label="showPw ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'">
                            <i class="bi" :class="showPw ? 'bi-eye-slash' : 'bi-eye'"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold d-flex align-items-center justify-content-center gap-2">
                    <span>Đăng nhập vào trạm QC</span>
                    <i class="bi bi-arrow-right"></i>
                </button>
            </form>

            <div class="mt-4 pt-3 border-top">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted" style="font-size: 0.74rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em;">
                        Điền nhanh tài khoản mẫu
                    </span>
                    <span class="font-mono text-muted" style="font-size: 0.72rem;">Môi trường Demo</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary font-mono" @click="fillDemo('qc_operator')">
                        qc_operator
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary font-mono" @click="fillDemo('qc_lead')">
                        qc_lead
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary font-mono" @click="fillDemo('admin')">
                        admin
                    </button>
                </div>
            </div>
        </div>
    </section>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
