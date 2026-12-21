<?php
$pageTitle = 'Camera Realtime QC';
ob_start();
$activeBatches = $activeBatches ?? [];
$csrfToken = \App\Services\SecurityHelper::getCsrfToken();
?>

<div x-data="qcCameraStation('<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars((string)($defaultThreshold ?? '0.45'), ENT_QUOTES, 'UTF-8') ?>')"
     @beforeunload.window="stopCamera()">

    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-broadcast"></i>
                <span>Thị giác máy trực tiếp</span>
            </div>
            <h1 class="page-title">Quét Bề Mặt Từ Camera QC</h1>
            <p class="page-subtitle">Chụp tay hoặc bật Auto-Scan theo chu kỳ trên băng chuyền với cảnh báo âm thanh khi phát hiện lỗi</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button"
                    class="btn btn-sm"
                    :class="soundEnabled ? 'btn-outline-primary' : 'btn-outline-secondary'"
                    @click="soundEnabled = !soundEnabled"
                    :title="soundEnabled ? 'Đang bật âm báo lỗi' : 'Đang tắt âm báo'">
                <i class="bi" :class="soundEnabled ? 'bi-volume-up-fill' : 'bi-volume-mute-fill'"></i>
                <span x-text="soundEnabled ? 'Âm báo: Bật' : 'Âm báo: Tắt'"></span>
            </button>
            <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-arrow-left"></i>
                <span>Danh sách</span>
            </a>
        </div>
    </div>

    <div x-show="errorMsg" x-cloak class="alert alert-danger py-2 small" role="alert">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span x-text="errorMsg"></span>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="qc-card">
                <div class="qc-card-header flex-wrap">
                    <h2 class="qc-card-title">
                        <span class="qc-live-dot" x-show="cameraActive" x-cloak></span>
                        <i class="bi bi-webcam text-primary" x-show="!cameraActive"></i>
                        <span>Khung hình trực tiếp</span>
                        <span class="status-pill status-accent font-mono" x-show="autoScan" x-cloak>AUTO <span x-text="autoIntervalSec + 's'"></span></span>
                    </h2>
                    <div class="d-flex gap-2 align-items-center">
                        <select class="form-select form-select-sm" style="max-width: 200px;" x-show="devices.length > 1" x-model="selectedDeviceId" @change="startCamera()" x-cloak>
                            <template x-for="d in devices" :key="d.deviceId">
                                <option :value="d.deviceId" x-text="d.label || 'Camera'"></option>
                            </template>
                        </select>
                        <button type="button" class="btn btn-sm btn-success" x-show="!cameraActive" @click="startCamera()">
                            <i class="bi bi-play-fill me-1"></i> Bật Camera
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" x-show="cameraActive" @click="stopCamera()" x-cloak>
                            <i class="bi bi-stop-fill me-1"></i> Tắt Camera
                        </button>
                    </div>
                </div>
                <div class="qc-card-body">
                    <div class="camera-viewport mb-3">
                        <video x-ref="video" autoplay playsinline muted x-show="cameraActive"></video>
                        <canvas x-ref="overlay" x-show="cameraActive" x-cloak class="position-absolute top-0 start-0 w-100 h-100" style="object-fit: cover; pointer-events: none;"></canvas>
                        <canvas x-ref="canvas" class="d-none"></canvas>
                        <div x-show="cameraActive && liveDetect" x-cloak class="position-absolute top-0 start-0 m-2 px-2 py-1 rounded font-mono small" style="background: rgba(9,13,22,0.78); color: #fff;">
                            <span x-text="liveStatus || 'LIVE'"></span> · <span x-text="liveDefects"></span> lỗi
                            <span x-show="liveMs !== null"> · <span x-text="liveMs + 'ms'"></span></span>
                        </div>
                        <div x-show="cameraActive" x-cloak class="camera-reticle">
                            <span class="camera-corner tl"></span>
                            <span class="camera-corner tr"></span>
                            <span class="camera-corner bl"></span>
                            <span class="camera-corner br"></span>
                        </div>

                        <div x-show="!cameraActive" class="text-white-50 text-center p-4">
                            <i class="bi bi-camera-video-off fs-1 d-block mb-2"></i>
                            <div class="mb-3 small">Nhấn <strong>Bật Camera</strong> để kết nối webcam hoặc camera trạm QC</div>
                            <button type="button" class="btn btn-primary btn-sm px-4" @click="startCamera()">
                                <i class="bi bi-camera-fill me-1"></i> Kích hoạt Camera ngay
                            </button>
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

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 pt-3 border-top">
                        <div class="d-flex align-items-center gap-3 flex-wrap">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="camClahe" x-model="enhanceContrast">
                                <label class="form-check-label small fw-semibold" for="camClahe">CLAHE</label>
                            </div>
                            <div class="d-inline-flex align-items-center gap-2">
                                <button type="button"
                                        class="btn btn-sm"
                                        :class="liveDetect ? 'btn-danger fw-semibold' : 'btn-outline-danger'"
                                        :disabled="!cameraActive"
                                        @click="toggleLiveDetect()">
                                    <i class="bi bi-bounding-box-circles"></i>
                                    <span x-text="liveDetect ? 'Tắt Live BBox' : 'Live BBox'"></span>
                                </button>
                                <button type="button"
                                        class="btn btn-sm"
                                        :class="autoScan ? 'btn-warning fw-semibold' : 'btn-outline-secondary'"
                                        :disabled="!cameraActive"
                                        @click="toggleAutoScan()">
                                    <i class="bi" :class="autoScan ? 'bi-pause-circle-fill' : 'bi-arrow-repeat'"></i>
                                    <span x-text="autoScan ? 'Dừng Auto-Scan' : 'Auto-Scan'"></span>
                                </button>
                                <select class="form-select form-select-sm font-mono" style="width: 72px;" x-model="autoIntervalSec" @change="syncAutoTimer()">
                                    <option value="2">2s</option>
                                    <option value="3">3s</option>
                                    <option value="5">5s</option>
                                </select>
                            </div>
                        </div>

                        <button type="button"
                                class="btn btn-primary px-4 fw-semibold"
                                :disabled="!cameraActive || scanning"
                                @click="captureAndInspect()">
                            <span x-show="!scanning"><i class="bi bi-aperture me-1"></i> Chụp &amp; Kiểm định</span>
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
                        <span>Kết quả nhận diện tức thì</span>
                    </h2>
                </div>
                <div class="qc-card-body">
                    <template x-if="!result">
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-bounding-box-circles fs-1 d-block mb-2 opacity-50"></i>
                            <div class="small">Chụp một ảnh hoặc bật Auto-Scan để xem kết quả khoanh vùng khuyết tật tại đây.</div>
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
                                      x-text="result.status === 'PENDING' ? 'Chưa chấm' : result.status"></span>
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
                                    <button type="submit" class="btn btn-outline-info btn-sm fw-semibold" title="Chạy test lại mẫu vừa chụp">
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

            <!-- Session Recent Captures Strip -->
            <div class="qc-card" x-show="recentCaptures.length > 0" x-cloak>
                <div class="qc-card-header">
                    <h2 class="qc-card-title">
                        <i class="bi bi-clock-history text-primary"></i>
                        <span>Lịch sử phiên quét</span>
                    </h2>
                    <span class="status-pill status-neutral font-mono" x-text="recentCaptures.length + ' mẫu'"></span>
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
                                  x-text="c.status"></span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>


<script>
function qcCameraStation(csrfToken, defaultThreshold) {
    return {
        stream: null,
        cameraActive: false,
        scanning: false,
        autoScan: false,
        autoIntervalSec: 3,
        autoTimer: null,
        liveDetect: false,
        liveBusy: false,
        liveTimer: null,
        liveStatus: '',
        liveDefects: 0,
        liveMs: null,
        soundEnabled: true,
        devices: [],
        selectedDeviceId: '',
        productCode: 'CAM-' + new Date().toISOString().slice(11,19).replace(/:/g, ''),
        batchNo: '',
        threshold: '<?= htmlspecialchars((string)($defaultThreshold ?? '0.45'), ENT_QUOTES, 'UTF-8') ?>',
        enhanceContrast: false,
        errorMsg: '',
        result: null,
        recentCaptures: [],
        defectMapVi: <?= json_encode(\App\Services\DefectTranslator::getSimpleMap(), JSON_UNESCAPED_UNICODE) ?>,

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
                    if (!this.scanning && this.cameraActive && this.hasFrameChanged()) {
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
                const constraints = {
                    video: this.selectedDeviceId
                        ? { deviceId: { exact: this.selectedDeviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
                        : { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } },
                    audio: false
                };
                this.stream = await navigator.mediaDevices.getUserMedia(constraints);
                this.$refs.video.srcObject = this.stream;
                this.cameraActive = true;

                const allDevs = await navigator.mediaDevices.enumerateDevices();
                this.devices = allDevs.filter(d => d.kind === 'videoinput');
                if (!this.selectedDeviceId && this.devices.length) {
                    this.selectedDeviceId = this.devices[0].deviceId;
                }
                this.syncAutoTimer();
            } catch (e) {
                this.errorMsg = 'Không thể truy cập Camera: ' + (e.message || 'Vui lòng cấp quyền Camera trên trình duyệt hoặc dùng HTTPS/localhost.');
            }
        },

        toggleLiveDetect() {
            this.liveDetect = !this.liveDetect;
            if (this.liveTimer) {
                clearInterval(this.liveTimer);
                this.liveTimer = null;
            }
            if (this.liveDetect && this.cameraActive) {
                this.liveTimer = setInterval(() => this.runLiveFrame(), 650);
            } else {
                const ov = this.$refs.overlay;
                if (ov) ov.getContext('2d').clearRect(0, 0, ov.width, ov.height);
                this.liveStatus = '';
            }
        },

        async runLiveFrame() {
            if (!this.cameraActive || !this.liveDetect || this.liveBusy) return;
            this.liveBusy = true;
            try {
                const video = this.$refs.video;
                const canvas = this.$refs.canvas;
                const overlay = this.$refs.overlay;
                const w = video.videoWidth || 640;
                const h = video.videoHeight || 480;
                canvas.width = w;
                canvas.height = h;
                if (overlay.width !== w || overlay.height !== h) {
                    overlay.width = w;
                    overlay.height = h;
                }
                canvas.getContext('2d').drawImage(video, 0, 0, w, h);
                const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', 0.78));
                if (!blob) return;

                const fd = new FormData();
                fd.append('csrf_token', '<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>');
                fd.append('confidence_threshold', this.threshold);
                if (this.enhanceContrast) fd.append('enhance_contrast', '1');
                fd.append('surface_image', blob, 'live.jpg');

                const res = await fetch('index.php?page=api_camera_live', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) return;

                this.liveStatus = data.status;
                this.liveDefects = data.defect_count;
                this.liveMs = data.processing_time_ms;

                const octx = overlay.getContext('2d');
                octx.clearRect(0, 0, w, h);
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
            } catch (e) {} finally {
                this.liveBusy = false;
            }
        },

        stopCamera() {
            this.autoScan = false;
            this.liveDetect = false;
            if (this.liveTimer) { clearInterval(this.liveTimer); this.liveTimer = null; }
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
                const video = this.$refs.video;
                const canvas = this.$refs.canvas;
                canvas.width = video.videoWidth || 640;
                canvas.height = video.videoHeight || 480;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.92));
                if (!blob) throw new Error('Không thể chụp khung hình từ Camera.');

                const fd = new FormData();
                fd.append('csrf_token', '<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>');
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
                if (data.status === 'DEFECT') {
                    this.playDefectBeep();
                }
                this.recentCaptures.unshift({
                    id: data.inspection_id,
                    code: data.product_code,
                    status: data.status,
                    defects: data.defect_count,
                    thumb: data.result_image || data.original_image
                });
                if (this.recentCaptures.length > 5) {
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