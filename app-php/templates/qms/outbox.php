<?php
$pageTitle = 'Hàng đợi Tích hợp Doanh nghiệp ERP / Kho WMS / MES (Integration Outbox)';
ob_start();
$messages = $messages ?? [];
$stats = $stats ?? [];
$filterStatus = $filterStatus ?? null;
$userRole = (string)($_SESSION['user']['role'] ?? 'qc_operator');
$canOperate = in_array($userRole, ['qc_lead', 'qa_manager', 'admin'], true);
?>
<div>
    <div class="page-header">
        <div>
            <div class="page-eyebrow"><i class="bi bi-diagram-3-fill"></i><span>Transactional Outbox Pattern · SAP ERP / WMS Warehouse / MES PLC</span></div>
            <h1 class="page-title">Hàng Đợi Tích Hợp ERP / Kho WMS (Enterprise Integration Outbox)</h1>
            <p class="page-subtitle">Đảm bảo đồng bộ không mất bản tin khi khóa xuất kho <code>HOLD</code>, nhập kho thành phẩm <code>RELEASED</code>, trừ tồn kho phế phẩm <code>SCRAP</code> hoặc kích hoạt đèn dừng chuyền <code>MES Andon</code> với <code>idempotency_key</code> và chữ ký <code>HMAC-SHA256</code></p>
        </div>
        <?php if ($canOperate): ?>
            <form method="POST" action="index.php?page=outbox" class="m-0">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="dispatch_all_pending" value="1">
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                    <i class="bi bi-send-check-fill me-1"></i>Đồng bộ tất cả bản tin chờ (<?= (int)(($stats['PENDING'] ?? 0) + ($stats['FAILED_RETRY'] ?? 0)) ?>)
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!empty($message)): ?><div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Đang chờ gửi (PENDING)</div>
                <div class="h4 fw-bold font-mono text-warning mb-1"><?= (int)($stats['PENDING'] ?? 0) ?></div>
                <div class="small text-muted font-mono">WMS: <?= (int)($stats['WMS_WAREHOUSE'] ?? 0) ?> · ERP: <?= (int)($stats['SAP_ERP'] ?? 0) ?> · MES: <?= (int)($stats['MES_PLC'] ?? 0) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Đã giao thành công (DELIVERED)</div>
                <div class="h4 fw-bold font-mono text-success mb-1"><?= (int)($stats['DELIVERED'] ?? 0) ?></div>
                <div class="small text-muted">Xác thực ACK 2 chiều</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Lỗi mạng chờ gửi lại (FAILED_RETRY)</div>
                <div class="h4 fw-bold font-mono text-danger mb-1"><?= (int)($stats['FAILED_RETRY'] ?? 0) ?></div>
                <div class="small text-muted">Tối đa 5 lần thử lại (Idempotent)</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-3 h-100">
                <div class="small text-muted">Thư chết (DEAD_LETTER)</div>
                <div class="h4 fw-bold font-mono mb-1"><?= (int)($stats['DEAD_LETTER'] ?? 0) ?></div>
                <div class="small text-muted">Tổng cộng: <?= (int)($stats['total'] ?? 0) ?> sự kiện</div>
            </div>
        </div>
    </div>

    <?php if ($canOperate): ?>
        <div class="qc-card mb-4">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-lightning-charge-fill text-warning"></i><span>Phát Sinh Bản Tin Tích Hợp Mẫu (Live ERP / WMS / MES Bus Demo)</span></h2>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=outbox" class="row g-2 align-items-end">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="emit_demo_event" value="1">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Kịch bản nghiệp vụ liên thông</label>
                        <select name="demo_scenario" class="form-select form-select-sm font-mono">
                            <option value="WMS_HOLD">WMS_WAREHOUSE :: WMS_LOT_HOLD_LOCK (Khóa chặn xuất kho khi Lô bị HOLD)</option>
                            <option value="WMS_RELEASE">WMS_WAREHOUSE :: WMS_FG_RECEIPT_RELEASE (Cho phép nhập kho thành phẩm khi RELEASED)</option>
                            <option value="ERP_SCRAP">SAP_ERP :: ERP_SCRAP_INVENTORY_WRITE_OFF (Trừ tồn kho &amp; hạch toán phế phẩm SCRAP)</option>
                            <option value="MES_ANDON">MES_PLC :: MES_ANDON_LINE_STOP (Bật đèn đỏ dừng chuyền PLC khi vi phạm OCAP)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Mã tham chiếu (Lô / NCR)</label>
                        <input type="text" name="entity_ref" class="form-control form-control-sm font-mono" value="BATCH-2026-A1" required>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-outline-primary btn-sm w-100 fw-semibold">
                            <i class="bi bi-plus-circle me-1"></i>Đẩy vào Hàng đợi Outbox
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- Filter pills -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach ([null => 'Tất cả', 'PENDING' => 'PENDING', 'DELIVERED' => 'DELIVERED', 'FAILED_RETRY' => 'FAILED_RETRY', 'DEAD_LETTER' => 'DEAD_LETTER'] as $stKey => $stLabel): ?>
            <a href="index.php?page=outbox<?= $stKey ? ('&status=' . urlencode($stKey)) : '' ?>"
               class="btn btn-sm <?= $filterStatus === $stKey ? 'btn-primary' : 'btn-outline-secondary' ?> font-mono">
                <?= htmlspecialchars($stLabel, ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Outbox Queue Table -->
    <div class="qc-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-modern align-middle mb-0 small">
                <thead>
                    <tr>
                        <th># / Thời gian</th>
                        <th>Hệ thống đích &amp; Sự kiện</th>
                        <th>Idempotency Key &amp; Chữ ký HMAC-SHA256</th>
                        <th>Trạng thái gửi</th>
                        <th>Phản hồi Endpoint</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($messages)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                Hàng đợi Outbox hiện chưa có bản tin nào. Khi bạn chuyển trạng thái Lô sang <code>HOLD / RELEASED</code>, quyết định <code>MRB SCRAP / RTV</code> hoặc bấm nút phát sinh sự kiện ở trên, bản tin JSON chuẩn sẽ xuất hiện tại đây.
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($messages as $m): ?>
                        <?php
                            $dst = (string)$m['delivery_status'];
                            $pill = $dst === 'DELIVERED' ? 'status-ok' : ($dst === 'PENDING' ? 'status-pending' : 'status-defect');
                            $hmacValid = \App\Services\OutboxService::verifyPayloadHmac((string)$m['payload_json'], (string)$m['hmac_signature']);
                            $prettyPayload = json_encode(json_decode((string)$m['payload_json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        ?>
                        <tr>
                            <td class="font-mono">
                                <strong>#<?= (int)$m['id'] ?></strong>
                                <div class="text-muted" style="font-size:0.74rem;"><?= htmlspecialchars((string)$m['created_at'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <span class="badge bg-primary-subtle text-primary border font-mono"><?= htmlspecialchars((string)$m['target_system'], ENT_QUOTES, 'UTF-8') ?></span>
                                <div class="font-mono fw-bold mt-1"><?= htmlspecialchars((string)$m['event_type'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-muted font-mono">Ref: <code><?= htmlspecialchars((string)$m['entity_ref'], ENT_QUOTES, 'UTF-8') ?></code></div>
                            </td>
                            <td class="font-mono" style="max-width: 320px;">
                                <div class="text-truncate" title="<?= htmlspecialchars((string)$m['idempotency_key'], ENT_QUOTES, 'UTF-8') ?>">
                                    Key: <code><?= htmlspecialchars((string)$m['idempotency_key'], ENT_QUOTES, 'UTF-8') ?></code>
                                </div>
                                <div class="mt-1">
                                    HMAC: <code><?= htmlspecialchars(substr((string)$m['hmac_signature'], 0, 18), ENT_QUOTES, 'UTF-8') ?>...</code>
                                    <?php if ($hmacValid): ?>
                                        <span class="badge bg-success-subtle text-success border">HMAC OK</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border">INVALID</span>
                                    <?php endif; ?>
                                </div>
                                <details class="mt-1">
                                    <summary class="text-primary" style="cursor:pointer;">Xem JSON Payload</summary>
                                    <pre class="p-2 mt-1 border rounded-2 mb-0" style="font-size:0.72rem; max-height: 180px; overflow:auto; background: var(--qc-surface-subtle);"><?= htmlspecialchars((string)$prettyPayload, ENT_QUOTES, 'UTF-8') ?></pre>
                                </details>
                            </td>
                            <td class="font-mono">
                                <span class="status-pill <?= $pill ?>"><?= htmlspecialchars($dst, ENT_QUOTES, 'UTF-8') ?></span>
                                <div class="text-muted mt-1">Attempts: <strong><?= (int)$m['attempt_count'] ?></strong>/5</div>
                            </td>
                            <td class="font-mono text-muted" style="max-width: 240px;">
                                <?= htmlspecialchars((string)($m['last_response'] ?: 'Chờ worker đẩy gói tin...'), ENT_QUOTES, 'UTF-8') ?>
                                <?php if (!empty($m['delivered_at'])): ?>
                                    <div class="text-success" style="font-size:0.72rem;">ACK: <?= htmlspecialchars((string)$m['delivered_at'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($canOperate): ?>
                                    <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                        <form method="POST" action="index.php?page=outbox" class="m-0">
                                            <?= \App\Services\SecurityHelper::csrfField() ?>
                                            <input type="hidden" name="dispatch_single" value="1">
                                            <input type="hidden" name="outbox_id" value="<?= (int)$m['id'] ?>">
                                            <button class="btn btn-outline-success btn-sm" title="Gửi hoặc Retry bản tin này">
                                                <i class="bi bi-send"></i> <?= $dst === 'PENDING' ? 'Gửi' : 'Retry' ?>
                                            </button>
                                        </form>
                                        <?php if ($dst !== 'DEAD_LETTER'): ?>
                                            <form method="POST" action="index.php?page=outbox" class="m-0">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="simulate_failure" value="1">
                                                <input type="hidden" name="outbox_id" value="<?= (int)$m['id'] ?>">
                                                <button class="btn btn-outline-warning btn-sm" title="Mô phỏng timeout ERP/WMS để test FAILED_RETRY">
                                                    <i class="bi bi-wifi-off"></i> Giả lập lỗi
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
