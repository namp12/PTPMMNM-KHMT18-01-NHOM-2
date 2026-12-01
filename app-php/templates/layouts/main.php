<?php
$currentUser = \App\Controllers\AuthController::checkAuth();
$currentPage = $_GET['page'] ?? 'inspection';
?>
<!DOCTYPE html>
<html lang="vi" x-data="{ theme: localStorage.getItem('qc_theme') || 'light' }" :data-bs-theme="theme">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Hệ thống Kiểm định Lỗi Bề mặt (QC AI)' ?></title>
    <!-- Bootstrap 5 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Chart.js & Alpine.js (CDN - không cần build step) -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
</head>
<body>
    <!-- Top Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-qc sticky-top shadow-sm py-2">
        <div class="container-fluid px-4">
            <a class="navbar-brand navbar-brand-factory d-flex align-items-center gap-2" href="index.php?page=dashboard">
                <span class="bg-primary bg-gradient text-white rounded-3 px-2 py-1 d-inline-flex align-items-center">
                    <i class="bi bi-cpu-fill fs-5"></i>
                </span>
                <span>SURFACE DEFECT QC</span>
                <span class="badge bg-white bg-opacity-10 text-info border border-info-subtle" style="font-size: 0.65rem;">v1.0</span>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navMenu">
                <?php if ($currentUser): ?>
                    <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3 gap-1">
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'dashboard' ? 'active fw-semibold' : '' ?>" href="index.php?page=dashboard">
                                <i class="bi bi-bar-chart-line-fill me-1"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= in_array($currentPage, ['inspection', 'inspection_detail'], true) ? 'active fw-semibold' : '' ?>" href="index.php?page=inspection">
                                <i class="bi bi-grid-3x3-gap me-1"></i> Danh sách
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'inspection_create' ? 'active fw-semibold' : '' ?>" href="index.php?page=inspection_create">
                                <i class="bi bi-cloud-arrow-up-fill me-1"></i> Quét ảnh
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'inspection_batch' ? 'active fw-semibold' : '' ?>" href="index.php?page=inspection_batch">
                                <i class="bi bi-images me-1"></i> Hàng loạt
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'inspection_camera' ? 'active fw-semibold' : '' ?>" href="index.php?page=inspection_camera">
                                <i class="bi bi-camera-video-fill me-1"></i> Camera
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'batches' ? 'active fw-semibold' : '' ?>" href="index.php?page=batches">
                                <i class="bi bi-layers-fill me-1"></i> Lô &amp; Lỗi
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'models' ? 'active fw-semibold' : '' ?>" href="index.php?page=models">
                                <i class="bi bi-cpu me-1"></i> Mô hình AI
                            </a>
                        </li>
                        <?php if (($currentUser['role'] ?? '') === 'admin'): ?>
                            <li class="nav-item">
                                <a class="nav-link <?= $currentPage === 'users' ? 'active fw-semibold' : '' ?>" href="index.php?page=users">
                                    <i class="bi bi-people-fill me-1"></i> Tài khoản
                                </a>
                            </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link" href="index.php?page=export_csv" target="_blank">
                                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Xuất CSV
                            </a>
                        </li>
                    </ul>

                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <!-- Live Python AI Status Indicator (Alpine.js) -->
                        <div x-data="{
                                status: 'checking',
                                modelLabel: 'Đang kiểm tra AI...',
                                async check() {
                                    this.status = 'checking';
                                    try {
                                        const res = await fetch('index.php?page=ai_health');
                                        const data = await res.json();
                                        if (data.status === 'healthy') {
                                            this.status = 'online';
                                            this.modelLabel = data.model_loaded ? 'AI Online (YOLOv8)' : 'AI Online (OpenCV Baseline)';
                                        } else {
                                            this.status = 'offline';
                                            this.modelLabel = 'AI Offline';
                                        }
                                    } catch (e) {
                                        this.status = 'offline';
                                        this.modelLabel = 'AI Offline';
                                    }
                                }
                             }"
                             x-init="check()">
                            <button type="button" class="ai-pill" @click="check()" title="Nhấn để kiểm tra lại kết nối dịch vụ Python AI">
                                <span class="ai-dot"
                                      :class="{
                                        'ai-dot-online': status === 'online',
                                        'ai-dot-offline': status === 'offline',
                                        'ai-dot-checking': status === 'checking'
                                      }"></span>
                                <span x-text="modelLabel"></span>
                            </button>
                        </div>

                        <!-- Dark / Light Theme Switcher -->
                        <button type="button"
                                class="ai-pill"
                                @click="theme = (theme === 'dark' ? 'light' : 'dark'); localStorage.setItem('qc_theme', theme)"
                                title="Chuyển chế độ Sáng / Tối">
                            <i class="bi" :class="theme === 'dark' ? 'bi-sun-fill text-warning' : 'bi-moon-stars-fill text-info'"></i>
                            <span x-text="theme === 'dark' ? 'Sáng' : 'Tối'"></span>
                        </button>

                        <div class="text-white-50 small text-end border-start border-secondary ps-3">
                            <div class="text-white fw-semibold lh-1 mb-1"><?= htmlspecialchars($currentUser['full_name']) ?></div>
                            <span class="badge bg-primary-subtle text-primary text-uppercase" style="font-size: 0.65rem;"><?= htmlspecialchars($currentUser['role']) ?></span>
                        </div>

                        <form method="POST" action="index.php?page=logout" class="m-0">
                            <?= \App\Services\SecurityHelper::csrfField() ?>
                            <button type="submit" class="btn btn-outline-light btn-sm" title="Đăng xuất">
                                <i class="bi bi-box-arrow-right"></i> Thoát
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="ms-auto">
                        <a href="index.php?page=login" class="btn btn-primary btn-sm px-3">
                            <i class="bi bi-person-fill me-1"></i> Đăng nhập QC
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- Main Content Slot -->
    <main class="main-content py-4">
        <div class="container-fluid px-4">
            <?= $content ?? '' ?>
        </div>
    </main>

    <!-- Footer -->
    <footer class="footer py-3 bg-white border-top text-center text-muted small mt-auto">
        <div class="container">
            <span>Đề tài 23: Nhận diện khuyết tật bề mặt sản phẩm &bull; Nhóm 2 - PTPMMNM &bull; PHP 8 + Bootstrap 5 + Alpine.js + Chart.js + FastAPI</span>
        </div>
    </footer>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>
