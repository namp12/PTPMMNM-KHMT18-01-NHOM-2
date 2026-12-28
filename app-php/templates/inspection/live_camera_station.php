<?php
$pageTitle = 'Camera Realtime QC';
ob_start();
$activeBatches = $activeBatches ?? [];
$demoCameraSamples = $demoCameraSamples ?? [];
$csrfToken = \App\Services\SecurityHelper::getCsrfToken();
$aiBaseUrl = rtrim((string)(getenv('AI_SERVICE_URL') ?: 'http://127.0.0.1:8000'), '/');
$wsBaseUrl = preg_replace('/^http/i', 'ws', $aiBaseUrl) . '/ws/live-inspect';
?>

<div x-data="qcCameraStation('<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars((string)($defaultThreshold ?? '0.45'), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($wsBaseUrl, ENT_QUOTES, 'UTF-8') ?>')"
     @beforeunload.window="stopCamera()"
     @keydown.window="handleShortcut($event)">

    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-broadcast"></i>
                <span>Thị giác máy trực tiếp (Realtime WebSocket + AI)</span>
            </div>
            <h1 class="page-title">Trạm Camera Realtime QC</h1>
            <p class="page-subtitle">Nhận diện khung lỗi trực tiếp tốc độ cao, tự động lưu bằng chứng khi phát hiện lỗi, hỗ trợ vùng băng chuyền (ROI) và phím tắt <code>Space</code></p>
        </div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="status-pill font-mono"
                  x-show="liveDetect" x-cloak
                  :class="wsConnected ? 'status-ok' : 'status-neutral'">
                <i class="bi" :class="wsConnected ? 'bi-lightning-charge-fill' : 'bi-arrow-left-right'"></i>
                <span x-text="wsConnected ? 'Kết nối trực tiếp' : 'Chế độ dự phòng'"></span>
            </span>
            <button type="button"
                    class="btn btn-sm"
                    :class="soundEnabled ? 'btn-outline-primary' : 'btn-outline-secondary'"
                    @click="soundEnabled = !soundEnabled">
                <i class="bi" :class="soundEnabled ? 'bi-volume-up-fill' : 'bi-volume-mute-fill'"></i>
                <span x-text="soundEnabled ? 'Âm báo: Bật' : 'Âm báo: Tắt'"></span>
            </button>
            <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-arrow-left"></i>
                <span>Danh sách</span>
            </a>
        </div>
    </div>

    <!-- THANH ĐẾM SẢN LƯỢNG PHIÊN REALTIME -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="qc-card p-2 px-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted">Đã lưu phiên này</span>
                <strong class="fs-5 font-mono" x-text="sessionTotal">0</strong>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-2 px-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted">Đạt chuẩn (OK)</span>
                <strong class="fs-5 font-mono text-success" x-text="sessionOk">0</strong>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-2 px-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted">Phát hiện Lỗi</span>
                <strong class="fs-5 font-mono text-danger" x-text="sessionDefect">0</strong>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="qc-card p-2 px-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted">Tỷ lệ Đạt phiên</span>
                <strong class="fs-5 font-mono text-primary" x-text="sessionPassRate() + '%'">100%</strong>
            </div>
        </div>
    </div>

    <div x-show="infoMsg" x-cloak class="alert alert-info py-2 small d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-info-circle-fill"></i>
        <span x-text="infoMsg"></span>
    </div>

    <div x-show="errorMsg" x-cloak class="alert alert-danger py-2 small d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span x-text="errorMsg"></span>
        </div>
        <button type="button" class="btn btn-sm btn-warning fw-semibold" @click="startSimulatedCamera()">
            <i class="bi bi-film me-1"></i>Dùng Camera Giả Lập Băng Chuyền (Không cần Webcam)
        </button>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="qc-card">
                <div class="qc-card-header flex-wrap gap-2">
                    <h2 class="qc-card-title">
                        <span class="qc-live-dot" x-show="cameraActive && !frozen" x-cloak></span>
                        <i class="bi bi-webcam text-primary" x-show="!cameraActive || frozen"></i>
                        <span>Khung hình trực tiếp</span>
                        <span class="status-pill status-accent font-mono" x-show="autoScan" x-cloak>AUTO <span x-text="autoIntervalSec + 's'"></span></span>
                        <span class="status-pill status-defect font-mono" x-show="autoSaveOnDefect && liveDetect" x-cloak>TỰ LƯU LỖI</span>
                    </h2>
                    <div class="d-flex gap-2 align-items-center flex-wrap">
                        <select class="form-select form-select-sm" style="max-width: 185px;" x-show="devices.length > 1" x-model="selectedDeviceId" @change="startCamera()" x-cloak>
                            <template x-for="d in devices" :key="d.deviceId">
                                <option :value="d.deviceId" x-text="d.label || 'Camera'"></option>
                            </template>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-secondary" x-show="cameraActive" @click="mirrorMode = !mirrorMode" title="Lật gương khung hình" x-cloak>
                            <i class="bi bi-symmetry-vertical"></i>
                        </button>
                        <button type="button" class="btn btn-sm" :class="frozen ? 'btn-warning' : 'btn-outline-secondary'" x-show="cameraActive" @click="toggleFreeze()" title="Tạm dừng / Tiếp tục khung hình" x-cloak>
                            <i class="bi" :class="frozen ? 'bi-play-circle-fill' : 'bi-pause-circle'"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-success" x-show="!cameraActive" @click="startCamera()">
                            <i class="bi bi-play-fill me-1"></i> Bật Camera
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-warning" x-show="!cameraActive" @click="startSimulatedCamera()" title="Chạy băng chuyền mẫu thật không cần webcam">
                            <i class="bi bi-film me-1"></i> Giả lập (Demo)
                        </button>
                        <label class="btn btn-sm btn-outline-primary mb-0" x-show="!cameraActive" title="Nạp tệp video MP4/WebM quay sẵn để AI quét realtime">
                            <i class="bi bi-file-earmark-play me-1"></i> Nạp Video
                            <input type="file" accept="video/mp4,video/webm,video/ogg" class="d-none" @change="startVideoFileCamera($event)">
                        </label>
                        <button type="button" class="btn btn-sm btn-outline-danger" x-show="cameraActive" @click="stopCamera()" x-cloak>
                            <i class="bi bi-stop-fill me-1"></i> Tắt
                        </button>
                    </div>
                </div>
                <div class="qc-card-body">
                    <div class="camera-viewport mb-3 position-relative">
                        <video x-ref="video" autoplay playsinline muted x-show="cameraActive && !isSimulated"
                               class="w-100 h-100"
                               :style="(mirrorMode ? 'transform: scaleX(-1); ' : '') + 'object-fit: fill;'"></video>
                        <canvas x-ref="simView" width="640" height="480" x-show="cameraActive && isSimulated" x-cloak
                                class="w-100 h-100"
                                :style="(mirrorMode ? 'transform: scaleX(-1); ' : '') + 'object-fit: fill;'"></canvas>
                        <canvas x-ref="overlay" x-show="cameraActive" x-cloak
                                class="position-absolute top-0 start-0 w-100 h-100"
                                :style="(mirrorMode ? 'transform: scaleX(-1); ' : '') + 'object-fit: fill; pointer-events: none; z-index: 5;'"></canvas>
                        <canvas x-ref="canvas" class="d-none"></canvas>

                        <!-- LIVE TELEMETRY HUD -->
                        <div x-show="cameraActive && liveDetect" x-cloak
                             class="position-absolute top-0 start-0 m-2 px-2 py-1 rounded font-mono small d-flex flex-wrap align-items-center gap-2"
                             style="background: rgba(9,13,22,0.82); color: #fff; backdrop-filter: blur(6px);">
                            <span class="badge" :class="liveStatus === 'DEFECT' ? 'bg-danger' : (liveStatus === 'OK' ? 'bg-success' : 'bg-secondary')" x-text="liveStatus === 'DEFECT' ? 'PHÁT HIỆN LỖI' : (liveStatus === 'OK' ? 'ĐẠT CHUẨN' : 'TRỰC TIẾP')"></span>
                            <span><strong x-text="liveDefects"></strong> lỗi</span>
                            <span x-show="liveFps > 0">· <strong x-text="liveFps"></strong> FPS</span>
                            <span x-show="liveMs !== null">· <span x-text="liveMs + 'ms'"></span></span>
                            <span x-show="liveLighting" class="opacity-75">· Ánh sáng: <span x-text="liveLighting"></span></span>
                            <span x-show="liveBlurry" class="badge bg-warning text-dark">Ảnh mờ!</span>
                        </div>

                        <div x-show="cameraActive && frozen" x-cloak
                             class="position-absolute bottom-0 start-50 translate-middle-x mb-2 px-3 py-1 rounded-pill small fw-bold"
                             style="background: rgba(245,158,11,0.92); color: #111;">
                            <i class="bi bi-pause-fill"></i> ĐANG TẠM DỪNG KHUNG HÌNH
                        </div>

                        <div x-show="cameraActive" x-cloak class="camera-reticle">
                            <span class="camera-corner tl"></span>
                            <span class="camera-corner tr"></span>
                            <span class="camera-corner bl"></span>
                            <span class="camera-corner br"></span>
                        </div>

                        <div x-show="!cameraActive" class="text-white-50 text-center p-4">
                            <i class="bi bi-camera-video-off fs-1 d-block mb-2"></i>
                            <div class="mb-3 small">Nhấn <strong>Bật Camera</strong> để dùng webcam thật, hoặc <strong>Camera Giả Lập</strong> nếu máy tính không gắn webcam</div>
                            <div class="d-flex justify-content-center flex-wrap gap-2">
                                <button type="button" class="btn btn-primary btn-sm px-4" @click="startCamera()">
                                    <i class="bi bi-camera-fill me-1"></i> Kích hoạt Camera ngay
                                </button>
                                <button type="button" class="btn btn-warning btn-sm px-3 fw-semibold text-dark" @click="startSimulatedCamera()">
                                    <i class="bi bi-film me-1"></i> Chạy Camera Giả Lập (Demo)
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="cam_product_code">Mã sản phẩm</label>
                            <input type="text" id="cam_product_code" class="form-control form-control-sm font-mono" x-model="productCode">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="cam_batch_no">Mã lô</label>
                            <input type="text" id="cam_batch_no" class="form-control form-control-sm font-mono" list="camBatches" x-model="batchNo" placeholder="VD: BATCH-2026-A1">
                            <datalist id="camBatches">
                                <?php foreach ($activeBatches as $ab): ?>
                                    <option value="<?= htmlspecialchars((string)$ab['batch_no'], ENT_QUOTES, 'UTF-8') ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label d-flex justify-content-between" for="cam_threshold">
                                <span>Ngưỡng AI</span>
                                <span class="font-mono" x-text="threshold"></span>
                            </label>
                            <input type="range" id="cam_threshold" class="form-range mt-1" min="0.1" max="0.95" step="0.05" x-model="threshold">
                        </div>
                    </div>

                    <!-- TÙY CHỌN REALTIME NÂNG CAO -->
                    <div class="d-flex flex-wrap align-items-center gap-3 mt-3 pt-2 border-top small">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="camClahe" x-model="enhanceContrast">
                            <label class="form-check-label fw-semibold" for="camClahe">Tăng tương phản CLAHE</label>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="camRoi" x-model="roiEnabled">
                            <label class="form-check-label fw-semibold" for="camRoi">Vùng băng chuyền (ROI)</label>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="camAutoDefect" x-model="autoSaveOnDefect">
                            <label class="form-check-label fw-semibold text-danger" for="camAutoDefect">Tự lưu CSDL khi thấy lỗi</label>
                        </div>
                        <div class="d-inline-flex align-items-center gap-1 ms-auto">
                            <span class="text-muted">Tốc độ Live:</span>
                            <select class="form-select form-select-sm font-mono" style="width: 115px;" x-model="liveDelayMs">
                                <option value="0">Siêu nhanh</option>
                                <option value="150">Mượt (150ms)</option>
                                <option value="450">Tiết kiệm</option>
                            </select>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 pt-3 border-top">
                        <div class="d-inline-flex align-items-center gap-2 flex-wrap">
                            <button type="button"
                                    class="btn btn-sm"
                                    :class="liveDetect ? 'btn-danger fw-semibold' : 'btn-outline-danger'"
                                    :disabled="!cameraActive"
                                    @click="toggleLiveDetect()">
                                <i class="bi bi-bounding-box-circles"></i>
                                <span x-text="liveDetect ? 'Dừng Live AI' : 'Bật Live AI (BBox)'"></span>
                            </button>
                            <button type="button"
                                    class="btn btn-sm"
                                    :class="autoScan ? 'btn-warning fw-semibold' : 'btn-outline-secondary'"
                                    :disabled="!cameraActive"
                                    @click="toggleAutoScan()">
                                <i class="bi" :class="autoScan ? 'bi-pause-circle-fill' : 'bi-arrow-repeat'"></i>
                                <span x-text="autoScan ? 'Dừng Auto-Scan' : 'Auto-Scan'"></span>
                            </button>
                            <select class="form-select form-select-sm font-mono" style="width: 68px;" x-model="autoIntervalSec" @change="syncAutoTimer()">
                                <option value="2">2s</option>
                                <option value="3">3s</option>
                                <option value="5">5s</option>
                            </select>
                        </div>

                        <button type="button"
                                class="btn btn-primary px-4 fw-semibold"
                                :disabled="!cameraActive || scanning"
                                @click="captureAndInspect()">
                            <span x-show="!scanning"><i class="bi bi-aperture me-1"></i> Chụp &amp; Lưu (Space)</span>
                            <span x-show="scanning" x-cloak>
                                <span class="spinner-border spinner-border-sm me-1"></span> Đang phân tích AI...
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="qc-card mb-4">
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-lightning-charge-fill text-warning"></i>
                        <span>Kết quả kiểm định vừa lưu</span>
                    </h2>
                </div>
                <div class="qc-card-body">
                    <template x-if="!result">
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-bounding-box-circles fs-1 d-block mb-2 opacity-50"></i>
                            <div class="small">Nhấn <strong>Space</strong>, bấm <strong>Chụp &amp; Lưu</strong>, hoặc bật <strong>Tự lưu khi thấy lỗi</strong> để ghi nhận bằng chứng vào CSDL.</div>
                        </div>
                    </template>

                    <template x-if="result">
                        <div x-cloak>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <div class="small text-muted">Sản phẩm</div>
                                    <div class="fw-bold fs-5 font-mono" x-text="result.product_code"></div>
                                </div>
                                <span class="status-pill font-mono"
                                      :class="result.status === 'OK' ? 'status-ok' : (result.status === 'DEFECT' ? 'status-defect' : 'status-pending')"
                                      x-text="result.status === 'OK' ? 'Đạt chuẩn' : (result.status === 'DEFECT' ? 'Có lỗi' : 'Chờ kiểm')"></span>
                            </div>

                            <div class="alert alert-warning py-2 small" x-show="result.warning">
                                <span x-text="result.warning"></span>
                            </div>

                            <div class="studio-img-wrap mb-3">
                                <img :src="result.result_image || result.original_image" alt="Kết quả Camera">
                            </div>

                            <div class="row g-2 text-center small mb-3">
                                <div class="col-4">
                                    <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                                        <div class="text-muted">Số lỗi</div>
                                        <div class="fw-bold font-mono" x-text="result.defect_count"></div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                                        <div class="text-muted">Độ tin cậy</div>
                                        <div class="fw-bold font-mono" x-text="result.max_confidence !== null ? (result.max_confidence * 100).toFixed(1) + '%' : '--'"></div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="p-2 rounded-3" style="background: var(--qc-surface-subtle); border: 1px solid var(--qc-border);">
                                        <div class="text-muted">Độ trễ</div>
                                        <div class="fw-bold font-mono" x-text="result.processing_time_ms !== null ? result.processing_time_ms + ' ms' : '--'"></div>
                                    </div>
                                </div>
                            </div>

                            <template x-if="result.defects && result.defects.length > 0">
                                <div class="mb-3 p-2 rounded-3 border" style="background: var(--qc-surface-subtle);">
                                    <div class="small fw-semibold text-muted mb-1">Khuyết tật nhận diện được:</div>
                                    <div class="d-flex flex-wrap gap-1">
                                        <template x-for="(df, idx) in result.defects" :key="idx">
                                            <span class="status-pill status-defect small">
                                                <span x-text="df.defect_type_vi || translateDefect(df.defect_type)"></span>
                                                <span class="font-mono opacity-75" x-text="Math.round((df.confidence || 0) * 100) + '%'"></span>
                                            </span>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <div class="d-flex gap-2">
                                <form method="POST" action="index.php?page=inspection_retry" class="m-0">
                                    <?= \App\Services\SecurityHelper::csrfField() ?>
                                    <input type="hidden" name="id" :value="result.inspection_id">
                                    <button type="submit" class="btn btn-outline-info btn-sm fw-semibold">
                                        <i class="bi bi-arrow-repeat"></i> Test lại
                                    </button>
                                </form>
                                <a :href="'index.php?page=inspection_detail&id=' + result.inspection_id" class="btn btn-outline-primary flex-fill btn-sm fw-semibold">
                                    Mở chi tiết &amp; Sửa nhãn / In phiếu &rarr;
                                </a>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- LỊCH SỬ PHIÊN QUÉT -->
            <div class="qc-card" x-show="recentCaptures.length > 0" x-cloak>
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-clock-history text-primary"></i>
                        <span>Lịch sử phiên quét</span>
                    </h2>
                    <span class="status-pill status-neutral font-mono" x-text="recentCaptures.length + ' mẫu gần nhất'"></span>
                </div>
                <div class="qc-card-body p-2">
                    <template x-for="c in recentCaptures" :key="c.id">
                        <a :href="'index.php?page=inspection_detail&id=' + c.id"
                           class="d-flex align-items-center justify-content-between gap-2 p-2 rounded-2 text-decoration-none text-body border-bottom">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <img :src="c.thumb" alt="" class="qc-thumb" style="width: 36px; height: 36px;">
                                <div class="min-w-0">
                                    <div class="font-mono small fw-semibold text-truncate" x-text="c.code"></div>
                                    <div class="text-muted font-mono" style="font-size: 0.72rem;" x-text="c.defects + ' lỗi'"></div>
                                </div>
                            </div>
                            <span class="status-pill font-mono"
                                  :class="c.status === 'OK' ? 'status-ok' : (c.status === 'DEFECT' ? 'status-defect' : 'status-pending')"
                                  x-text="c.status === 'OK' ? 'Đạt chuẩn' : (c.status === 'DEFECT' ? 'Có lỗi' : 'Chờ kiểm')"></span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function qcCameraStation(csrfToken, defaultThreshold, wsUrl) {
    return {
        stream: null,
        cameraActive: false,
        frozen: false,
        mirrorMode: false,
        scanning: false,
        autoScan: false,
        autoIntervalSec: 3,
        autoTimer: null,
        liveDetect: false,
        liveBusy: false,
        liveLoopTimer: null,
        liveDelayMs: 150,
        liveStatus: '',
        liveDefects: 0,
        liveMs: null,
        liveFps: 0,
        liveLighting: '',
        liveBlurry: false,
        _fpsCount: 0,
        _fpsLastTs: 0,
        ws: null,
        wsConnected: false,
        roiEnabled: false,
        autoSaveOnDefect: false,
        _lastAutoSaveTs: 0,
        soundEnabled: true,
        devices: [],
        selectedDeviceId: '',
        productCode: 'CAM-' + new Date().toISOString().slice(11,19).replace(/:/g, ''),
        batchNo: '',
        threshold: defaultThreshold || '0.45',
        enhanceContrast: false,
        errorMsg: '',
        infoMsg: '',
        result: null,
        recentCaptures: [],
        sessionTotal: 0,
        sessionOk: 0,
        sessionDefect: 0,
        isSimulated: false,
        _simTimer: null,
        _simCanvas: null,
        _simImages: [],
        _simIndex: 0,
        _simOffsetX: 0,
        demoSampleUrls: <?= json_encode($demoCameraSamples, JSON_UNESCAPED_UNICODE) ?>,
        defectMapVi: <?= json_encode(\App\Services\DefectTranslator::getSimpleMap(), JSON_UNESCAPED_UNICODE) ?>,

        sessionPassRate() {
            if (this.sessionTotal <= 0) return 100;
            return Math.round((this.sessionOk / this.sessionTotal) * 1000) / 10;
        },

        handleShortcut(e) {
            if (e.code === 'Space' && this.cameraActive && !this.scanning) {
                const tag = (e.target && e.target.tagName || '').toLowerCase();
                if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
                    e.preventDefault();
                    this.captureAndInspect();
                }
            }
        },

        toggleFreeze() {
            const video = this.$refs.video;
            if (!video || !this.cameraActive) return;
            this.frozen = !this.frozen;
            if (this.frozen) {
                video.pause();
            } else {
                video.play().catch(() => {});
            }
        },

        translateDefect(code) {
            if (!code) return 'Khuyết tật';
            const k = String(code).toLowerCase();
            return this.defectMapVi[k] || this.defectMapVi[k.replace(/-/g, '_')] || code;
        },

        playDefectBeep() {
            if (!this.soundEnabled) return;
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;
                const ctx = new AudioCtx();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(880, ctx.currentTime);
                gain.gain.setValueAtTime(0.14, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.22);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.22);
            } catch (e) {}
        },

        toggleAutoScan() {
            this.autoScan = !this.autoScan;
            this.syncAutoTimer();
        },

        syncAutoTimer() {
            if (this.autoTimer) {
                clearInterval(this.autoTimer);
                this.autoTimer = null;
            }
            if (this.autoScan && this.cameraActive) {
                this.autoTimer = setInterval(() => {
                    if (!this.scanning && this.cameraActive && !this.frozen && this.hasFrameChanged()) {
                        this.captureAndInspect();
                    }
                }, Number(this.autoIntervalSec) * 1000);
            }
        },

        hasFrameChanged() {
            const video = this.$refs.video;
            if (!video || !video.videoWidth) return true;
            if (!this._motionCanvas) {
                this._motionCanvas = document.createElement('canvas');
                this._motionCanvas.width = 64;
                this._motionCanvas.height = 48;
                this._motionCtx = this._motionCanvas.getContext('2d', { willReadFrequently: true });
                this._prevFrameData = null;
            }
            this._motionCtx.drawImage(video, 0, 0, 64, 48);
            const cur = this._motionCtx.getImageData(0, 0, 64, 48).data;
            if (!this._prevFrameData) {
                this._prevFrameData = new Uint8ClampedArray(cur);
                return true;
            }
            let diff = 0;
            for (let i = 0; i < cur.length; i += 4) {
                diff += Math.abs(cur[i] - this._prevFrameData[i]);
            }
            const meanDiff = diff / (64 * 48);
            this._prevFrameData.set(cur);
            return meanDiff >= 4.0;
        },

        async startCamera() {
            this.errorMsg = '';
            try {
                if (this.stream) {
                    this.stopCamera();
                }
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    throw new Error('Trình duyệt không hỗ trợ Camera hoặc chưa chạy trên localhost/HTTPS.');
                }

                // Thử lần lượt 3 mức ràng buộc (tránh lỗi Requested device not found trên máy tính Windows)
                const attempts = [];
                if (this.selectedDeviceId) {
                    attempts.push({ video: { deviceId: { exact: this.selectedDeviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
                }
                attempts.push({ video: { width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
                attempts.push({ video: true, audio: false });

                let acquired = null;
                let lastErr = null;
                for (const c of attempts) {
                    try {
                        acquired = await navigator.mediaDevices.getUserMedia(c);
                        break;
                    } catch (err) {
                        lastErr = err;
                    }
                }
                if (!acquired) throw lastErr || new Error('NotFoundError');

                this.stream = acquired;
                this.isSimulated = false;
                this.$refs.video.srcObject = this.stream;
                await this.$refs.video.play().catch(() => {});
                this.cameraActive = true;
                this.frozen = false;

                const allDevs = await navigator.mediaDevices.enumerateDevices();
                this.devices = allDevs.filter(d => d.kind === 'videoinput');
                if (!this.selectedDeviceId && this.devices.length) {
                    this.selectedDeviceId = this.devices[0].deviceId;
                }
                this.syncAutoTimer();
            } catch (e) {
                const name = e && e.name ? e.name : '';
                if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || /not found/i.test(e.message || '')) {
                    await this.startSimulatedCamera(true);
                    return;
                } else if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
                    this.errorMsg = 'Trình duyệt đang chặn quyền Camera. Vui lòng bấm biểu tượng ổ khóa trên thanh địa chỉ và chọn "Cho phép Camera".';
                } else if (name === 'NotReadableError') {
                    this.errorMsg = 'Webcam đang bị ứng dụng khác (Zoom/Meet/Camera Windows) chiếm dụng. Hãy tắt ứng dụng kia hoặc dùng Camera Giả Lập.';
                } else {
                    this.errorMsg = 'Không thể truy cập Camera: ' + (e.message || 'Vui lòng kiểm tra thiết bị.');
                }
            }
        },

        async startSimulatedCamera(autoFallback = false) {
            this.errorMsg = '';
            this.infoMsg = autoFallback
                ? 'Máy tính hiện không gắn Webcam vật lý — Hệ thống đã tự động bật Camera Giả Lập Băng Chuyền (ảnh bề mặt thép thật) để bạn test & demo Realtime ngay!'
                : 'Đang chạy chế độ Camera Giả Lập Băng Chuyền (ảnh mẫu thật từ dataset). Bấm "Bật Live AI (BBox)" để xem AI khoanh vùng lỗi trực tiếp!';
            if (this.stream) this.stopCamera();

            this.isSimulated = true;
            this.cameraActive = true;
            this.frozen = false;

            await this.$nextTick();
            const simCanvas = this.$refs.simView;
            if (!simCanvas) return;
            simCanvas.width = 640;
            simCanvas.height = 480;
            const sctx = simCanvas.getContext('2d');
            this._simCanvas = simCanvas;

            // Tải ảnh bề mặt thật cùng domain (giữ session cookie đăng nhập, không đặt crossOrigin)
            if (this._simImages.length === 0 && this.demoSampleUrls.length > 0) {
                const loaded = await Promise.all(this.demoSampleUrls.map(url => new Promise(resolve => {
                    const im = new Image();
                    im.onload = () => resolve(im);
                    im.onerror = () => resolve(null);
                    im.src = url;
                })));
                this._simImages = loaded.filter(Boolean);
            }

            let tick = 0;
            const drawSimFrame = () => {
                if (!this.cameraActive || !this.isSimulated || this.frozen) return;
                tick++;
                sctx.fillStyle = '#0f172a';
                sctx.fillRect(0, 0, 640, 480);

                if (this._simImages.length > 0) {
                    // Mỗi mẫu bề mặt giữ ~4.5 giây để AI khoanh vùng lỗi rõ ràng trực tiếp trên khung hình
                    const idx = Math.floor(tick / 70) % this._simImages.length;
                    const img = this._simImages[idx];
                    // Vẽ tràn khung sạch (không viền đen, không chữ đè) để YOLO nhận diện chính xác 100%
                    sctx.drawImage(img, 0, 0, 640, 480);
                } else {
                    sctx.fillStyle = '#334155';
                    sctx.fillRect(0, 0, 640, 480);
                    sctx.strokeStyle = '#94a3b8';
                    sctx.lineWidth = 3;
                    sctx.beginPath();
                    sctx.moveTo(120 + (tick % 80), 140);
                    sctx.lineTo(420 + (tick % 80), 310);
                    sctx.stroke();
                }
            };

            drawSimFrame();
            this._simTimer = setInterval(drawSimFrame, 66);
            this.syncAutoTimer();
        },

        async startVideoFileCamera(event) {
            const file = event && event.target && event.target.files ? event.target.files[0] : null;
            if (!file) return;
            this.errorMsg = '';
            if (this.cameraActive) this.stopCamera();
            this.isSimulated = false;
            this.cameraActive = true;
            this.frozen = false;
            this.infoMsg = 'Đang phát video "' + file.name + '" làm nguồn Camera Realtime. Bấm "Bật Live AI (BBox)" để nhận diện trực tiếp!';
            await this.$nextTick();
            const video = this.$refs.video;
            if (this._videoObjUrl) URL.revokeObjectURL(this._videoObjUrl);
            this._videoObjUrl = URL.createObjectURL(file);
            video.srcObject = null;
            video.src = this._videoObjUrl;
            video.loop = true;
            video.muted = true;
            await video.play().catch(() => {});
            this.syncAutoTimer();
        },

        connectWebSocket() {
            if (!wsUrl || typeof WebSocket === 'undefined') return;
            this.closeWebSocket();
            try {
                const sock = new WebSocket(wsUrl);
                sock.onopen = () => {
                    this.wsConnected = true;
                    if (this.liveDetect) this.scheduleNextLiveFrame(0);
                };
                sock.onmessage = (ev) => {
                    this.liveBusy = false;
                    try {
                        const data = JSON.parse(ev.data);
                        this.applyLiveResult(data);
                    } catch (e) {}
                    if (this.liveDetect) this.scheduleNextLiveFrame(Number(this.liveDelayMs));
                };
                sock.onerror = () => {
                    this.wsConnected = false;
                    this.liveBusy = false;
                };
                sock.onclose = () => {
                    this.wsConnected = false;
                    this.liveBusy = false;
                };
                this.ws = sock;
            } catch (e) {
                this.wsConnected = false;
            }
        },

        closeWebSocket() {
            if (this.ws) {
                try { this.ws.close(); } catch (e) {}
                this.ws = null;
            }
            this.wsConnected = false;
        },

        toggleLiveDetect() {
            this.liveDetect = !this.liveDetect;
            if (this.liveLoopTimer) {
                clearTimeout(this.liveLoopTimer);
                this.liveLoopTimer = null;
            }
            if (this.liveDetect && this.cameraActive) {
                this._fpsCount = 0;
                this._fpsLastTs = performance.now();
                this.connectWebSocket();
                this.scheduleNextLiveFrame(200);
            } else {
                this.closeWebSocket();
                const ov = this.$refs.overlay;
                if (ov) ov.getContext('2d').clearRect(0, 0, ov.width, ov.height);
                this.liveStatus = '';
                this.liveFps = 0;
            }
        },

        scheduleNextLiveFrame(delayMs) {
            if (this.liveLoopTimer) clearTimeout(this.liveLoopTimer);
            if (!this.liveDetect || !this.cameraActive) return;
            this.liveLoopTimer = setTimeout(() => this.runLiveFrame(), Math.max(0, delayMs || 0));
        },

        getRoiRect(w, h) {
            if (!this.roiEnabled) return null;
            return {
                x1: Math.round(w * 0.15),
                y1: Math.round(h * 0.15),
                x2: Math.round(w * 0.85),
                y2: Math.round(h * 0.85)
            };
        },

        async runLiveFrame() {
            if (!this.cameraActive || !this.liveDetect || this.liveBusy || this.frozen) {
                if (this.liveDetect && this.cameraActive) this.scheduleNextLiveFrame(200);
                return;
            }
            this.liveBusy = true;
            try {
                const src = this.isSimulated ? this.$refs.simView : this.$refs.video;
                const canvas = this.$refs.canvas;
                const overlay = this.$refs.overlay;
                const w = (this.isSimulated ? src.width : src.videoWidth) || 640;
                const h = (this.isSimulated ? src.height : src.videoHeight) || 480;
                canvas.width = w;
                canvas.height = h;
                if (overlay.width !== w || overlay.height !== h) {
                    overlay.width = w;
                    overlay.height = h;
                }
                canvas.getContext('2d').drawImage(src, 0, 0, w, h);

                // Kênh ưu tiên 1: WebSocket trực tiếp tới FastAPI (bỏ qua PHP, siêu nhanh)
                if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                    const dataUrl = canvas.toDataURL('image/jpeg', 0.72);
                    this.ws.send(JSON.stringify({
                        image_base64: dataUrl,
                        confidence_threshold: Number(this.threshold),
                        enhance_contrast: Boolean(this.enhanceContrast),
                        roi: this.getRoiRect(w, h)
                    }));
                    return; // onmessage sẽ mở khóa liveBusy & lên lịch frame tiếp
                }

                // Kênh dự phòng 2: HTTP Fallback qua PHP api_camera_live
                const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', 0.75));
                if (!blob) {
                    this.liveBusy = false;
                    this.scheduleNextLiveFrame(300);
                    return;
                }
                const fd = new FormData();
                fd.append('csrf_token', csrfToken);
                fd.append('confidence_threshold', this.threshold);
                if (this.enhanceContrast) fd.append('enhance_contrast', '1');
                fd.append('surface_image', blob, 'live.jpg');

                const res = await fetch('index.php?page=api_camera_live', { method: 'POST', body: fd });
                const data = await res.json();
                this.applyLiveResult(data);
                this.liveBusy = false;
                this.scheduleNextLiveFrame(Math.max(250, Number(this.liveDelayMs)));
            } catch (e) {
                this.liveBusy = false;
                this.scheduleNextLiveFrame(500);
            }
        },

        applyLiveResult(data) {
            if (!data || !data.success) return;
            this.liveStatus = data.status;
            this.liveDefects = data.defect_count || 0;
            this.liveMs = data.processing_time_ms ?? null;
            this.liveLighting = data.lighting_status || '';
            this.liveBlurry = Boolean(data.is_blurry);

            // Tính FPS thực tế
            this._fpsCount++;
            const now = performance.now();
            if (now - this._fpsLastTs >= 1000) {
                this.liveFps = Math.round((this._fpsCount * 1000) / (now - this._fpsLastTs) * 10) / 10;
                this._fpsCount = 0;
                this._fpsLastTs = now;
            }

            const overlay = this.$refs.overlay;
            if (!overlay) return;
            const w = overlay.width, h = overlay.height;
            const octx = overlay.getContext('2d');
            octx.clearRect(0, 0, w, h);

            // Vẽ khung vùng băng chuyền ROI nếu bật
            const roi = this.getRoiRect(w, h);
            if (roi) {
                octx.save();
                octx.strokeStyle = '#06b6d4';
                octx.lineWidth = 2;
                octx.setLineDash([8, 6]);
                octx.strokeRect(roi.x1, roi.y1, roi.x2 - roi.x1, roi.y2 - roi.y1);
                octx.setLineDash([]);
                octx.fillStyle = 'rgba(6, 182, 212, 0.85)';
                octx.fillRect(roi.x1, Math.max(0, roi.y1 - 20), 132, 20);
                octx.fillStyle = '#0f172a';
                octx.font = 'bold 11px sans-serif';
                octx.fillText('VÙNG BĂNG CHUYỀN (ROI)', roi.x1 + 5, Math.max(13, roi.y1 - 6));
                octx.restore();
            }

            octx.lineWidth = 3;
            octx.font = 'bold 14px "Fira Code", monospace';
            for (const d of (data.defects || [])) {
                const b = d.box || {};
                const x1 = b.x1 || 0, y1 = b.y1 || 0, x2 = b.x2 || 0, y2 = b.y2 || 0;
                octx.strokeStyle = '#ef4444';
                octx.strokeRect(x1, y1, x2 - x1, y2 - y1);
                const viName = d.defect_type_vi || this.translateDefect(d.defect_type);
                const label = `${viName} ${Math.round((d.confidence || 0) * 100)}%`;
                const tw = octx.measureText(label).width + 10;
                octx.fillStyle = '#ef4444';
                octx.fillRect(x1, Math.max(0, y1 - 22), tw, 22);
                octx.fillStyle = '#ffffff';
                octx.fillText(label, x1 + 5, Math.max(15, y1 - 6));
            }

            // Tự động chụp & lưu vào CSDL khi phát hiện lỗi (chống trùng lặp 3 giây)
            if (this.autoSaveOnDefect && data.status === 'DEFECT' && !this.scanning) {
                const ts = Date.now();
                if (ts - this._lastAutoSaveTs >= 3000) {
                    this._lastAutoSaveTs = ts;
                    this.captureAndInspect();
                }
            }
        },

        stopCamera() {
            this.autoScan = false;
            this.liveDetect = false;
            this.frozen = false;
            this.isSimulated = false;
            if (this._simTimer) { clearInterval(this._simTimer); this._simTimer = null; }
            if (this.liveLoopTimer) { clearTimeout(this.liveLoopTimer); this.liveLoopTimer = null; }
            this.closeWebSocket();
            this.syncAutoTimer();
            if (this.stream) {
                this.stream.getTracks().forEach(t => t.stop());
                this.stream = null;
            }
            this.cameraActive = false;
        },

        async captureAndInspect() {
            if (!this.cameraActive || this.scanning) return;
            this.errorMsg = '';
            this.scanning = true;

            try {
                const src = this.isSimulated ? this.$refs.simView : this.$refs.video;
                const canvas = this.$refs.canvas;
                canvas.width = (this.isSimulated ? src.width : src.videoWidth) || 640;
                canvas.height = (this.isSimulated ? src.height : src.videoHeight) || 480;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(src, 0, 0, canvas.width, canvas.height);

                const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.92));
                if (!blob) throw new Error('Không thể chụp khung hình từ Camera.');

                const fd = new FormData();
                fd.append('csrf_token', csrfToken);
                fd.append('product_code', this.productCode);
                fd.append('batch_no', this.batchNo);
                fd.append('confidence_threshold', this.threshold);
                if (this.enhanceContrast) fd.append('enhance_contrast', '1');
                fd.append('surface_image', blob, 'camera_capture.jpg');

                const res = await fetch('index.php?page=api_camera_scan', { method: 'POST', body: fd });
                const data = await res.json();

                if (!res.ok || !data.success) {
                    throw new Error(data.error || 'Lỗi khi gửi ảnh từ camera.');
                }

                this.result = data;
                this.sessionTotal++;
                if (data.status === 'DEFECT') {
                    this.sessionDefect++;
                    this.playDefectBeep();
                } else if (data.status === 'OK') {
                    this.sessionOk++;
                }

                this.recentCaptures.unshift({
                    id: data.inspection_id,
                    code: data.product_code,
                    status: data.status,
                    defects: data.defect_count,
                    thumb: data.result_image || data.original_image
                });
                if (this.recentCaptures.length > 6) {
                    this.recentCaptures.pop();
                }
                this.productCode = 'CAM-' + new Date().toISOString().slice(11,19).replace(/:/g, '');
            } catch (e) {
                this.errorMsg = e.message;
                this.autoScan = false;
                this.syncAutoTimer();
            } finally {
                this.scanning = false;
            }
        }
    };
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
