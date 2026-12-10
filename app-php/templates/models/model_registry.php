<?php
$pageTitle = 'Mô hình AI & Active Learning';
ob_start();
$models = $models ?? [];
$verifiedSamples = $verifiedSamples ?? [];
$csrfToken = $csrfToken ?? \App\Services\SecurityHelper::getCsrfToken();
?>

<div x-data="{ showAddModel: false }">
    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-cpu-fill"></i>
                <span>Deep Learning &amp; Re-training</span>
            </div>
            <h1 class="page-title">Phiên Bản Mô Hình AI &amp; Active Learning</h1>
            <p class="page-subtitle">Theo dõi độ chính xác các mô hình trong <code>model_registry</code> và xuất dữ liệu đã QC xác thực</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 px-3" @click="showAddModel = !showAddModel">
                <i class="bi bi-plus-circle"></i>
                <span>Đăng ký mô hình</span>
            </button>
            <a href="index.php?page=export_active_learning" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 px-3 fw-semibold">
                <i class="bi bi-braces"></i>
                <span>Xuất JSON</span>
            </a>
            <a href="index.php?page=export_active_learning_yolo" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1 px-3 fw-semibold">
                <i class="bi bi-file-earmark-zip"></i>
                <span>Xuất YOLO (.zip)</span>
            </a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-check-circle-fill"></i>
            <div><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <!-- Collapsible Register New Model Form -->
    <!-- Auto-Retrain / Self-Learning Card -->
    <div class="qc-card mb-4" style="border-left: 4px solid #10b981;"
         x-data='{
            epochs: 5,
            autoReload: true,
            loading: false,
            state: { status: "idle", progress_pct: 0, message: "Sẵn sàng tự học từ <?= count($verifiedSamples ?? []) ?> mẫu đã xác nhận.", sample_count: <?= count($verifiedSamples ?? []) ?> },
            pollTimer: null,
            init() { this.fetchStatus(); },
            async fetchStatus() {
                try {
                    const r = await fetch("index.php?page=api_retrain_status");
                    const d = await r.json();
                    if (d && d.state) {
                        this.state = d.state;
                        if (this.state.status === "running" && !this.pollTimer) {
                            this.pollTimer = setInterval(() => this.fetchStatus(), 3000);
                        } else if (this.state.status !== "running" && this.pollTimer) {
                            clearInterval(this.pollTimer);
                            this.pollTimer = null;
                            if (d.auto_registered) {
                                setTimeout(() => window.location.reload(), 1200);
                            }
                        }
                    }
                } catch (e) {}
            },
            async startRetrain() {
                this.loading = true;
                try {
                    const fd = new FormData();
                    fd.append("csrf_token", "<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>");
                    fd.append("epochs", this.epochs);
                    fd.append("auto_reload", this.autoReload ? "1" : "0");
                    const r = await fetch("index.php?page=api_retrain_start", { method: "POST", body: fd });
                    const d = await r.json();
                    if (d.success && d.state) {
                        this.state = d.state;
                        if (!this.pollTimer) this.pollTimer = setInterval(() => this.fetchStatus(), 3000);
                    } else {
                        alert(d.error || "Không thể bắt đầu tự học.");
                    }
                } catch (e) {
                    alert("Lỗi kết nối máy chủ.");
                } finally {
                    this.loading = false;
                }
            }
         }'>
        <div class="qc-card-body d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div class="flex-grow-1">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="bi bi-stars text-success fs-5"></i>
                    <h2 class="h6 fw-bold mb-0">Vòng lặp Tự học AI (Closed-Loop Active Learning)</h2>
                    <span class="badge"
                          :class="state.status === 'running' ? 'bg-warning text-dark' : (state.status === 'completed' ? 'bg-success' : (state.status === 'failed' ? 'bg-danger' : 'bg-secondary'))"
                          x-text="state.status === 'running' ? 'Đang huấn luyện...' : (state.status === 'completed' ? 'Hoàn tất' : (state.status === 'failed' ? 'Lỗi' : 'Sẵn sàng'))"></span>
                </div>
                <p class="small text-muted mb-2" x-text="state.message"></p>
                <div class="progress" style="height: 8px;" x-show="state.status === 'running' || state.progress_pct > 0">
                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                         role="progressbar" :style="'width: ' + (state.progress_pct || 0) + '%'"></div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <select class="form-select form-select-sm" style="width: auto;" x-model="epochs" :disabled="state.status === 'running'">
                    <option value="5">5 epochs (Nhanh)</option>
                    <option value="10">10 epochs (Chuẩn)</option>
                    <option value="20">20 epochs (Sâu)</option>
                </select>
                <div class="form-check form-switch mb-0 me-1">
                    <input class="form-check-input" type="checkbox" id="autoReloadSwitch" x-model="autoReload" :disabled="state.status === 'running'">
                    <label class="form-check-label small" for="autoReloadSwitch">Nạp nóng</label>
                </div>
                <button type="button" class="btn btn-success btn-sm d-inline-flex align-items-center gap-1 px-3 fw-semibold"
                        @click="startRetrain()" :disabled="loading || state.status === 'running'">
                    <i class="bi bi-cpu"></i>
                    <span x-text="state.status === 'running' ? 'Đang học...' : 'Tự học ngay'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- mAP50 Evolution Chart -->
    <?php
        $chartModels = array_values(array_filter(array_reverse($models ?? []), static fn($m) => isset($m['map50']) && $m['map50'] !== null));
    ?>
    <?php if (!empty($chartModels)): ?>
    <div class="qc-card mb-4">
        <div class="qc-card-header d-flex align-items-center justify-content-between">
            <h2 class="qc-card-title mb-0">
                <i class="bi bi-graph-up-arrow text-success"></i>
                <span>Tiến hóa độ chính xác AI (mAP50 qua các phiên bản)</span>
            </h2>
            <span class="badge bg-light text-dark border"><?= count($chartModels) ?> phiên bản</span>
        </div>
        <div class="qc-card-body">
            <canvas id="map50EvolutionChart" style="max-height: 200px;"></canvas>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const ctx = document.getElementById('map50EvolutionChart');
        if (!ctx || typeof Chart === 'undefined') return;
        const labels = <?= json_encode(array_map(static fn($m) => $m['model_version'], $chartModels), JSON_UNESCAPED_UNICODE) ?>;
        const values = <?= json_encode(array_map(static fn($m) => round((float)$m['map50'] * 100, 2), $chartModels)) ?>;
        new Chart(ctx, {
            type: 'line',
            data: {
                labels,
                datasets: [{
                    label: 'mAP50 (%)',
                    data: values,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.12)',
                    tension: 0.3,
                    fill: true,
                    pointRadius: 4,
                    pointBackgroundColor: '#059669'
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { min: 0, max: 100, ticks: { callback: v => v + '%' } } }
            }
        });
    });
    </script>
    <?php endif; ?>

    <div class="qc-card mb-4" x-show="showAddModel" x-cloak style="border-top: 3px solid var(--qc-accent);">
        <div class="qc-card-header">
            <h2 class="qc-card-title">
                <i class="bi bi-plus-square text-primary"></i>
                <span>Đăng ký phiên bản mô hình mới</span>
            </h2>
            <button type="button" class="btn-close" aria-label="Đóng" @click="showAddModel = false"></button>
        </div>
        <div class="qc-card-body">
            <form method="POST" action="index.php?page=models" class="row g-3">
                <?= \App\Services\SecurityHelper::csrfField() ?>
                <input type="hidden" name="create_model" value="1">
                <div class="col-md-3">
                    <label class="form-label" for="model_version">Tên phiên bản <span class="text-danger">*</span></label>
                    <input type="text" id="model_version" name="model_version" class="form-control form-control-sm font-mono" placeholder="yolov8s-surface-v2" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="architecture">Kiến trúc</label>
                    <input type="text" id="architecture" name="architecture" class="form-control form-control-sm" value="YOLOv8 Small">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="dataset_name">Dataset</label>
                    <input type="text" id="dataset_name" name="dataset_name" class="form-control form-control-sm font-mono" value="NEU-DET + GC10">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="map50">mAP@50 (0–1)</label>
                    <input type="number" id="map50" step="0.001" min="0" max="1" name="map50" class="form-control form-control-sm font-mono" placeholder="0.912">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="default_conf_threshold">Ngưỡng mặc định</label>
                    <input type="number" id="default_conf_threshold" step="0.05" min="0.05" max="0.99" name="default_conf_threshold" class="form-control form-control-sm font-mono" value="0.45">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="weights_path">Đường dẫn weights</label>
                    <input type="text" id="weights_path" name="weights_path" class="form-control form-control-sm font-mono" value="service-python/models/best.pt">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="notes">Ghi chú</label>
                    <input type="text" id="notes" name="notes" class="form-control form-control-sm" placeholder="Mô hình fine-tune với ảnh thực tế...">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" name="is_active" id="new_model_active" checked>
                        <label class="form-check-label small fw-semibold" for="new_model_active">Kích hoạt</label>
                    </div>
                </div>
                <div class="col-12 d-flex justify-content-end gap-2 pt-2 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="showAddModel = false">Đóng</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Lưu mô hình</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Model Registry Cards -->
    <div class="row g-4 mb-4">
        <?php if (empty($models)): ?>
            <div class="col-12">
                <div class="alert alert-info">Chưa có mô hình nào trong bảng <code>model_registry</code>.</div>
            </div>
        <?php else: ?>
            <?php foreach ($models as $m): ?>
                <div class="col-lg-6">
                    <div class="qc-card h-100" style="<?= !empty($m['is_active']) ? 'border-top: 3px solid var(--qc-accent);' : '' ?>">
                        <div class="qc-card-body">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                <div>
                                    <h2 class="h5 fw-bold mb-1 font-mono"><?= htmlspecialchars((string)$m['model_version'], ENT_QUOTES, 'UTF-8') ?></h2>
                                    <div class="small text-muted">
                                        Kiến trúc: <strong><?= htmlspecialchars((string)$m['architecture'], ENT_QUOTES, 'UTF-8') ?></strong> ·
                                        Dataset: <code><?= htmlspecialchars((string)$m['dataset_name'], ENT_QUOTES, 'UTF-8') ?></code>
                                    </div>
                                </div>
                                <?php if (!empty($m['is_active'])): ?>
                                    <span class="status-pill status-ok">Đang kích hoạt</span>
                                <?php else: ?>
                                    <span class="status-pill status-neutral">Tạm tắt</span>
                                <?php endif; ?>
                            </div>

                            <div class="row g-2 text-center small mb-3">
                                <div class="col-4">
                                    <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                                        <div class="text-muted">mAP@50</div>
                                        <div class="fw-bold fs-6 font-mono text-primary">
                                            <?= ($m['map50'] ?? null) !== null ? number_format((float)$m['map50'] * 100, 1) . '%' : '--' ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                                        <div class="text-muted">Ngưỡng mặc định</div>
                                        <div class="fw-bold fs-6 font-mono"><?= number_format((float)$m['default_conf_threshold'], 2) ?></div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                                        <div class="text-muted">Lượt đã chấm</div>
                                        <div class="fw-bold fs-6 font-mono"><?= (int)($m['usage_count'] ?? 0) ?></div>
                                    </div>
                                </div>
                            </div>

                            <p class="small text-muted mb-3"><?= htmlspecialchars((string)($m['notes'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>

                            <form method="POST" action="index.php?page=models" class="row g-2 align-items-end border-top pt-3">
                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                <input type="hidden" name="update_model_config" value="1">
                                <input type="hidden" name="model_id" value="<?= (int)$m['id'] ?>">

                                <div class="col-5">
                                    <label class="form-label small mb-1" for="conf_<?= (int)$m['id'] ?>">Ngưỡng tin cậy</label>
                                    <input type="number" id="conf_<?= (int)$m['id'] ?>" step="0.05" min="0.05" max="0.99" name="default_conf_threshold" class="form-control form-control-sm font-mono" value="<?= number_format((float)$m['default_conf_threshold'], 2) ?>">
                                </div>
                                <div class="col-4">
                                    <div class="form-check form-switch mb-1">
                                        <input class="form-check-input" type="checkbox" name="is_active" id="active_<?= (int)$m['id'] ?>" <?= !empty($m['is_active']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="active_<?= (int)$m['id'] ?>">Kích hoạt</label>
                                    </div>
                                </div>
                                <div class="col-3 text-end">
                                    <button type="submit" class="btn btn-primary btn-sm w-100">Lưu</button>
                                </div>
                            </form>

                            <?php if (!empty($m['weights_path'])): ?>
                                <form method="POST" action="index.php?page=models" class="mt-2">
                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                    <input type="hidden" name="reload_weights_path" value="<?= htmlspecialchars((string)$m['weights_path'], ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm w-100 font-mono">
                                        <i class="bi bi-arrow-repeat me-1"></i> Nạp trọng số lên AI (<?= htmlspecialchars(basename((string)$m['weights_path']), ENT_QUOTES, 'UTF-8') ?>)
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Active Learning Uncertainty Sampling Review Queue -->
    <?php
        $uncertainInspections = $uncertainInspections ?? [];
        $liveUncertaintySamples = $liveUncertainty['samples'] ?? [];
        $availableWeights = $availableWeights ?? ['best.pt'];
    ?>
    <div class="qc-card mb-4 overflow-hidden" style="border-left: 4px solid var(--qc-pending);">
        <div class="qc-card-header flex-wrap gap-2">
            <h2 class="qc-card-title">
                <i class="bi bi-bullseye text-warning"></i>
                <span>Hàng Đợi Ưu Tiên Gán Nhãn — Uncertainty Sampling (<code>conf &lt; 0.65</code>)</span>
            </h2>
            <div class="d-flex align-items-center gap-2">
                <span class="status-pill status-pending font-mono"><?= count($uncertainInspections) ?> mẫu chờ QC duyệt</span>
                <?php if (!empty($liveUncertaintySamples)): ?>
                    <span class="status-pill status-info font-mono">AI Buffer: <?= count($liveUncertaintySamples) ?></span>
                <?php endif; ?>
                <a href="index.php?page=inspection&status=UNCERTAIN" class="btn btn-outline-secondary btn-sm">Xem toàn bộ &rarr;</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-modern mb-0">
                <thead>
                    <tr>
                        <th>Ảnh</th>
                        <th>Mã sản phẩm</th>
                        <th>Lô sản xuất</th>
                        <th>Min Confidence</th>
                        <th>Điểm Bất Định</th>
                        <th>Số vùng nghi ngờ</th>
                        <th class="text-end">Thao tác Active Learning</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($uncertainInspections)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted small">
                                <i class="bi bi-check2-all text-success me-1"></i>
                                Không có mẫu bất định nào tồn đọng — toàn bộ dự đoán confidence thấp đã được QC kiểm duyệt.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($uncertainInspections as $ui): ?>
                            <?php
                                $minConf = (float)($ui['min_confidence'] ?? $ui['confidence_score'] ?? 0);
                                $uScore = round(max(0.0, 1.0 - $minConf) * 100, 1);
                                $thumb = !empty($ui['result_image']) ? (string)$ui['result_image'] : (string)($ui['original_image'] ?? '');
                            ?>
                            <tr>
                                <td style="width: 60px;">
                                    <img src="<?= htmlspecialchars($thumb, ENT_QUOTES, 'UTF-8') ?>" alt="Thumb" class="qc-thumb">
                                </td>
                                <td class="fw-semibold font-mono"><?= htmlspecialchars((string)$ui['product_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-mono small text-muted"><?= htmlspecialchars((string)($ui['batch_no'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-mono fw-bold" style="color: var(--qc-pending);"><?= number_format($minConf * 100, 1) ?>%</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2" style="min-width: 120px;">
                                        <div class="progress flex-grow-1" style="height: 6px;">
                                            <div class="progress-bar bg-warning" style="width: <?= min(100, $uScore) ?>%;"></div>
                                        </div>
                                        <span class="font-mono small fw-semibold"><?= number_format($uScore, 0) ?>%</span>
                                    </div>
                                </td>
                                <td class="font-mono small"><?= (int)($ui['defect_count'] ?? 1) ?> box</td>
                                <td class="text-end">
                                    <a href="index.php?page=inspection_detail&id=<?= (int)$ui['id'] ?>" class="btn btn-warning btn-sm fw-semibold">
                                        <i class="bi bi-Bounding-box-circles bi-pencil-square me-1"></i>Duyệt &amp; Gán nhãn
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- A/B Model Comparison Arena -->
    <div class="qc-card mb-4"
         x-data='{
            modelA: <?= json_encode($availableWeights[0] ?? "best.pt") ?>,
            modelB: <?= json_encode($availableWeights[1] ?? ($availableWeights[0] ?? "best.pt")) ?>,
            threshold: 0.45,
            busy: false,
            err: "",
            res: null,
            async runCompare(ev) {
                const fileInput = this.$refs.cmpFile;
                if (!fileInput || !fileInput.files.length) {
                    this.err = "Vui lòng chọn 1 ảnh bề mặt để chạy đối chứng.";
                    return;
                }
                this.busy = true;
                this.err = "";
                this.res = null;
                try {
                    const fd = new FormData();
                    fd.append("csrf_token", "<?= htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8") ?>");
                    fd.append("model_a", this.modelA);
                    fd.append("model_b", this.modelB);
                    fd.append("confidence_threshold", this.threshold);
                    fd.append("compare_image", fileInput.files[0]);
                    const r = await fetch("index.php?page=api_compare_models", { method: "POST", body: fd });
                    const d = await r.json();
                    if (!d.success) {
                        this.err = d.error || "Không thể đối chứng mô hình.";
                    } else {
                        this.res = d;
                    }
                } catch (e) {
                    this.err = "Lỗi kết nối máy chủ khi chạy đối chứng A/B.";
                } finally {
                    this.busy = false;
                }
            }
         }'>
        <div class="qc-card-header flex-wrap gap-2">
            <h2 class="qc-card-title">
                <i class="bi bi-columns-gap text-primary"></i>
                <span>Phòng Thử Nghiệm Đối Chứng Mô Hình (A/B Model Arena)</span>
            </h2>
            <span class="status-pill status-accent font-mono">Side-by-Side Benchmark</span>
        </div>
        <div class="qc-card-body">
            <form @submit.prevent="runCompare" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Mô hình A (Baseline / Hiện hành)</label>
                    <select class="form-select form-select-sm font-mono" x-model="modelA">
                        <?php foreach ($availableWeights as $wf): ?>
                            <option value="<?= htmlspecialchars((string)$wf, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$wf, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Mô hình B (Ứng viên / Active Learning)</label>
                    <select class="form-select form-select-sm font-mono" x-model="modelB">
                        <?php foreach ($availableWeights as $wf): ?>
                            <option value="<?= htmlspecialchars((string)$wf, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$wf, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Ngưỡng Conf</label>
                    <input type="number" step="0.05" min="0.05" max="0.99" class="form-control form-control-sm font-mono" x-model="threshold">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Ảnh bề mặt kiểm chứng</label>
                    <div class="d-flex gap-2">
                        <input type="file" x-ref="cmpFile" accept=".jpg,.jpeg,.png,.bmp" class="form-control form-control-sm">
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold text-nowrap" :disabled="busy">
                            <span x-show="!busy"><i class="bi bi-lightning-charge me-1"></i>So sánh</span>
                            <span x-show="busy">Đang chạy...</span>
                        </button>
                    </div>
                </div>
            </form>

            <template x-if="err">
                <div class="alert alert-danger py-2 px-3 small mt-3 mb-0" x-text="err"></div>
            </template>

            <template x-if="res">
                <div class="row g-3 mt-2">
                    <template x-for="(side, key) in { 'Model A': res.model_a, 'Model B': res.model_b }" :key="key">
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 border h-100" style="background: var(--qc-surface-subtle);">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        <span class="badge bg-primary me-1" x-text="key"></span>
                                        <code class="fw-bold" x-text="side.model"></code>
                                    </div>
                                    <span class="status-pill font-mono"
                                          :class="side.status === 'OK' ? 'status-ok' : 'status-defect'"
                                          x-text="side.status + ' · ' + side.recommended_action"></span>
                                </div>
                                <div class="row g-2 text-center small font-mono mb-2">
                                    <div class="col-4"><div class="p-2 border rounded bg-body">Lỗi: <strong x-text="side.defect_count"></strong></div></div>
                                    <div class="col-4"><div class="p-2 border rounded bg-body">Max Conf: <strong x-text="(side.max_confidence * 100).toFixed(1) + '%'"></strong></div></div>
                                    <div class="col-4"><div class="p-2 border rounded bg-body">Trễ: <strong x-text="side.processing_time_ms + ' ms'"></strong></div></div>
                                </div>
                                <template x-if="side.annotated_image_base64">
                                    <div class="text-center border rounded p-2 bg-dark">
                                        <img :src="'data:image/jpeg;base64,' + side.annotated_image_base64" class="img-fluid rounded" style="max-height: 240px; object-fit: contain;" alt="Compare output">
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </div>

    <!-- Local Dataset Hub -->
    <div class="qc-card mb-4">
        <div class="qc-card-header">
            <h2 class="qc-card-title">
                <i class="bi bi-folder2-open text-primary"></i>
                <span>Kho Dataset Huấn Luyện Cục Bộ (<code>data/datasets/</code>)</span>
            </h2>
            <span class="status-pill status-accent font-mono"><?= count($localDatasets ?? []) ?> bộ dữ liệu</span>
        </div>
        <div class="qc-card-body">
            <?php if (empty($localDatasets)): ?>
                <div class="text-muted small">Chưa phát hiện bộ dataset nào trong <code>data/datasets/</code>.</div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($localDatasets as $ds): ?>
                        <div class="col-lg-6">
                            <div class="p-3 rounded-3 border h-100" style="background: var(--qc-surface-subtle); border-color: var(--qc-border) !important;">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <h3 class="h6 fw-bold font-mono mb-1"><?= htmlspecialchars((string)$ds['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                        <div class="small text-muted font-mono">
                                            Tổng: <strong><?= number_format((int)$ds['counts']['total']) ?></strong> ảnh
                                            (Train <?= (int)$ds['counts']['train'] ?> · Val <?= (int)$ds['counts']['val'] ?> · Test <?= (int)$ds['counts']['test'] ?>)
                                        </div>
                                    </div>
                                    <span class="status-pill <?= !empty($ds['has_yaml']) ? 'status-ok' : 'status-pending' ?> font-mono">
                                        <?= !empty($ds['has_yaml']) ? 'YOLO Ready' : 'Thiếu data.yaml' ?>
                                    </span>
                                </div>

                                <?php if (!empty($ds['classes'])): ?>
                                    <div class="d-flex flex-wrap gap-1 mb-3">
                                        <?php foreach ($ds['classes'] as $cls): ?>
                                            <span class="status-pill status-neutral font-mono" style="font-size: 0.7rem;"><?= htmlspecialchars((string)$cls, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($ds['samples'])): ?>
                                    <div class="d-flex flex-wrap gap-2 mb-2">
                                        <?php foreach ($ds['samples'] as $sp): ?>
                                            <form method="POST" action="index.php?page=dataset_inspect" class="m-0 d-inline-block text-center">
                                                <?= \App\Services\SecurityHelper::csrfField() ?>
                                                <input type="hidden" name="sample_path" value="<?= htmlspecialchars((string)$sp, ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn p-0 border-0 bg-transparent" title="Bấm để quét thử AI ảnh này">
                                                    <img src="index.php?page=dataset_sample&path=<?= urlencode((string)$sp) ?>"
                                                         alt="Mẫu dataset"
                                                         class="qc-thumb"
                                                         style="width: 52px; height: 52px;">
                                                </button>
                                            </form>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-cursor me-1"></i>Bấm vào ảnh mẫu bất kỳ để quét thử AI ngay</div>
                                <?php endif; ?>

                                <div class="mt-2 pt-2 border-top small font-mono text-muted text-truncate" title="python service-python/train_surface_detector.py --data data/datasets/<?= htmlspecialchars((string)$ds['name'], ENT_QUOTES, 'UTF-8') ?>/data.yaml">
                                    <code>train_surface_detector.py --data data/datasets/<?= htmlspecialchars((string)$ds['name'], ENT_QUOTES, 'UTF-8') ?>/data.yaml</code>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Verified Active Learning Dataset -->
    <div class="qc-card overflow-hidden">
        <div class="qc-card-header">
            <h2 class="qc-card-title">
                <i class="bi bi-database-check text-success"></i>
                <span>Dữ liệu đã được QC xác thực (sẵn sàng cho Active Learning)</span>
            </h2>
            <span class="status-pill status-accent font-mono"><?= count($verifiedSamples) ?> dòng nhãn</span>
        </div>
        <div class="table-responsive">
            <table class="table table-modern mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Mã sản phẩm</th>
                        <th>Nhãn cuối (QC)</th>
                        <th>Loại lỗi (đã lọc giả)</th>
                        <th>Tọa độ Bounding Box</th>
                        <th>Mô hình gốc</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($verifiedSamples)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted small">Chưa có mẫu xác thực nào.</td></tr>
                    <?php else: ?>
                        <?php foreach (array_slice($verifiedSamples, 0, 15) as $vs): ?>
                            <tr>
                                <td class="text-muted font-mono small">#<?= (int)$vs['id'] ?></td>
                                <td class="fw-semibold font-mono"><?= htmlspecialchars((string)$vs['product_code'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <span class="status-pill <?= ($vs['final_status'] ?? '') === 'OK' ? 'status-ok' : 'status-defect' ?>">
                                        <?= htmlspecialchars((string)$vs['final_status'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td>
                                    <?= !empty($vs['defect_code'])
                                        ? '<span class="status-pill status-neutral font-mono">' . htmlspecialchars((string)$vs['defect_code'], ENT_QUOTES, 'UTF-8') . '</span>'
                                        : '<span class="text-muted small">Không lỗi (Background)</span>' ?>
                                </td>
                                <td class="font-mono small">
                                    <?= $vs['bbox_x1'] !== null ? '[' . (int)$vs['bbox_x1'] . ', ' . (int)$vs['bbox_y1'] . ', ' . (int)$vs['bbox_x2'] . ', ' . (int)$vs['bbox_y2'] . ']' : '--' ?>
                                </td>
                                <td><code class="small"><?= htmlspecialchars((string)($vs['model_version'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
