<?php
$pageTitle = 'Quản lý Lưu trữ & Trọng số AI';
ob_start();
$stats = $storageStats ?? [];
?>

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-hdd-stack-fill"></i>
            <span>Lưu trữ &amp; Hạ tầng AI</span>
        </div>
        <h1 class="page-title">Quản lý Lưu trữ Ảnh &amp; Trọng số AI</h1>
        <p class="page-subtitle">Giám sát dung lượng ổ đĩa của ảnh kiểm định (`uploads/`, `results/`), trọng số `.pt` và dọn dẹp tệp mồ côi</p>
    </div>
    <a href="index.php?page=models" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-cpu me-1"></i> Mô hình AI
    </a>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="kpi-card">
            <div class="kpi-top">
                <div>
                    <div class="kpi-label">Ảnh gốc (uploads/)</div>
                    <div class="kpi-value"><?= number_format((float)($stats['uploads_mb'] ?? 0), 2) ?> MB</div>
                </div>
                <div class="kpi-icon kpi-icon-accent"><i class="bi bi-folder-fill"></i></div>
            </div>
            <div class="kpi-meta">
                <span>Số tệp</span>
                <span class="font-mono fw-semibold"><?= (int)($stats['uploads_count'] ?? 0) ?> tệp</span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="kpi-card">
            <div class="kpi-top">
                <div>
                    <div class="kpi-label">Ảnh kết quả AI (results/)</div>
                    <div class="kpi-value"><?= number_format((float)($stats['results_mb'] ?? 0), 2) ?> MB</div>
                </div>
                <div class="kpi-icon kpi-icon-info"><i class="bi bi-images"></i></div>
            </div>
            <div class="kpi-meta">
                <span>Số tệp</span>
                <span class="font-mono fw-semibold"><?= (int)($stats['results_count'] ?? 0) ?> tệp</span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="kpi-card">
            <div class="kpi-top">
                <div>
                    <div class="kpi-label">Trọng số AI (models/*.pt)</div>
                    <div class="kpi-value"><?= number_format((float)($stats['models_mb'] ?? 0), 2) ?> MB</div>
                </div>
                <div class="kpi-icon kpi-icon-ok"><i class="bi bi-cpu-fill"></i></div>
            </div>
            <div class="kpi-meta">
                <span>Số mô hình</span>
                <span class="font-mono fw-semibold"><?= (int)($stats['models_count'] ?? 0) ?> tệp .pt</span>
            </div>
        </div>
    </div>
</div>

<div class="qc-card">
    <div class="qc-card-header">
        <h2 class="qc-card-title">
            <i class="bi bi-trash3 text-danger"></i>
            <span>Dọn dẹp tệp ảnh không còn liên kết CSDL</span>
        </h2>
    </div>
    <div class="qc-card-body">
        <p class="small text-muted mb-3">
            Quét các tệp ảnh trong kho bằng chứng tách biệt <code>app-php/storage/evidence/</code> (Raw &amp; Annotated ngoài web root) và <code>storage/</code> cũ không còn được tham chiếu bởi bất kỳ bản ghi nào trong bảng <code>inspections</code> (giữ nguyên các ảnh mẫu <code>sample_*.jpg</code>).
        </p>
        <form method="POST" action="index.php?page=storage">
            <?= \App\Services\SecurityHelper::csrfField() ?>
            <input type="hidden" name="cleanup_orphans" value="1">
            <button type="submit" class="btn btn-outline-danger btn-sm fw-semibold">
                <i class="bi bi-broom me-1"></i> Quét &amp; Dọn dẹp tệp mồ côi
            </button>
        </form>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
