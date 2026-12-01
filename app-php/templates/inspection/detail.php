<?php
$pageTitle = "Chi tiết kiểm định #" . $inspection['id'];
ob_start();
$normalizedDefects = $normalizedDefects ?? [];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h4 class="fw-bold mb-0">Sản phẩm: <?= htmlspecialchars($inspection['product_code']) ?></h4>
            <?php if ($inspection['final_status'] === 'OK'): ?>
                <span class="badge bg-success fs-6">ĐẠT CHUẨN (OK)</span>
            <?php elseif ($inspection['final_status'] === 'DEFECT'): ?>
                <span class="badge bg-danger fs-6">PHÁT HIỆN LỖI (DEFECT)</span>
            <?php else: ?>
                <span class="badge bg-warning text-dark fs-6">Chưa chấm (PENDING)</span>
            <?php endif; ?>
        </div>
        <p class="text-muted small mb-0 mt-1">
            ID: #<?= $inspection['id'] ?> &bull; Lô: <?= htmlspecialchars($inspection['batch_no'] ?? 'N/A') ?> &bull; 
            Model: <code><?= htmlspecialchars($inspection['model_version'] ?? 'Chưa rõ') ?></code> &bull;
            Thời gian quét: <?= date('d/m/Y H:i:s', strtotime($inspection['created_at'])) ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($inspection['ai_status'] === 'PENDING' || $inspection['ai_status'] === 'ERROR'): ?>
            <form method="POST" action="index.php?page=inspection_retry">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="id" value="<?= $inspection['id'] ?>">
                <button type="submit" class="btn btn-warning btn-sm fw-semibold">
                    <i class="bi bi-arrow-clockwise me-1"></i> Thử lại chấm điểm AI
                </button>
            </form>
        <?php endif; ?>
        <a href="index.php?page=inspection_print&id=<?= (int)$inspection['id'] ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-printer me-1"></i> In phiếu / PDF
        </a>
        <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left"></i> Danh sách kiểm định
        </a>
    </div>
</div>

<?php if (!empty($_GET['status']) && $_GET['status'] === 'success'): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle-fill me-2"></i> Phân tích ảnh bằng AI thành công! Kết quả đã được lưu vào cơ sở dữ liệu.
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php elseif (!empty($_GET['status']) && $_GET['status'] === 'retry_success'): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle-fill me-2"></i> Thử lại chấm điểm AI thành công! Kết quả đã được cập nhật vào đúng bản ghi #<?= $inspection['id'] ?>.
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (!empty($_GET['warning'])): ?>
    <div class="alert alert-warning alert-dismissible fade show">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>Chưa chấm tự động:</strong> Đã lưu ảnh gốc ở trạng thái <code>Chưa chấm (PENDING)</code> nhưng chưa kết nối được dịch vụ AI Python
                (<?= htmlspecialchars((string)($_GET['warning'] ?? '')) ?>). Hãy khởi động dịch vụ Python rồi bấm <strong>Thử lại chấm điểm AI</strong>.
            </div>
            <form method="POST" action="index.php?page=inspection_retry" class="mb-0">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="id" value="<?= $inspection['id'] ?>">
                <button type="submit" class="btn btn-sm btn-dark">
                    <i class="bi bi-arrow-clockwise me-1"></i> Thử lại ngay
                </button>
            </form>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php elseif ($inspection['ai_status'] === 'PENDING'): ?>
    <div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <i class="bi bi-hourglass-split me-2"></i>
            Bản ghi này hiện đang ở trạng thái <strong>Chưa chấm</strong> bởi AI. Khi dịch vụ Python sẵn sàng, bạn có thể bấm nút thử lại để chấm và gắn kết quả vào đúng sản phẩm này.
        </div>
        <form method="POST" action="index.php?page=inspection_retry" class="mb-0">
            <?= \App\Services\SecurityHelper::csrfField() ?>
            <input type="hidden" name="id" value="<?= $inspection['id'] ?>">
            <button type="submit" class="btn btn-sm btn-warning border-dark fw-semibold">
                <i class="bi bi-arrow-clockwise me-1"></i> Thử lại chấm AI
            </button>
        </form>
    </div>
<?php endif; ?>

<?php if (!empty($message)): ?>
    <div class="alert alert-info alert-dismissible fade show">
        <i class="bi bi-info-circle-fill me-2"></i> <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (!empty($overrideError)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-octagon-fill me-2"></i> <?= htmlspecialchars($overrideError) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Bộ xem ảnh tương tác bằng Alpine.js (Song song / Trượt so sánh / Zoom 100%-250%) -->
<div x-data="{ viewMode: 'both', zoom: 100, split: 50 }" class="mb-4">
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn" :class="viewMode === 'both' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewMode = 'both'">
                    <i class="bi bi-layout-split me-1"></i> Song song
                </button>
                <?php if (!empty($inspection['result_image'])): ?>
                    <button type="button" class="btn" :class="viewMode === 'slider' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewMode = 'slider'">
                        <i class="bi bi-sliders2 me-1"></i> Kéo so sánh
                    </button>
                <?php endif; ?>
                <button type="button" class="btn" :class="viewMode === 'original' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewMode = 'original'">
                    Ảnh gốc
                </button>
                <button type="button" class="btn" :class="viewMode === 'result' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewMode = 'result'">
                    Ảnh khoanh lỗi AI
                </button>
            </div>
            <div class="d-flex align-items-center gap-2 small" x-show="viewMode !== 'slider'">
                <span class="text-muted fw-semibold"><i class="bi bi-zoom-in"></i> Thu phóng:</span>
                <input type="range" class="form-range" style="width: 130px;" min="100" max="250" step="25" x-model="zoom">
                <span class="badge bg-dark" x-text="zoom + '%'"></span>
                <button type="button" class="btn btn-outline-secondary btn-sm py-0" @click="zoom = 100" x-show="zoom > 100" x-cloak>Đặt lại</button>
            </div>
            <div class="d-flex align-items-center gap-2 small" x-show="viewMode === 'slider'" x-cloak>
                <span class="text-muted fw-semibold">Thanh kéo Gốc / AI:</span>
                <input type="range" class="form-range" style="width: 160px;" min="0" max="100" x-model="split">
                <span class="badge bg-info text-dark" x-text="split + '%'"></span>
            </div>
        </div>
    </div>

    <!-- Chế độ Kéo thanh trượt Before / After -->
    <?php if (!empty($inspection['result_image'])): ?>
        <div x-show="viewMode === 'slider'" x-cloak class="card shadow-sm border-0 p-3">
            <div class="ba-container">
                <img src="<?= htmlspecialchars($inspection['result_image']) ?>" alt="AI Result Surface">
                <div class="ba-overlay" :style="'clip-path: inset(0 ' + (100 - split) + '% 0 0);'">
                    <img src="<?= htmlspecialchars($inspection['original_image']) ?>" alt="Original Surface">
                </div>
                <div class="ba-divider" :style="'left: ' + split + '%;'"></div>
            </div>
            <div class="d-flex justify-content-between small text-muted mt-2">
                <span><i class="bi bi-arrow-left"></i> Bên trái: Ảnh gốc</span>
                <span>Bên phải: Ảnh khoanh vùng AI <i class="bi bi-arrow-right"></i></span>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-4" x-show="viewMode !== 'slider'">
        <div :class="viewMode === 'both' ? 'col-md-6' : 'col-12'" x-show="viewMode === 'both' || viewMode === 'original'">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-image me-1 text-secondary"></i> Ảnh bề mặt gốc (Original)</span>
                    <a href="<?= htmlspecialchars($inspection['original_image']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary py-0">Mở tab mới</a>
                </div>
                <div class="card-body p-2 comparison-box d-flex align-items-center justify-content-center" style="overflow: auto;">
                    <img src="<?= htmlspecialchars($inspection['original_image']) ?>"
                         alt="Original Surface"
                         :style="'transform: scale(' + (zoom / 100) + '); transform-origin: center; transition: transform 0.15s ease;'">
                </div>
            </div>
        </div>

        <div :class="viewMode === 'both' ? 'col-md-6' : 'col-12'" x-show="viewMode === 'both' || viewMode === 'result'">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-bounding-box me-1 text-danger"></i> Ảnh khoanh vùng AI (YOLOv8)</span>
                    <?php if (!empty($inspection['result_image'])): ?>
                        <a href="<?= htmlspecialchars($inspection['result_image']) ?>" target="_blank" class="btn btn-sm btn-outline-danger py-0">Mở tab mới</a>
                    <?php endif; ?>
                </div>
                <div class="card-body p-2 comparison-box d-flex align-items-center justify-content-center" style="overflow: auto;">
                    <?php if (!empty($inspection['result_image'])): ?>
                        <img src="<?= htmlspecialchars($inspection['result_image']) ?>"
                             alt="AI Result Surface"
                             :style="'transform: scale(' + (zoom / 100) + '); transform-origin: center; transition: transform 0.15s ease;'">
                    <?php else: ?>
                        <div class="text-white-50 p-5 text-center">
                            <i class="bi bi-image-alt fs-1 d-block mb-2"></i>
                            Chưa có ảnh kết quả khoanh vùng từ AI (Trạng thái: Chưa chấm).
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Cột trái: Thông số AI & Danh sách lỗi chi tiết -->
    <div class="col-lg-7">
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center">
                <span><i class="bi bi-cpu text-primary me-1"></i> Chi tiết phát hiện từ mô hình AI</span>
                <span class="badge bg-light text-dark border">Phiên bản: <?= htmlspecialchars($inspection['model_version'] ?? 'N/A') ?></span>
            </div>
            <div class="card-body">
                <div class="row g-3 mb-3 text-center">
                    <div class="col-3">
                        <div class="p-2 bg-light rounded">
                            <div class="text-muted small">Phân loại AI</div>
                            <div class="fw-bold fs-6 <?= $inspection['ai_status'] === 'DEFECT' ? 'text-danger' : ($inspection['ai_status'] === 'OK' ? 'text-success' : 'text-warning-emphasis') ?>">
                                <?= $inspection['ai_status'] === 'PENDING' ? 'Chưa chấm' : htmlspecialchars($inspection['ai_status']) ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="p-2 bg-light rounded">
                            <div class="text-muted small">Số khuyết tật</div>
                            <div class="fw-bold fs-6"><?= (int)$inspection['defect_count'] ?></div>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="p-2 bg-light rounded">
                            <div class="text-muted small">Độ tin cậy Max</div>
                            <div class="fw-bold fs-6">
                                <?= $inspection['confidence_score'] !== null ? number_format($inspection['confidence_score'] * 100, 1) . '%' : '--' ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="p-2 bg-light rounded">
                            <div class="text-muted small">Thời gian xử lý</div>
                            <div class="fw-bold fs-6">
                                <?= isset($inspection['processing_time_ms']) && $inspection['processing_time_ms'] !== null ? number_format((float)$inspection['processing_time_ms'], 1) . ' ms' : '--' ?>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($normalizedDefects)): ?>
                    <h6 class="fw-bold small text-uppercase text-muted mb-2">Chi tiết vùng lỗi (chuẩn hóa CSDL):</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Loại lỗi</th>
                                    <th>Độ tin cậy</th>
                                    <th>Tọa độ &amp; Diện tích</th>
                                    <th class="text-end">Dương tính giả</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($normalizedDefects as $nd): ?>
                                    <tr class="<?= !empty($nd['is_false_positive']) ? 'table-secondary text-muted' : '' ?>">
                                        <td>
                                            <span class="badge bg-danger-subtle text-danger fw-semibold"><?= htmlspecialchars($nd['defect_code']) ?></span>
                                            <?php if (!empty($nd['display_name_vi'])): ?>
                                                <div class="small text-muted"><?= htmlspecialchars($nd['display_name_vi']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-semibold"><?= number_format((float)$nd['confidence'] * 100, 1) ?>%</td>
                                        <td class="font-monospace small">
                                            [<?= (int)$nd['bbox_x1'] ?>, <?= (int)$nd['bbox_y1'] ?>, <?= (int)$nd['bbox_x2'] ?>, <?= (int)$nd['bbox_y2'] ?>]
                                            <div class="text-muted"><?= number_format((int)$nd['area_px']) ?> px²</div>
                                        </td>
                                        <td class="text-end">
                                            <form method="POST" action="index.php?page=inspection_detail&id=<?= $inspection['id'] ?>" class="d-inline">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="toggle_fp_defect_id" value="<?= (int)$nd['id'] ?>">
                                                <input type="hidden" name="new_fp_state" value="<?= !empty($nd['is_false_positive']) ? '0' : '1' ?>">
                                                <button type="submit" class="btn btn-sm <?= !empty($nd['is_false_positive']) ? 'btn-secondary' : 'btn-outline-warning text-dark' ?>">
                                                    <?= !empty($nd['is_false_positive']) ? 'Đã đánh dấu giả' : 'Đánh dấu giả' ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif (!empty($defects)): ?>
                    <h6 class="fw-bold small text-uppercase text-muted mb-2">Danh sách vùng lỗi đã khoanh:</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Loại khuyết tật</th>
                                    <th>Độ tin cậy</th>
                                    <th>Tọa độ Bounding Box (x1, y1, x2, y2)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($defects as $idx => $d): ?>
                                    <tr>
                                        <td><?= $idx + 1 ?></td>
                                        <td><span class="badge bg-danger-subtle text-danger fw-semibold"><?= htmlspecialchars($d['defect_type'] ?? 'unknown') ?></span></td>
                                        <td><?= isset($d['confidence']) ? number_format($d['confidence'] * 100, 1) . '%' : '--' ?></td>
                                        <td class="font-monospace small">
                                            <?php
                                                $box = $d['box'] ?? [];
                                                if (isset($box['x1'])) {
                                                    echo "[{$box['x1']}, {$box['y1']}, {$box['x2']}, {$box['y2']}]";
                                                } else {
                                                    echo json_encode($box);
                                                }
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-muted small fst-italic">Không ghi nhận khung lỗi nào trên bề mặt sản phẩm.</div>
                <?php endif; ?>

                <hr>
                <div class="small">
                    <strong>Ghi chú vận hành:</strong>
                    <p class="mb-0 mt-1 text-muted whitespace-pre-line"><?= nl2br(htmlspecialchars($inspection['operator_note'] ?: 'Không có ghi chú.')) ?></p>
                </div>
            </div>
        </div>

        <!-- Lịch sử kiểm định (Audit Logs) -->
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-clock-history text-secondary me-1"></i> Lịch sử chấm điểm &amp; Chỉnh sửa nhãn
            </div>
            <div class="card-body">
                <?php if (empty($history)): ?>
                    <p class="text-muted small mb-0">Chưa có lịch sử thao tác nào được ghi lại.</p>
                <?php else: ?>
                    <div class="mt-2">
                        <?php foreach ($history as $log): ?>
                            <div class="timeline-item">
                                <div class="timeline-dot"></div>
                                <div class="d-flex justify-content-between">
                                    <span class="fw-bold small text-dark"><?= htmlspecialchars($log['action']) ?></span>
                                    <span class="text-muted small"><?= date('d/m/Y H:i', strtotime($log['created_at'])) ?></span>
                                </div>
                                <div class="small text-muted mt-1">
                                    <?php if ($log['previous_status'] || $log['new_status']): ?>
                                        Trạng thái: <code><?= htmlspecialchars($log['previous_status'] ?? 'NONE') ?></code> 
                                        &rarr; <code><?= htmlspecialchars($log['new_status'] ?? 'NONE') ?></code><br>
                                    <?php endif; ?>
                                    Thực hiện bởi: <strong><?= htmlspecialchars($log['user_name'] ?? 'Hệ thống AI') ?></strong>
                                    <?php if (!empty($log['reason'])): ?>
                                        <div class="fst-italic text-secondary mt-1">"<?= htmlspecialchars((string)$log['reason']) ?>"</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Cột phải: Form QC Sửa nhãn thủ công -->
    <div class="col-lg-5">
        <div class="card shadow-sm border-0 border-top border-primary border-4">
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-pencil-square text-primary me-1"></i> Xác nhận / Sửa nhãn QC thủ công
            </div>
            <div class="card-body">
                <p class="small text-muted">
                    Trong trường hợp AI (<code><?= htmlspecialchars($inspection['model_version'] ?? 'N/A') ?></code>) nhận diện chưa thuyết phục (dương tính giả do ánh sáng hoặc bỏ sót vết xước mảnh), nhân viên QC xem ảnh đối chiếu và ghi đè kết luận cuối cùng vào lịch sử.
                </p>

                <form id="qcOverrideForm" method="POST" action="index.php?page=inspection_detail&id=<?= $inspection['id'] ?>">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Chọn kết luận cuối cùng (Final Status):</label>
                        <div class="d-flex gap-3">
                            <div class="form-check border rounded p-3 flex-fill">
                                <input class="form-check-input" type="radio" name="override_status" id="status_ok" value="OK" <?= $inspection['final_status'] === 'OK' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-bold text-success d-block cursor-pointer" for="status_ok">
                                    <i class="bi bi-check-circle me-1"></i> ĐẠT CHUẨN (OK)
                                </label>
                            </div>
                            <div class="form-check border rounded p-3 flex-fill">
                                <input class="form-check-input" type="radio" name="override_status" id="status_defect" value="DEFECT" <?= $inspection['final_status'] === 'DEFECT' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-bold text-danger d-block cursor-pointer" for="status_defect">
                                    <i class="bi bi-x-circle me-1"></i> CÓ LỖI (DEFECT)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="override_reason" class="form-label fw-semibold small">Lý do chỉnh sửa / Nhận xét QC <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="override_reason" name="override_reason" rows="3" required placeholder="VD: Bề mặt có vệt phản chiếu ánh sáng đèn, thực tế không bị rỗ khí..."></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 fw-semibold">
                        <i class="bi bi-save me-1"></i> Lưu kết luận kiểm định
                    </button>
                </form>
            </div>
        </div>

        <!-- Phân tích lại bằng AI với ngưỡng & CLAHE tùy chỉnh -->
        <div class="card shadow-sm border-0 mt-4">
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-sliders text-info me-1"></i> Phân tích lại bằng AI (Tùy chỉnh tham số)
            </div>
            <div class="card-body">
                <p class="small text-muted mb-3">
                    Thử chạy lại mô hình AI trên ảnh gốc của sản phẩm này với ngưỡng tin cậy khác hoặc bật bộ lọc CLAHE để phát hiện các vết xước mờ.
                </p>
                <form method="POST" action="index.php?page=inspection_retry">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int)$inspection['id'] ?>">

                    <div class="mb-3">
                        <label for="reanalyze_threshold" class="form-label small fw-semibold">Ngưỡng tin cậy mới (0.05 – 0.99)</label>
                        <input type="number"
                               step="0.05"
                               min="0.05"
                               max="0.99"
                               id="reanalyze_threshold"
                               name="confidence_threshold"
                               class="form-control form-control-sm"
                               value="<?= htmlspecialchars((string)($defaultThreshold ?? '0.45')) ?>">
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="reanalyze_clahe" name="enhance_contrast" value="1">
                        <label class="form-check-label small fw-semibold" for="reanalyze_clahe">Áp dụng tăng cường tương phản CLAHE</label>
                    </div>

                    <button type="submit" class="btn btn-outline-primary w-100 btn-sm fw-semibold">
                        <i class="bi bi-arrow-repeat me-1"></i> Chạy lại phân tích AI
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
