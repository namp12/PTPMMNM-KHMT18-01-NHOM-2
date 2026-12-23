<?php
$currentUser = \App\Controllers\AuthController::checkAuth();
$currentPage = (string)($_GET['page'] ?? ($currentUser ? 'dashboard' : 'login'));
$pageHeading = (string)($pageTitle ?? 'Hệ thống QC Bề mặt');
$isAdmin = ($currentUser['role'] ?? '') === 'admin';
$userInitial = mb_strtoupper(mb_substr((string)($currentUser['full_name'] ?? 'U'), 0, 1, 'UTF-8'), 'UTF-8');
$activeAndonCount = $currentUser ? \App\Services\OcapService::countActiveAndonStops() : 0;

$navPrimary = [
    [
        'id' => 'dashboard',
        'href' => 'index.php?page=dashboard',
        'icon' => 'bi-grid-1x2-fill',
        'label' => 'Tổng quan QC',
        'match' => ['dashboard'],
    ],
    [
        'id' => 'shifts',
        'href' => 'index.php?page=shifts',
        'icon' => 'bi-shield-lock-fill',
        'label' => 'Vận hành Ca & Andon',
        'match' => ['shifts', 'shift_handover_print'],
        'badge' => $activeAndonCount > 0 ? $activeAndonCount : null,
    ],
    [
        'id' => 'inspection',
        'href' => 'index.php?page=inspection',
        'icon' => 'bi-layers-fill',
        'label' => 'Lịch sử kiểm định',
        'match' => ['inspection', 'inspection_detail', 'inspection_print'],
    ],
    [
        'id' => 'inspection_create',
        'href' => 'index.php?page=inspection_create',
        'icon' => 'bi-plus-square-fill',
        'label' => 'Kiểm định đơn lẻ',
        'match' => ['inspection_create'],
    ],
    [
        'id' => 'inspection_batch',
        'href' => 'index.php?page=inspection_batch',
        'icon' => 'bi-images',
        'label' => 'Kiểm định hàng loạt',
        'match' => ['inspection_batch'],
    ],
    [
        'id' => 'inspection_camera',
        'href' => 'index.php?page=inspection_camera',
        'icon' => 'bi-camera-video-fill',
        'label' => 'Camera Realtime',
        'match' => ['inspection_camera'],
    ],
];

$navManage = [
    [
        'id' => 'batches',
        'href' => 'index.php?page=batches',
        'icon' => 'bi-boxes',
        'label' => 'Lô sản xuất & CoA',
        'match' => ['batches', 'batch_detail', 'batch_print'],
    ],
    [
        'id' => 'suppliers',
        'href' => 'index.php?page=suppliers',
        'icon' => 'bi-truck',
        'label' => 'Nhà cung cấp (IQC)',
        'match' => ['suppliers'],
    ],
    [
        'id' => 'standards',
        'href' => 'index.php?page=standards',
        'icon' => 'bi-rulers',
        'label' => 'Tiêu chuẩn & Mô phỏng',
        'match' => ['standards'],
    ],
    [
        'id' => 'ncr',
        'href' => 'index.php?page=ncr',
        'icon' => 'bi-clipboard2-pulse',
        'label' => 'NCR, MRB & 8D Report',
        'match' => ['ncr', 'ncr_8d_print'],
    ],
    [
        'id' => 'outbox',
        'href' => 'index.php?page=outbox',
        'icon' => 'bi-diagram-3-fill',
        'label' => 'Tích hợp ERP / WMS',
        'match' => ['outbox'],
    ],
    [
        'id' => 'models',
        'href' => 'index.php?page=models',
        'icon' => 'bi-cpu-fill',
        'label' => 'Mô hình AI & Active Learning',
        'match' => ['models'],
    ],
    [
        'id' => 'storage',
        'href' => 'index.php?page=storage',
        'icon' => 'bi-hdd-stack-fill',
        'label' => 'Lưu trữ & Trọng số',
        'match' => ['storage'],
    ],
];

if ($isAdmin) {
    $navManage[] = [
        'id' => 'users',
        'href' => 'index.php?page=users',
        'icon' => 'bi-people-fill',
        'label' => 'Nhân sự & Phân quyền',
        'match' => ['users'],
    ];
    $navManage[] = [
        'id' => 'security_logs',
        'href' => 'index.php?page=security_logs',
        'icon' => 'bi-shield-check',
        'label' => 'Nhật ký bảo mật',
        'match' => ['security_logs'],
    ];
}
?>
<!DOCTYPE html>
<html lang="vi" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageHeading, ENT_QUOTES, 'UTF-8') ?> — Hệ thống QC Bề mặt</title>

    <script>
        (function () {
            var savedTheme = localStorage.getItem('qc_theme') || 'light';
            document.documentElement.setAttribute('data-bs-theme', savedTheme);
        })();
    </script>

    <!-- Typography: Fira Sans & Fira Code -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600;700&family=Fira+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3 + Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet">

    <!-- Design System Styles -->
    <link href="assets/css/qc-design-system.css?v=3.0" rel="stylesheet">

    <!-- Chart.js & Alpine.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
</head>
<body x-data="qcShell()" @keydown.escape.window="sidebarOpen = false">

<?php if ($currentUser): ?>
<div class="qc-app" :class="{ 'sidebar-open': sidebarOpen, 'sidebar-collapsed': sidebarCollapsed }">
    <!-- Mobile Backdrop -->
    <div class="qc-sidebar-backdrop" @click="sidebarOpen = false" aria-hidden="true"></div>

    <!-- Fixed Collapsible Left Sidebar -->
    <aside class="qc-sidebar no-print" aria-label="Điều hướng chính">
        <div class="qc-sidebar-brand">
            <a href="index.php?page=dashboard" class="qc-brand-link" title="Hệ thống QC Bề mặt">
                <span class="qc-brand-mark"><i class="bi bi-eye-fill"></i></span>
                <span class="qc-brand-text">
                    <span class="qc-brand-title">QA / QC Control</span>
                    <span class="qc-brand-sub">AI Inspection Workspace</span>
                </span>
            </a>
            <button type="button" class="qc-icon-btn d-lg-none" @click="sidebarOpen = false" aria-label="Đóng menu">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <nav class="qc-sidebar-nav">
            <div class="qc-nav-group-label"><span>Vận hành</span><i class="bi bi-arrow-up-right"></i></div>
            <?php foreach ($navPrimary as $item): ?>
                <?php $isActive = in_array($currentPage, $item['match'], true); ?>
                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                   class="qc-nav-link <?= $isActive ? 'active' : '' ?>"
                   title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>"
                   <?= $isActive ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                    <span class="qc-nav-label d-flex justify-content-between align-items-center flex-fill">
                        <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="badge rounded-pill bg-danger font-mono ms-1"><?= (int)$item['badge'] ?></span>
                        <?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>

            <div class="qc-nav-group-label mt-2"><span>Hệ thống</span><i class="bi bi-sliders2"></i></div>
            <?php foreach ($navManage as $item): ?>
                <?php $isActive = in_array($currentPage, $item['match'], true); ?>
                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                   class="qc-nav-link <?= $isActive ? 'active' : '' ?>"
                   title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>"
                   <?= $isActive ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                    <span class="qc-nav-label d-flex justify-content-between align-items-center flex-fill">
                        <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="badge rounded-pill bg-danger font-mono ms-1"><?= (int)$item['badge'] ?></span>
                        <?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="qc-sidebar-footer">
            <div class="qc-user-card">
                <span class="qc-avatar"><?= htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <div class="qc-user-meta">
                    <div class="qc-user-name"><?= htmlspecialchars((string)($currentUser['full_name'] ?? $currentUser['username']), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="qc-user-role"><?= htmlspecialchars((string)($currentUser['role'] ?? 'operator'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </div>
    </aside>

    <!-- Main Workspace Column -->
    <div class="qc-main">
        <!-- Slim Sticky Topbar -->
        <header class="qc-topbar no-print">
            <div class="qc-topbar-left">
                <button type="button"
                        class="qc-icon-btn d-lg-none"
                        @click="sidebarOpen = !sidebarOpen"
                        aria-label="Mở thanh điều hướng">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <button type="button"
                        class="qc-icon-btn d-none d-lg-inline-flex"
                        @click="toggleCollapse()"
                        aria-label="Thu gọn thanh bên"
                        title="Thu gọn / Mở rộng menu">
                    <i class="bi" :class="sidebarCollapsed ? 'bi-layout-sidebar' : 'bi-layout-sidebar-inset'"></i>
                </button>
                <span class="qc-topbar-title"><?= htmlspecialchars($pageHeading, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <div class="qc-topbar-right">
                <!-- Quick Search -->
                <form method="GET" action="index.php" class="d-none d-md-flex align-items-center m-0">
                    <input type="hidden" name="page" value="inspection">
                    <div class="input-group input-group-sm" style="width: 210px;">
                        <span class="input-group-text bg-transparent border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="search"
                               name="keyword"
                               class="form-control border-start-0 font-mono"
                               placeholder="Tìm mã SP / lô..."
                               aria-label="Tìm nhanh mã sản phẩm hoặc mã lô">
                    </div>
                </form>

                <!-- Live AI Service Health Pill -->
                <span class="ai-health-pill"
                      :class="{ 'is-online': aiStatus === 'online', 'is-offline': aiStatus === 'offline' }"
                      :title="aiTooltip">
                    <span class="ai-health-dot"></span>
                    <span x-text="aiLabel">AI: Đang kiểm tra</span>
                </span>

                <a href="index.php?page=inspection_create" class="btn btn-primary btn-sm d-none d-sm-inline-flex align-items-center gap-1">
                    <i class="bi bi-plus-lg"></i>
                    <span>Kiểm định mới</span>
                </a>

                <button type="button"
                        class="qc-icon-btn"
                        @click="toggleTheme()"
                        aria-label="Đổi giao diện Sáng / Tối"
                        title="Đổi giao diện Sáng / Tối">
                    <i class="bi" :class="theme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill'"></i>
                </button>

                <div class="dropdown">
                    <button class="qc-icon-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Tài khoản">
                        <i class="bi bi-person-gear"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-semibold small"><?= htmlspecialchars((string)($currentUser['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-muted font-mono" style="font-size: 0.72rem;">
                                @<?= htmlspecialchars((string)($currentUser['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($currentUser['role'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </li>
                        <li>
                            <a class="dropdown-item small py-2" href="index.php?page=profile">
                                <i class="bi bi-person-badge me-2 text-muted"></i>Hồ sơ cá nhân
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item small py-2" href="index.php?page=change_password">
                                <i class="bi bi-key me-2 text-muted"></i>Đổi mật khẩu
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item small py-2" href="index.php?page=export_csv">
                                <i class="bi bi-download me-2 text-muted"></i>Xuất báo cáo CSV
                            </a>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <form method="POST" action="index.php?page=logout" class="m-0">
                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                <button type="submit" class="dropdown-item small py-2 text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i>Đăng xuất
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="qc-content">
            <?php if ($activeAndonCount > 0): ?>
                <div class="alert alert-danger border-danger shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-megaphone-fill fs-5 text-danger"></i>
                        <div>
                            <strong class="font-mono">ANDON DỪNG CHUYỀN ĐANG KÍCH HOẠT (<?= (int)$activeAndonCount ?> CẢNH BÁO OCAP):</strong>
                            <span class="small ms-1">Phát hiện quy luật lỗi bất thường trên dây chuyền. Trạm kiểm định trên lô vi phạm tạm khóa cho tới khi Trưởng ca lập biên bản xử lý.</span>
                        </div>
                    </div>
                    <a href="index.php?page=shifts#ocap" class="btn btn-danger btn-sm fw-semibold">
                        <i class="bi bi-tools me-1"></i>Xử lý Andon / OCAP
                    </a>
                </div>
            <?php endif; ?>
            <?= $content ?? '' ?>
        </main>

        <!-- Compact 3-Column Industrial QC Footer -->
        <footer class="footer-qc no-print">
            <div class="footer-qc-inner">
                <div class="row g-3 align-items-center">
                    <div class="col-md-5">
                        <div class="fw-semibold text-body d-flex align-items-center gap-2">
                            <i class="bi bi-shield-check text-primary"></i>
                            <span>Hệ thống Kiểm định Khuyết tật Bề mặt QC</span>
                        </div>
                        <div class="mt-1">Hệ thống kiểm định ngoại quan bề mặt sản phẩm bằng thị giác máy tính (PHP 8 + YOLOv8 FastAPI).</div>
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex flex-wrap gap-3">
                            <a href="index.php?page=dashboard">Tổng quan</a>
                            <a href="index.php?page=inspection">Lịch sử</a>
                            <a href="index.php?page=batches">Lô sản xuất</a>
                            <a href="index.php?page=models">Mô hình AI</a>
                        </div>
                    </div>
                    <div class="col-md-3 text-md-end font-mono">
                        <span>FIT4111 · Topic 23 · Nhóm 2</span>
                    </div>
                </div>
            </div>
        </footer>
    </div>
</div>
<?php else: ?>
    <!-- Guest / Login Full-Bleed Layout -->
    <main class="min-vh-100">
        <?= $content ?? '' ?>
    </main>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/qc-station.js?v=3.0"></script>
<script>
function qcShell() {
    return {
        sidebarOpen: false,
        sidebarCollapsed: localStorage.getItem('qc_sidebar_collapsed') === '1',
        theme: document.documentElement.getAttribute('data-bs-theme') || 'light',
        aiStatus: 'checking',
        aiLabel: 'AI: Kiểm tra...',
        aiTooltip: 'Đang kiểm tra kết nối FastAPI YOLOv8',
        init() {
            if (document.querySelector('.ai-health-pill')) {
                this.checkAiHealth();
                setInterval(() => this.checkAiHealth(), 30000);
            }
        },
        toggleCollapse() {
            this.sidebarCollapsed = !this.sidebarCollapsed;
            localStorage.setItem('qc_sidebar_collapsed', this.sidebarCollapsed ? '1' : '0');
        },
        toggleTheme() {
            this.theme = this.theme === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', this.theme);
            localStorage.setItem('qc_theme', this.theme);
            window.dispatchEvent(new CustomEvent('qc-theme-changed', { detail: { theme: this.theme } }));
        },
        async checkAiHealth() {
            try {
                const res = await fetch('index.php?page=ai_health', { credentials: 'same-origin' });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                if (data.status === 'healthy') {
                    this.aiStatus = 'online';
                    this.aiLabel = data.model_loaded ? 'AI: Online' : 'AI: Sẵn sàng';
                    this.aiTooltip = 'FastAPI YOLOv8 đang hoạt động';
                } else {
                    this.aiStatus = 'offline';
                    this.aiLabel = 'AI: Offline';
                    this.aiTooltip = 'FastAPI AI chưa phản hồi';
                }
            } catch (err) {
                this.aiStatus = 'offline';
                this.aiLabel = 'AI: Offline';
                this.aiTooltip = 'Không thể kết nối AI Service';
            }
        }
    };
}
</script>
</body>
</html>
