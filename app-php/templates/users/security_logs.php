<?php
$pageTitle = 'Nhật ký Bảo mật Hệ thống';
ob_start();
$logs = $logs ?? [];
$eventFilter = (string)($eventFilter ?? '');
?>

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-shield-check"></i>
            <span>An toàn thông tin (Admin)</span>
        </div>
        <h1 class="page-title">Nhật ký Sự kiện Bảo mật</h1>
        <p class="page-subtitle">Theo dõi các lượt đăng nhập thành công, thất bại, đổi mật khẩu và truy cập bị từ chối (RBAC)</p>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php?page=users" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-people me-1"></i> Nhân sự
        </a>
    </div>
</div>

<div class="qc-card mb-4">
    <div class="qc-card-body">
        <div class="qc-filter-pills">
            <a href="index.php?page=security_logs" class="qc-filter-pill <?= $eventFilter === '' ? 'active' : '' ?>">Tất cả</a>
            <a href="index.php?page=security_logs&event=LOGIN_SUCCESS" class="qc-filter-pill <?= $eventFilter === 'LOGIN_SUCCESS' ? 'active' : '' ?>">LOGIN_SUCCESS</a>
            <a href="index.php?page=security_logs&event=LOGIN_FAILED" class="qc-filter-pill <?= $eventFilter === 'LOGIN_FAILED' ? 'active' : '' ?>">LOGIN_FAILED</a>
            <a href="index.php?page=security_logs&event=LOGIN_LOCKED" class="qc-filter-pill <?= $eventFilter === 'LOGIN_LOCKED' ? 'active' : '' ?>">LOGIN_LOCKED</a>
            <a href="index.php?page=security_logs&event=RBAC_DENIED" class="qc-filter-pill <?= $eventFilter === 'RBAC_DENIED' ? 'active' : '' ?>">RBAC_DENIED</a>
            <a href="index.php?page=security_logs&event=CSRF_FAILED" class="qc-filter-pill <?= $eventFilter === 'CSRF_FAILED' ? 'active' : '' ?>">CSRF_FAILED</a>
            <a href="index.php?page=security_logs&event=RATE_LIMITED" class="qc-filter-pill <?= $eventFilter === 'RATE_LIMITED' ? 'active' : '' ?>">RATE_LIMITED</a>
            <a href="index.php?page=security_logs&event=PASSWORD_CHANGED" class="qc-filter-pill <?= $eventFilter === 'PASSWORD_CHANGED' ? 'active' : '' ?>">PASSWORD_CHANGED</a>
        </div>
    </div>
</div>

<div class="qc-card overflow-hidden">
    <div class="table-responsive">
        <table class="table table-modern mb-0">
            <thead>
                <tr>
                    <th>Thời gian</th>
                    <th>Sự kiện</th>
                    <th>Tài khoản</th>
                    <th>Địa chỉ IP</th>
                    <th>Chi tiết</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="5" class="text-center py-4 text-muted small">Chưa có sự kiện bảo mật nào được ghi nhận.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <?php
                            $ev = (string)($log['event'] ?? '');
                            $pill = $ev === 'LOGIN_SUCCESS' ? 'status-ok' : (($ev === 'LOGIN_FAILED' || $ev === 'RBAC_DENIED') ? 'status-defect' : 'status-accent');
                        ?>
                        <tr>
                            <td class="font-mono small text-muted"><?= htmlspecialchars((string)($log['ts'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="status-pill <?= $pill ?> font-mono"><?= htmlspecialchars($ev, ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td class="font-mono fw-semibold small"><?= htmlspecialchars((string)($log['user'] ?? 'guest'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="font-mono small"><?= htmlspecialchars((string)($log['ip'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="small text-muted"><?= htmlspecialchars((string)($log['detail'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
