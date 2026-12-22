<?php
$pageTitle = 'Nhân sự & Phân quyền QC';
ob_start();
$users = $users ?? [];
?>

<div x-data="{
        showCreate: false,
        resetUserId: null,
        resetUsername: '',
        openReset(id, username) {
            this.resetUserId = id;
            this.resetUsername = username;
            this.$nextTick(() => {
                if (this.$refs.newPasswordInput) this.$refs.newPasswordInput.focus();
            });
        }
     }"
     @keydown.escape.window="resetUserId = null">

    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-shield-lock-fill"></i>
                <span>Quản trị hệ thống</span>
            </div>
            <h1 class="page-title">Tài Khoản &amp; Phân Quyền QC</h1>
            <p class="page-subtitle">Tạo tài khoản nhân viên, phân quyền (Operator / Lead / Admin) và đặt lại mật khẩu BCRYPT</p>
        </div>
        <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 px-3" @click="showCreate = !showCreate">
            <i class="bi bi-person-plus-fill"></i>
            <span>Thêm tài khoản mới</span>
        </button>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-check-circle-fill"></i>
            <div><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <!-- Collapsible Create User Form -->
    <div class="qc-card mb-4" x-show="showCreate" x-cloak style="border-top: 3px solid var(--qc-accent);">
        <div class="qc-card-header">
            <h2 class="qc-card-title">
                <i class="bi bi-person-plus text-primary"></i>
                <span>Tạo tài khoản QC mới</span>
            </h2>
            <button type="button" class="btn-close" aria-label="Đóng" @click="showCreate = false"></button>
        </div>
        <div class="qc-card-body">
            <form method="POST" action="index.php?page=users" class="row g-3">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="create_user" value="1">
                <div class="col-md-3">
                    <label class="form-label" for="create_username">Tên đăng nhập <span class="text-danger">*</span></label>
                    <input type="text" id="create_username" name="username" class="form-control form-control-sm font-mono" placeholder="qc_staff_02" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="create_fullname">Họ và tên <span class="text-danger">*</span></label>
                    <input type="text" id="create_fullname" name="full_name" class="form-control form-control-sm" placeholder="Pham Thi D" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="create_password">Mật khẩu (tối thiểu 6 ký tự) <span class="text-danger">*</span></label>
                    <input type="password" id="create_password" name="password" class="form-control form-control-sm" minlength="6" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="create_role">Vai trò</label>
                    <select id="create_role" name="role" class="form-select form-select-sm">
                        <option value="qc_operator">QC Operator (Nhân viên)</option>
                        <option value="qc_lead">QC Lead (Trưởng nhóm)</option>
                        <option value="qa_manager">QA Manager (Quản lý Chất lượng)</option>
                        <option value="admin">Admin (Quản trị)</option>
                    </select>
                </div>
                <div class="col-12 d-flex justify-content-end gap-2 pt-2 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="showCreate = false">Đóng</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Tạo tài khoản</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Users Table -->
    <div class="qc-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-modern mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tên đăng nhập</th>
                        <th>Họ và tên</th>
                        <th>Vai trò</th>
                        <th>Trạng thái</th>
                        <th>Ngày tạo</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php $role = (string)($u['role'] ?? 'qc_operator'); ?>
                        <tr>
                            <td class="text-muted font-mono small">#<?= (int)$u['id'] ?></td>
                            <td class="fw-semibold font-mono"><code><?= htmlspecialchars((string)$u['username'], ENT_QUOTES, 'UTF-8') ?></code></td>
                            <td class="fw-medium"><?= htmlspecialchars((string)$u['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <span class="status-pill font-mono <?= $role === 'admin' ? 'status-defect' : ($role === 'qa_manager' ? 'status-ok' : ($role === 'qc_lead' ? 'status-accent' : 'status-neutral')) ?>">
                                    <?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($u['is_active'])): ?>
                                    <span class="status-pill status-ok">Đang hoạt động</span>
                                <?php else: ?>
                                    <span class="status-pill status-neutral">Đã khóa</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted font-mono"><?= !empty($u['created_at']) ? date('d/m/Y', strtotime((string)$u['created_at'])) : '--' ?></td>
                            <td class="text-end">
                                <div class="d-inline-flex align-items-center gap-1">
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm"
                                            @click="openReset(<?= (int)$u['id'] ?>, '<?= htmlspecialchars((string)$u['username'], ENT_QUOTES, 'UTF-8') ?>')">
                                        <i class="bi bi-key"></i> Đổi mật khẩu
                                    </button>
                                    <?php if ((int)$u['id'] !== (int)$currentUser['id']): ?>
                                        <form method="POST" action="index.php?page=users" class="m-0">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="toggle_user_id" value="<?= (int)$u['id'] ?>">
                                            <input type="hidden" name="new_active" value="<?= !empty($u['is_active']) ? '0' : '1' ?>">
                                            <button type="submit" class="btn btn-sm <?= !empty($u['is_active']) ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                <?= !empty($u['is_active']) ? 'Khóa' : 'Mở khóa' ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Accessible Password Reset Modal -->
    <template x-if="resetUserId !== null">
        <div role="dialog"
             aria-modal="true"
             aria-labelledby="resetPwTitle"
             class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center p-3"
             style="background: rgba(9, 13, 22, 0.72); backdrop-filter: blur(4px); z-index: 1055;"
             @click.self="resetUserId = null">
            <div class="qc-card shadow-lg w-100" style="max-width: 420px;">
                <div class="qc-card-header">
                    <h2 id="resetPwTitle" class="qc-card-title mb-0">
                        <span>Đặt lại mật khẩu:</span>
                        <code x-text="resetUsername"></code>
                    </h2>
                    <button type="button" class="btn-close" aria-label="Đóng" @click="resetUserId = null"></button>
                </div>
                <form method="POST" action="index.php?page=users">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="reset_password_user_id" :value="resetUserId">
                    <div class="qc-card-body">
                        <label class="form-label" for="new_password_modal">Mật khẩu mới (tối thiểu 6 ký tự)</label>
                        <input type="password" id="new_password_modal" x-ref="newPasswordInput" name="new_password" class="form-control" minlength="6" required>
                    </div>
                    <div class="qc-card-header border-top border-bottom-0 justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="resetUserId = null">Hủy (Esc)</button>
                        <button type="submit" class="btn btn-primary btn-sm">Lưu mật khẩu mới</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
