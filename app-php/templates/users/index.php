<?php
$pageTitle = "Quản lý Tài khoản QC (Admin)";
ob_start();
$users = $users ?? [];
?>

<div x-data="{ showCreate: false, resetUserId: null, resetUsername: '' }">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-people-fill text-primary me-2"></i>Quản lý Tài khoản &amp; Phân quyền QC</h4>
            <p class="text-muted small mb-0">Tạo tài khoản nhân viên, phân quyền (Operator / Lead / Admin) và đặt lại mật khẩu BCRYPT</p>
        </div>
        <button type="button" class="btn btn-primary btn-sm" @click="showCreate = !showCreate">
            <i class="bi bi-person-plus-fill me-1"></i> Thêm tài khoản mới
        </button>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Form tạo tài khoản mới -->
    <div class="card shadow-sm border-0 mb-4" x-show="showCreate" x-cloak>
        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-person-plus text-primary me-1"></i> Tạo tài khoản QC mới
        </div>
        <div class="card-body">
            <form method="POST" action="index.php?page=users" class="row g-3">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="create_user" value="1">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Tên đăng nhập <span class="text-danger">*</span></label>
                    <input type="text" name="username" class="form-control form-control-sm" placeholder="qc_staff_02" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Họ và tên <span class="text-danger">*</span></label>
                    <input type="text" name="full_name" class="form-control form-control-sm" placeholder="Pham Thi D" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Mật khẩu (tối thiểu 6 ký tự) <span class="text-danger">*</span></label>
                    <input type="password" name="password" class="form-control form-control-sm" minlength="6" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Vai trò</label>
                    <select name="role" class="form-select form-select-sm">
                        <option value="qc_operator">QC Operator (Nhân viên)</option>
                        <option value="qc_lead">QC Lead (Trưởng nhóm)</option>
                        <option value="admin">Admin (Quản trị)</option>
                    </select>
                </div>
                <div class="col-12 text-end">
                    <button type="button" class="btn btn-light btn-sm" @click="showCreate = false">Đóng</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Tạo tài khoản</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Danh sách tài khoản -->
    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase text-muted">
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
                        <tr>
                            <td class="text-muted fw-bold">#<?= (int)$u['id'] ?></td>
                            <td class="fw-bold"><code><?= htmlspecialchars($u['username']) ?></code></td>
                            <td><?= htmlspecialchars($u['full_name']) ?></td>
                            <td>
                                <span class="badge <?= $u['role'] === 'admin' ? 'bg-danger-subtle text-danger' : ($u['role'] === 'qc_lead' ? 'bg-primary-subtle text-primary' : 'bg-secondary-subtle text-secondary') ?>">
                                    <?= htmlspecialchars($u['role']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($u['is_active'])): ?>
                                    <span class="badge bg-success-subtle text-success">Đang hoạt động</span>
                                <?php else: ?>
                                    <span class="badge bg-dark">Đã khóa</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= date('d/m/Y', strtotime($u['created_at'])) ?></td>
                            <td class="text-end">
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm me-1"
                                        @click="resetUserId = <?= (int)$u['id'] ?>; resetUsername = '<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>'">
                                    <i class="bi bi-key"></i> Đổi mật khẩu
                                </button>
                                <?php if ((int)$u['id'] !== (int)$currentUser['id']): ?>
                                    <form method="POST" action="index.php?page=users" class="d-inline">
                                        <?= \App\Services\SecurityHelper::csrfField() ?>
                                        <input type="hidden" name="toggle_user_id" value="<?= (int)$u['id'] ?>">
                                        <input type="hidden" name="new_active" value="<?= !empty($u['is_active']) ? '0' : '1' ?>">
                                        <button type="submit" class="btn btn-sm <?= !empty($u['is_active']) ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                            <?= !empty($u['is_active']) ? 'Khóa' : 'Mở khóa' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Đặt lại mật khẩu -->
    <div x-show="resetUserId !== null"
         x-cloak
         class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center"
         style="background: rgba(15, 23, 42, 0.7); z-index: 1055;"
         @click.self="resetUserId = null">
        <div class="card shadow-lg border-0 mx-3" style="max-width: 420px; width: 100%;">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Đặt lại mật khẩu: <code x-text="resetUsername"></code></span>
                <button type="button" class="btn-close" @click="resetUserId = null"></button>
            </div>
            <form method="POST" action="index.php?page=users">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="reset_password_user_id" :value="resetUserId">
                <div class="card-body">
                    <label class="form-label small fw-semibold">Mật khẩu mới (tối thiểu 6 ký tự)</label>
                    <input type="password" name="new_password" class="form-control" minlength="6" required>
                </div>
                <div class="card-footer bg-white d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-light btn-sm" @click="resetUserId = null">Hủy</button>
                    <button type="submit" class="btn btn-primary btn-sm">Lưu mật khẩu mới</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
