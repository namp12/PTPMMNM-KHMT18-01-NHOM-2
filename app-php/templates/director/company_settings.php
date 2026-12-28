<?php
$pageTitle = 'Thương Hiệu Công Ty & Cảnh Báo Zalo/Telegram';
ob_start();
$company = $company ?? \App\Services\CompanySettingsService::get();
$recentAlerts = $recentAlerts ?? [];
?>

<div class="page-header">
    <div>
        <div class="page-eyebrow">
            <i class="bi bi-building-fill-gear"></i>
            <span>Cấu hình Doanh nghiệp</span>
        </div>
        <h1 class="page-title">Thương Hiệu Công Ty &amp; Kênh Cảnh Báo Tức Thì</h1>
        <p class="page-subtitle">Thông tin công ty tự động hiển thị trên <strong>Biên bản Lô (CoA), Báo cáo 8D, Bàn giao Ca và Tem mã QR cho khách</strong></p>
    </div>
</div>

<?php if (!empty($message)): ?>
    <div class="alert alert-success alert-dismissible fade show py-2 small"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show py-2 small"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-patch-check-fill text-primary"></i><span>Thông Tin Pháp Nhân &amp; Định Mức Chi Phí</span></h2>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=company_settings" class="row g-3">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="save_company" value="1">

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold">Tên Công Ty (In trên đầu mọi chứng từ)</label>
                        <input type="text" name="company_name" class="form-control" value="<?= htmlspecialchars((string)$company['company_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tên Nhà Máy / Phân Xưởng</label>
                        <input type="text" name="plant_name" class="form-control" value="<?= htmlspecialchars((string)$company['plant_name'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Mã Số Thuế (MST)</label>
                        <input type="text" name="tax_code" class="form-control font-mono" value="<?= htmlspecialchars((string)$company['tax_code'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-semibold">Địa Chỉ Nhà Máy</label>
                        <input type="text" name="address" class="form-control" value="<?= htmlspecialchars((string)$company['address'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Hotline QA</label>
                        <input type="text" name="hotline" class="form-control font-mono" value="<?= htmlspecialchars((string)$company['hotline'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Email Chứng Từ</label>
                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars((string)$company['email'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Giám Đốc / Người Ký</label>
                        <input type="text" name="director_name" class="form-control" value="<?= htmlspecialchars((string)$company['director_name'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Đơn giá trung bình / sản phẩm (VNĐ)</label>
                        <input type="number" name="default_unit_price_vnd" class="form-control font-mono" value="<?= (int)$company['default_unit_price_vnd'] ?>" min="1000">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Chi phí sửa lại / Rework (VNĐ)</label>
                        <input type="number" name="default_rework_cost_vnd" class="form-control font-mono" value="<?= (int)$company['default_rework_cost_vnd'] ?>" min="0">
                    </div>

                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Telegram Bot Token (tuỳ chọn)</label>
                        <input type="text" name="telegram_bot_token" class="form-control font-mono" value="<?= htmlspecialchars((string)($company['telegram_bot_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="123456:ABC-DEF...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Telegram Chat / Group ID</label>
                        <input type="text" name="telegram_chat_id" class="form-control font-mono" value="<?= htmlspecialchars((string)($company['telegram_chat_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="-1001234567890">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Zalo OA / Webhook URL (HTTPS)</label>
                        <input type="url" name="zalo_webhook_url" class="form-control font-mono" value="<?= htmlspecialchars((string)($company['zalo_webhook_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="https://...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Email nhận báo cáo sáng</label>
                        <input type="email" name="alert_email" class="form-control" value="<?= htmlspecialchars((string)($company['alert_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="giamdoc@company.vn">
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-save me-1"></i>Lưu Cài Đặt Công Ty
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="qc-card mb-4">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-bell-fill text-warning"></i><span>Kiểm Thử Kênh Cảnh Báo</span></h2>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=company_settings" class="d-flex gap-2">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="send_test_alert" value="1">
                    <select name="channel" class="form-select form-select-sm">
                        <option value="ZALO">Zalo Nhóm Quản Đốc</option>
                        <option value="TELEGRAM">Telegram Ban Giám Đốc</option>
                        <option value="EMAIL">Email Báo Cáo</option>
                    </select>
                    <button type="submit" class="btn btn-warning btn-sm fw-semibold text-nowrap">Bắn tin thử</button>
                </form>
            </div>
        </div>

        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-clock-history text-primary"></i><span>Nhật Ký Cảnh Báo Đã Gửi</span></h2>
            </div>
            <div class="qc-card-body p-2">
                <?php if (empty($recentAlerts)): ?>
                    <div class="text-center text-muted small py-4">Chưa có bản tin cảnh báo nào được phát.</div>
                <?php else: ?>
                    <?php foreach ($recentAlerts as $a): ?>
                        <div class="p-2 border-bottom small">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-dark"><?= htmlspecialchars($a['channel'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="text-muted font-mono" style="font-size:0.72rem;"><?= htmlspecialchars((string)$a['created_at'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="fw-semibold mt-1"><?= htmlspecialchars($a['title'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-muted" style="font-size:0.76rem;"><?= htmlspecialchars($a['response_note'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
