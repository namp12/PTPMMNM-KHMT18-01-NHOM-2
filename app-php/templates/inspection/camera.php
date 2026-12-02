<?php
$pageTitle = 'Camera Realtime QC';
ob_start();
$activeBatches = $activeBatches ?? [];
$csrfToken = \App\Services\SecurityHelper::getCsrfToken();
?>

<div x-data="{
        stream: null,
        cameraActive: false,
        scanning: false,
        devices: [],
        selectedDeviceId: '',
        productCode: 'CAM-' + new Date().toISOString().slice(11,19).replace(/:/g, ''),
        batchNo: '',
        threshold: '<?= htmlspecialchars((string)($defaultThreshold ?? '0.45'), ENT_QUOTES, 'UTF-8') ?>',
        enhanceContrast: false,
        errorMsg: '',
        result: null,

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
            } catch (e) {
                this.errorMsg = 'Không thể truy cập Camera: ' + (e.message || 'Vui lòng cấp quyền Camera trên trình duyệt hoặc dùng HTTPS/localhost.');
            }
        },

        stopCamera() {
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
                this.productCode = 'CAM-' + new Date().toISOString().slice(11,19).replace(/:/g, '');
            } catch (e) {
                this.errorMsg = e.message;
            } finally {
                this.scanning = false;
            }
        }
     }"
     @beforeunload.window="stopCamera()">

    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-broadcast"></i>
                <span>Thị giác máy trực tiếp</span>
            </div>
            <h1 class="page-title">Quét Bề Mặt Từ Camera QC</h1>
            <p class="page-subtitle">Chụp khung hình sản phẩm trực tiếp trên băng chuyền và nhận phân tích AI tức thì</p>
        </div>
        <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Danh sách kiểm định</span>
        </a>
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
                        <i class="bi bi-webcam text-primary"></i>
                        <span>Khung hình trực tiếp</span>
                    </h2>
                    <div class="d-flex gap-2 align-items-center">
                        <select class="form-select form-select-sm" style="max-width: 210px;" x-show="devices.length > 1" x-model="selectedDeviceId" @change="startCamera()" x-cloak>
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
                        <canvas x-ref="canvas" class="d-none"></canvas>
                        <div x-show="cameraActive" x-cloak class="camera-reticle"></div>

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
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="camClahe" x-model="enhanceContrast">
                            <label class="form-check-label small fw-semibold" for="camClahe">Tăng tương phản CLAHE</label>
                        </div>
                        <button type="button"
                                class="btn btn-primary px-4 fw-semibold"
                                :disabled="!cameraActive || scanning"
                                @click="captureAndInspect()">
                            <span x-show="!scanning"><i class="bi bi-aperture me-1"></i> Chụp &amp; Kiểm định ngay</span>
                            <span x-show="scanning" x-cloak>
                                <span class="spinner-border spinner-border-sm me-1"></span> Đang phân tích AI...
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="qc-card h-100">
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
                            <div class="small">Chụp một ảnh từ camera để xem kết quả khoanh vùng khuyết tật tại đây.</div>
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

                            <a :href="'index.php?page=inspection_detail&id=' + result.inspection_id" class="btn btn-outline-primary w-100 btn-sm fw-semibold">
                                Mở chi tiết &amp; Sửa nhãn / In phiếu &rarr;
                            </a>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
