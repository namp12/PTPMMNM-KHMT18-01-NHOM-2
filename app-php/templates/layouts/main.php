<?php
$currentUser = \App\Controllers\AuthController::checkAuth();
$currentPage = (string)($_GET['page'] ?? ($currentUser ? 'dashboard' : 'login'));
$pageHeading = (string)($pageTitle ?? 'Hệ thống QC Bề mặt');
$isAdmin = ($currentUser['role'] ?? '') === 'admin';
$userRoleRaw = (string)($currentUser['role'] ?? 'qc_operator');
$userRoleVi = match ($userRoleRaw) {
    'admin'      => 'Quản trị hệ thống',
    'qa_manager' => 'Quản lý QA',
    'qc_lead'    => 'Trưởng nhóm QC',
    default      => 'Nhân viên QC',
};
$isLeadOrUp = in_array($userRoleRaw, ['qc_lead', 'qa_manager', 'admin'], true);
$userInitial = mb_strtoupper(mb_substr((string)($currentUser['full_name'] ?? 'U'), 0, 1, 'UTF-8'), 'UTF-8');
$activeAndonCount = $currentUser ? \App\Services\OcapService::countActiveAndonStops() : 0;

$navPrimary = [];
if ($isLeadOrUp) {
    $navPrimary[] = [
        'id' => 'executive',
        'href' => 'index.php?page=executive',
        'icon' => 'bi-briefcase-fill',
        'label' => 'Báo cáo Sáng Giám đốc',
        'match' => ['executive'],
    ];
}
$navPrimary = array_merge($navPrimary, [
    [
        'id' => 'dashboard',
        'href' => 'index.php?page=dashboard',
        'icon' => 'bi-grid-1x2-fill',
        'label' => 'Tổng quan Điều hành',
        'match' => ['dashboard'],
    ],
    [
        'id' => 'inspection_create',
        'href' => 'index.php?page=inspection_create',
        'icon' => 'bi-plus-square-fill',
        'label' => 'Quét ảnh đơn lẻ',
        'match' => ['inspection_create'],
    ],
    [
        'id' => 'inspection_batch',
        'href' => 'index.php?page=inspection_batch',
        'icon' => 'bi-images',
        'label' => 'Quét đa ảnh / .ZIP',
        'match' => ['inspection_batch'],
    ],
    [
        'id' => 'inspection_camera',
        'href' => 'index.php?page=inspection_camera',
        'icon' => 'bi-camera-video-fill',
        'label' => 'Camera trực tiếp',
        'match' => ['inspection_camera'],
    ],
    [
        'id' => 'inspection',
        'href' => 'index.php?page=inspection',
        'icon' => 'bi-layers-fill',
        'label' => 'Lịch sử kiểm định',
        'match' => ['inspection', 'inspection_detail', 'inspection_print'],
    ],
]);

$navQms = [
    [
        'id' => 'batches',
        'href' => 'index.php?page=batches',
        'icon' => 'bi-boxes',
        'label' => 'Lô sản xuất & CoA',
        'match' => ['batches', 'batch_detail', 'batch_print'],
    ],
    [
        'id' => 'shifts',
        'href' => 'index.php?page=shifts',
        'icon' => 'bi-shield-lock-fill',
        'label' => 'Ca SX, Khóa sổ & Andon',
        'match' => ['shifts', 'shift_handover_print'],
        'badge' => $activeAndonCount > 0 ? $activeAndonCount : null,
    ],
    [
        'id' => 'ncr',
        'href' => 'index.php?page=ncr',
        'icon' => 'bi-clipboard2-pulse',
        'label' => 'Hồ sơ Lỗi NCR & 8D',
        'match' => ['ncr', 'ncr_8d_print'],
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
        'label' => 'Tiêu chuẩn kiểm tra',
        'match' => ['standards'],
    ],
    [
        'id' => 'complaints',
        'href' => 'index.php?page=complaints',
        'icon' => 'bi-shield-exclamation',
        'label' => 'Khiếu nại khách (RMA)',
        'match' => ['complaints'],
    ],
];

$navTech = [
    [
        'id' => 'company_settings',
        'href' => 'index.php?page=company_settings',
        'icon' => 'bi-building-gear',
        'label' => 'Thương hiệu & Zalo/TG',
        'match' => ['company_settings'],
    ],
    [
        'id' => 'models',
        'href' => 'index.php?page=models',
        'icon' => 'bi-cpu-fill',
        'label' => 'Mô hình AI & Tự học',
        'match' => ['models'],
    ],
    [
        'id' => 'outbox',
        'href' => 'index.php?page=outbox',
        'icon' => 'bi-diagram-3-fill',
        'label' => 'Tích hợp ERP / WMS',
        'match' => ['outbox'],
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
    $navTech[] = [
        'id' => 'users',
        'href' => 'index.php?page=users',
        'icon' => 'bi-people-fill',
        'label' => 'Nhân sự & Phân quyền',
        'match' => ['users'],
    ];
    $navTech[] = [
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

    <!-- Typography: Be Vietnam Pro (tối ưu dấu tiếng Việt) & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3 + Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet">

    <!-- Design System Styles -->
    <link href="assets/css/qc-design-system.css?v=3.7" rel="stylesheet">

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
            <div class="qc-nav-group-label"><span>Vận hành Trạm QC</span><i class="bi bi-arrow-up-right"></i></div>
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

            <div x-show="!simpleMode">
                <div class="qc-nav-group-label mt-2"><span>Quản trị Sản xuất (QMS)</span><i class="bi bi-clipboard-check"></i></div>
                <?php foreach ($navQms as $item): ?>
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
            </div>

            <?php if ($isLeadOrUp): ?>
                <div x-show="!simpleMode">
                    <div class="qc-nav-group-label mt-2"><span>Kỹ thuật AI &amp; Quản trị</span><i class="bi bi-sliders2"></i></div>
                    <?php foreach ($navTech as $item): ?>
                        <?php $isActive = in_array($currentPage, $item['match'], true); ?>
                        <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                           class="qc-nav-link <?= $isActive ? 'active' : '' ?>"
                           title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>"
                           <?= $isActive ? 'aria-current="page"' : '' ?>>
                            <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                            <span class="qc-nav-label d-flex justify-content-between align-items-center flex-fill">
                                <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </nav>

        <div class="qc-sidebar-footer">
            <div class="qc-user-card">
                <span class="qc-avatar"><?= htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <div class="qc-user-meta">
                    <div class="qc-user-name"><?= htmlspecialchars((string)($currentUser['full_name'] ?? $currentUser['username']), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="qc-user-role"><?= htmlspecialchars($userRoleVi, ENT_QUOTES, 'UTF-8') ?></div>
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
                        class="qc-mode-pill d-none d-xl-inline-flex"
                        :class="{ 'is-simple': simpleMode }"
                        @click="toggleSimpleMode()"
                        title="Bật chế độ Công nhân tối giản (ẩn menu kỹ thuật) hoặc Chế độ Quản trị đầy đủ">
                    <i class="bi" :class="simpleMode ? 'bi-person-workspace' : 'bi-building-gear'"></i>
                    <span x-text="simpleMode ? 'Chế độ Công nhân' : 'Chế độ Quản trị'"></span>
                </button>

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

        <!-- Enterprise 4-Column QMS Footer -->
        <?php $footerCompany = \App\Services\CompanySettingsService::get(); ?>
        <footer class="footer-qc no-print">
            <div class="footer-qc-inner">
                <div class="row g-4">
                    <div class="col-lg-4 col-md-6">
                        <div class="fw-bold text-body d-flex align-items-center gap-2 mb-2" style="font-size: 0.95rem;">
                            <i class="bi bi-shield-check text-primary fs-5"></i>
                            <span><?= htmlspecialchars((string)$footerCompany['company_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="small mb-2"><?= htmlspecialchars((string)$footerCompany['plant_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="small text-muted d-flex flex-column gap-1" style="font-size: 0.78rem;">
                            <span><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars((string)$footerCompany['address'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span><i class="bi bi-telephone me-1"></i>Hotline QA: <strong><?= htmlspecialchars((string)$footerCompany['hotline'], ENT_QUOTES, 'UTF-8') ?></strong> · MST: <span class="font-mono"><?= htmlspecialchars((string)$footerCompany['tax_code'], ENT_QUOTES, 'UTF-8') ?></span></span>
                        </div>
                    </div>

                    <div class="col-lg-2 col-6">
                        <div class="footer-qc-title">Vận hành QC</div>
                        <ul class="footer-qc-links">
                            <li><a href="index.php?page=dashboard">Tổng quan Điều hành</a></li>
                            <li><a href="index.php?page=inspection_create">Quét ảnh đơn lẻ</a></li>
                            <li><a href="index.php?page=inspection_batch">Quét đa ảnh / .ZIP</a></li>
                            <li><a href="index.php?page=inspection_camera">Camera trực tiếp</a></li>
                        </ul>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="footer-qc-title">Quản trị Sản xuất (QMS)</div>
                        <ul class="footer-qc-links">
                            <li><a href="index.php?page=executive">Báo cáo Sáng Giám đốc</a></li>
                            <li><a href="index.php?page=batches">Lô sản xuất &amp; Cấp CoA</a></li>
                            <li><a href="index.php?page=shifts">Ca SX, Khóa sổ &amp; Andon</a></li>
                            <li><a href="index.php?page=ncr">Hồ sơ Lỗi NCR &amp; 8D</a></li>
                            <li><a href="index.php?page=complaints">Khiếu nại khách (RMA)</a></li>
                        </ul>
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <div class="footer-qc-title">Nền tảng &amp; Bảo mật</div>
                        <div class="small d-flex flex-column gap-2">
                            <div><span class="status-pill status-ok"><i class="bi bi-check-circle-fill"></i> Bảo vệ bằng chứng SHA-256</span></div>
                            <div><span class="status-pill status-neutral"><i class="bi bi-cpu"></i> YOLOv8 FastAPI + PHP 8 QMS</span></div>
                            <div class="text-muted" style="font-size: 0.76rem;">Hỗ trợ chữ ký điện tử 3 cấp, tích hợp ERP/WMS Outbox HMAC và tem mã QR chứng nhận khách hàng.</div>
                        </div>
                    </div>
                </div>

                <div class="footer-qc-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>© <?= date('Y') ?> <strong>Hệ thống Kiểm soát Chất lượng Sản xuất (AI QMS/MES)</strong> · Bảo lưu mọi quyền.</div>
                    <div class="font-mono text-muted">FIT4111 · Đề tài 23 · Nhóm 2 · Phiên bản v3.4</div>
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
        simpleMode: localStorage.getItem('qc_simple_mode') === '1',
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
        toggleSimpleMode() {
            this.simpleMode = !this.simpleMode;
            localStorage.setItem('qc_simple_mode', this.simpleMode ? '1' : '0');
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
