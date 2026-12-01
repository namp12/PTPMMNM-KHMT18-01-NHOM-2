<?php
$currentUser = \App\Controllers\AuthController::checkAuth();
?>
<!DOCTYPE html>
<html lang="vi">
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
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm py-2">
        <div class="container-fluid px-4">
            <a class="navbar-brand navbar-brand-factory d-flex align-items-center gap-2" href="index.php?page=inspection">
                <i class="bi bi-cpu-fill text-primary fs-4"></i>
                <span>SURFACE DEFECT QC</span>
                <span class="badge bg-secondary text-uppercase ms-1" style="font-size: 0.65rem;">v1.0-YOLOv8</span>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navMenu">
                <?php if ($currentUser): ?>
                    <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3">
                        <li class="nav-item">
                            <a class="nav-link <?= ($_GET['page'] ?? '') === 'dashboard' ? 'active fw-bold' : '' ?>" href="index.php?page=dashboard">
                                <i class="bi bi-bar-chart-line-fill me-1"></i> Dashboard QC
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($_GET['page'] ?? 'inspection') === 'inspection' ? 'active fw-bold' : '' ?>" href="index.php?page=inspection">
                                <i class="bi bi-grid-3x3-gap me-1"></i> Danh sách kiểm định
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($_GET['page'] ?? '') === 'inspection_create' ? 'active fw-bold' : '' ?>" href="index.php?page=inspection_create">
                                <i class="bi bi-cloud-arrow-up-fill me-1"></i> Tải ảnh kiểm tra
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($_GET['page'] ?? '') === 'inspection_batch' ? 'active fw-bold' : '' ?>" href="index.php?page=inspection_batch">
                                <i class="bi bi-images me-1"></i> Quét hàng loạt
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($_GET['page'] ?? '') === 'batches' ? 'active fw-bold' : '' ?>" href="index.php?page=batches">
                                <i class="bi bi-layers-fill me-1"></i> Lô &amp; Danh mục lỗi
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="index.php?page=export_csv" target="_blank">
                                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Xuất CSV
                            </a>
                        </li>
                    </ul>

                    <div class="d-flex align-items-center gap-3">
                        <div class="text-white-50 small text-end">
                            <div class="text-white fw-semibold"><?= htmlspecialchars($currentUser['full_name']) ?></div>
                            <span class="badge bg-primary-subtle text-primary text-uppercase"><?= htmlspecialchars($currentUser['role']) ?></span>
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
                        <a href="index.php?page=login" class="btn btn-primary btn-sm">
                            <i class="bi bi-person-fill"></i> Đăng nhập QC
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
            <span>Đề tài 23: Nhận diện khuyết tật bề mặt sản phẩm &bull; Nhóm 2 - PTPMMNM &bull; Ứng dụng tích hợp PHP 8 & FastAPI YOLOv8</span>
        </div>
    </footer>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>
