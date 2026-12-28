<?php
$pageTitle = 'Trạm Kiểm Định Đa Ảnh & Gói Nén Lô';
ob_start();
$activeBatches = $activeBatches ?? [];
$allBatches = $allBatches ?? [];
$shiftsList = $shiftsList ?? [];
$defaultShiftId = '';
foreach ($shiftsList as $shItem) {
    if (($shItem['station_status'] ?? '') === 'STATION_READY') {
        $defaultShiftId = (string)$shItem['id'];
        break;
    }
}
$batchResults = $batchResults ?? [];
$prefillBatchNo = $prefillBatchNo ?? '';
$csrfTokenValue = \App\Services\SecurityHelper::getCsrfToken();
$suggestedNewBatch = 'BATCH-' . date('Ymd-Hi');
?>

<div x-data="multiImageStation()" class="pb-4">
    <div class="page-header">
        <div>
            <div class="page-eyebrow">
                <i class="bi bi-images"></i>
                <span>Xử lý đa ảnh công nghiệp &amp; Gắn lô tự động</span>
            </div>
            <h1 class="page-title">Trạm Kiểm Định Đa Ảnh (Multi-Image &amp; ZIP Queue)</h1>
            <p class="page-subtitle">Kéo-thả 10 – 200+ ảnh, chọn cả thư mục hoặc tải gói <code>.ZIP</code>; tự động khởi tạo &amp; đặt tên Lô sản xuất ngay khi quét</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php?page=batches" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-boxes"></i><span>Quản lý Lô sản xuất</span>
            </a>
            <a href="index.php?page=inspection" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-arrow-left"></i><span>Lịch sử kiểm định</span>
            </a>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    <?php endif; ?>

    <!-- Kết quả tải từ gói nén ZIP (Server-side fallback) -->
    <?php if (!empty($batchResults)): ?>
        <div class="qc-card mb-4 overflow-hidden" style="border-top: 3px solid var(--qc-ok);">
            <div class="qc-card-header flex-wrap gap-2">
                <h2 class="qc-card-title">
                    <i class="bi bi-file-earmark-zip text-success"></i>
                    <span>Kết quả giải nén &amp; kiểm định gói ảnh (<?= count($batchResults) ?> tệp)</span>
                </h2>
                <div class="d-flex gap-2">
                    <?php if ($prefillBatchNo !== ''): ?>
                        <a href="index.php?page=batch_detail&batch_no=<?= urlencode($prefillBatchNo) ?>" class="btn btn-sm btn-primary fw-semibold">
                            <i class="bi bi-bar-chart-steps me-1"></i>Mở Lô <?= htmlspecialchars($prefillBatchNo, ENT_QUOTES, 'UTF-8') ?>
                        </a>
                    <?php endif; ?>
                    <a href="index.php?page=inspection" class="btn btn-sm btn-outline-secondary">Danh sách tổng</a>
                </div>
            </div>
            <div class="row g-3 p-3">
                <?php foreach ($batchResults as $r): ?>
                    <div class="col-sm-6 col-md-4 col-lg-3">
                        <div class="qc-card h-100 p-2">
                            <?php $imgThumb = !empty($r['result_image']) ? $r['result_image'] : ($r['original_image'] ?? null); ?>
                            <?php if ($imgThumb): ?>
                                <img src="<?= htmlspecialchars((string)$imgThumb, ENT_QUOTES, 'UTF-8') ?>" class="img-fluid rounded mb-2" style="height: 140px; width: 100%; object-fit: cover;" alt="Thumb">
                            <?php endif; ?>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="font-mono fw-bold small text-truncate"><?= htmlspecialchars((string)($r['product_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="status-pill <?= ($r['status'] ?? '') === 'OK' ? 'status-ok' : 'status-defect' ?> font-mono"><?= htmlspecialchars((string)($r['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="small text-muted text-truncate mb-1"><?= htmlspecialchars((string)($r['note'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            <?php if (!empty($r['id'])): ?>
                                <a href="index.php?page=inspection_detail&id=<?= (int)$r['id'] ?>" class="btn btn-outline-primary btn-sm w-100 py-0">Xem chi tiết</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Mode Switcher -->
    <div class="qc-filter-pills mb-3">
        <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="mode === 'queue' ? 'active bg-body' : ''" @click="mode = 'queue'">
            <i class="bi bi-collection-play-fill me-1"></i> Hàng đợi Đa ảnh / Thư mục (1 – 200+ ảnh, Realtime)
        </button>
        <button type="button" class="qc-filter-pill border-0 bg-transparent" :class="mode === 'zip' ? 'active bg-body' : ''" @click="mode = 'zip'">
            <i class="bi bi-file-earmark-zip-fill me-1"></i> Tải gói nén .ZIP ( tối đa 50 ảnh / gói )
        </button>
    </div>

    <!-- Cấu hình Lô & Tham số AI chung -->
    <div class="qc-card mb-4">
        <div class="qc-card-header flex-wrap gap-2">
            <h2 class="qc-card-title">
                <i class="bi bi-sliders text-primary"></i>
                <span>1. Chọn Lô sản xuất (hoặc Đặt tên Lô mới) &amp; Cấu hình AI</span>
            </h2>
            <button type="button" class="btn btn-outline-primary btn-sm" @click="generateNewBatch()">
                <i class="bi bi-magic me-1"></i>Sinh mã Lô mới tự động
            </button>
        </div>
        <div class="qc-card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Mã Lô sản xuất</label>
                    <input type="text" class="form-control font-mono" x-model="batchNo" list="allBatchSuggestions" placeholder="VD: <?= htmlspecialchars($suggestedNewBatch, ENT_QUOTES, 'UTF-8') ?>">
                    <datalist id="allBatchSuggestions">
                        <?php foreach ($allBatches as $ab): ?>
                            <option value="<?= htmlspecialchars((string)$ab['batch_no'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars((string)($ab['batch_name'] ?: $ab['material_type']), ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </datalist>
                    <div class="form-text small">Nhập mã mới hệ thống sẽ <strong>tự tạo Lô</strong>.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label d-flex justify-content-between">
                        <span>Ca làm việc &amp; Dây chuyền</span>
                        <a href="index.php?page=shifts" class="small text-decoration-none">Mở/Kiểm chuẩn Ca &rarr;</a>
                    </label>
                    <select class="form-select" x-model="shiftSessionId">
                        <option value="">-- Tự động theo phiên ca mới nhất --</option>
                        <?php foreach ($shiftsList as $sh): ?>
                            <?php $shSt = (string)($sh['station_status'] ?? ''); ?>
                            <option value="<?= (int)$sh['id'] ?>">
                                <?= htmlspecialchars((string)$sh['shift_date'] . ' · ' . $sh['shift_code'] . ' · ' . $sh['production_line'] . ' [' . \App\Services\DefectTranslator::statusVi($shSt) . ']', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text small">Chọn ca có trạng thái <strong>Trạm sẵn sàng</strong> để quét.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tên hiển thị của Lô (dễ nhận biết)</label>
                    <input type="text" class="form-control" x-model="batchName" placeholder="VD: Lô Thép Cuộn Khách Nhật Ca Sáng">
                    <div class="form-text small">Có thể đổi tên bất kỳ lúc nào ở Quản lý Lô.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Loại vật liệu / Dòng SP</label>
                    <input type="text" class="form-control" x-model="materialType" placeholder="Thép tấm cán nguội SS400">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Tiền tố Mã SP</label>
                    <input type="text" class="form-control font-mono" x-model="codePrefix">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Ngưỡng tin cậy AI</label>
                    <input type="number" step="0.05" min="0.05" max="0.99" class="form-control font-mono" x-model="threshold">
                </div>
                <div class="col-md-3" x-show="mode === 'queue'">
                    <label class="form-label">Số luồng quét song song</label>
                    <select class="form-select font-mono" x-model="concurrency">
                        <option value="1">1 luồng (Tuần tự ổn định)</option>
                        <option value="2">2 luồng song song (Nhanh)</option>
                        <option value="3">3 luồng song song (Tối đa)</option>
                    </select>
                </div>
                <div class="col-md-6 d-flex flex-wrap align-items-center gap-4 pt-md-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="q_clahe" x-model="enhanceContrast">
                        <label class="form-check-label fw-semibold" for="q_clahe">Tăng tương phản (CLAHE)</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="q_sahi" x-model="tiledInference">
                        <label class="form-check-label fw-semibold" for="q_sahi">Quét siêu chi tiết (SAHI)</label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODE 1: Async Multi-Image & Folder Queue -->
    <div x-show="mode === 'queue'">
        <div class="qc-card mb-4">
            <div class="qc-card-body">
                <div class="p-4 rounded-3 text-center border border-2"
                     style="border-style: dashed !important; background: var(--qc-surface-subtle);"
                     @dragover.prevent="dragging = true"
                     @dragleave.prevent="dragging = false"
                     @drop.prevent="onDrop($event)"
                     :class="dragging ? 'border-primary' : ''">
                    <i class="bi bi-cloud-arrow-up-fill fs-1 text-primary"></i>
                    <h3 class="h6 fw-bold mt-2 mb-1">Kéo &amp; thả nhiều ảnh bề mặt vào đây (10, 50, 100+ ảnh)</h3>
                    <p class="small text-muted mb-3">Hỗ trợ JPG, PNG, BMP · Tự động chống trùng mã băm SHA-256 &amp; đánh giá tiêu chuẩn QMS theo từng ảnh</p>
                    <div class="d-flex justify-content-center flex-wrap gap-2">
                        <label class="btn btn-outline-primary btn-sm fw-semibold mb-0">
                            <i class="bi bi-images me-1"></i>Chọn nhiều tệp ảnh
                            <input type="file" class="d-none" accept=".jpg,.jpeg,.png,.bmp" multiple @change="addFiles($event.target.files)">
                        </label>
                        <label class="btn btn-outline-secondary btn-sm fw-semibold mb-0">
                            <i class="bi bi-folder2-open me-1"></i>Chọn cả Thư mục ảnh
                            <input type="file" class="d-none" webkitdirectory directory multiple @change="addFiles($event.target.files)">
                        </label>
                        <button type="button" class="btn btn-outline-danger btn-sm" x-show="queue.length > 0 && !running" @click="clearQueue()">
                            <i class="bi bi-trash3 me-1"></i>Xóa danh sách chọn
                        </button>
                    </div>
                </div>

                <!-- Thanh điều khiển & Tiến độ Realtime -->
                <div class="mt-3" x-show="queue.length > 0" x-cloak>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div class="d-flex flex-wrap align-items-center gap-2 small font-mono">
                            <span class="status-pill status-accent" x-text="'Tổng: ' + queue.length + ' ảnh'"></span>
                            <span class="status-pill status-ok" x-text="'Đạt: ' + okCount"></span>
                            <span class="status-pill status-defect" x-text="'Lỗi: ' + defectCount"></span>
                            <span class="status-pill status-pending" x-show="dupCount > 0" x-text="'Trùng SHA-256: ' + dupCount"></span>
                            <span class="text-muted" x-show="doneCount > 0" x-text="'Tỷ lệ lỗi: ' + ((defectCount / doneCount) * 100).toFixed(1) + '%'"></span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" x-show="!running && doneCount < queue.length" @click="startQueue()">
                                <i class="bi bi-play-fill me-1"></i><span x-text="doneCount > 0 ? 'Tiếp tục quét' : ('Bắt đầu quét ' + queue.length + ' ảnh')"></span>
                            </button>
                            <button type="button" class="btn btn-warning btn-sm px-3 fw-semibold" x-show="running" @click="pauseQueue()">
                                <i class="bi bi-pause-fill me-1"></i>Tạm dừng
                            </button>
                            <a :href="'index.php?page=batch_detail&batch_no=' + encodeURIComponent(batchNo)"
                               class="btn btn-success btn-sm px-3 fw-semibold"
                               x-show="batchNo.trim() !== '' && doneCount > 0">
                                <i class="bi bi-boxes me-1"></i>Mở QMS Lô <span class="font-mono" x-text="batchNo"></span>
                            </a>
                        </div>
                    </div>

                    <div class="progress mb-2" style="height: 10px;">
                        <div class="progress-bar progress-bar-striped"
                             :class="running ? 'progress-bar-animated bg-primary' : 'bg-success'"
                             :style="'width: ' + Math.round((doneCount / Math.max(1, queue.length)) * 100) + '%'"></div>
                    </div>
                    <div class="small text-muted font-mono" x-text="'Tiến độ: ' + doneCount + ' / ' + queue.length + ' (' + Math.round((doneCount / Math.max(1, queue.length)) * 100) + '%)'"></div>
                </div>
            </div>
        </div>

        <!-- Kết quả trực quan (Grid Lưới Ảnh AI / Table Bảng chi tiết) -->
        <div class="qc-card" x-show="queue.length > 0" x-cloak>
            <div class="qc-card-header flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h2 class="qc-card-title mb-0"><i class="bi bi-grid-fill text-primary"></i><span>Kết quả nhận diện theo từng ảnh</span></h2>
                    <div class="qc-filter-pills ms-2">
                        <button type="button" class="qc-filter-pill border-0 bg-transparent py-1" :class="resultFilter === 'ALL' ? 'active bg-body' : ''" @click="resultFilter = 'ALL'">Tất cả</button>
                        <button type="button" class="qc-filter-pill border-0 bg-transparent py-1" :class="resultFilter === 'DEFECT' ? 'active bg-body' : ''" @click="resultFilter = 'DEFECT'">Chỉ Lỗi</button>
                        <button type="button" class="qc-filter-pill border-0 bg-transparent py-1" :class="resultFilter === 'OK' ? 'active bg-body' : ''" @click="resultFilter = 'OK'">Đạt (OK)</button>
                    </div>
                </div>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn" :class="viewLayout === 'grid' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewLayout = 'grid'"><i class="bi bi-grid-3x2-gap"></i> Lưới ảnh</button>
                    <button type="button" class="btn" :class="viewLayout === 'table' ? 'btn-primary' : 'btn-outline-secondary'" @click="viewLayout = 'table'"><i class="bi bi-table"></i> Bảng</button>
                </div>
            </div>

            <!-- Grid Layout -->
            <div class="qc-card-body" x-show="viewLayout === 'grid'">
                <div class="row g-3">
                    <template x-for="item in filteredQueue()" :key="item.uid">
                        <div class="col-sm-6 col-md-4 col-lg-3">
                            <div class="qc-card h-100 p-2 d-flex flex-column justify-content-between"
                                 :style="item.status === 'DEFECT' ? 'border-color: rgba(220,38,38,0.45);' : ''">
                                <div>
                                    <div class="rounded overflow-hidden mb-2 d-flex align-items-center justify-content-center" style="height: 150px; background: #0f172a;">
                                        <img :src="item.resultImage || item.previewUrl" style="max-height: 150px; width: 100%; object-fit: cover;" alt="Preview">
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                                        <span class="font-mono fw-bold small text-truncate" x-text="item.productCode || item.name"></span>
                                        <span class="status-pill font-mono"
                                              :class="item.status === 'OK' ? 'status-ok' : (item.status === 'DEFECT' ? 'status-defect' : 'status-pending')"
                                              x-text="item.state === 'scanning' ? 'ĐANG QUÉT...' : (item.status || 'CHỜ')"></span>
                                    </div>
                                    <div class="small text-muted text-truncate" :title="item.note" x-text="item.note || (item.kb + ' KB')"></div>
                                    <template x-if="item.duplicateOf">
                                        <div class="badge bg-warning text-dark font-mono mt-1" x-text="'Trùng SHA-256: ' + item.duplicateOf"></div>
                                    </template>
                                </div>
                                <div class="mt-2 pt-1 border-top d-flex justify-content-between align-items-center small">
                                    <span class="font-mono text-muted" style="font-size:0.72rem;" x-text="item.latencyMs ? (item.latencyMs + ' ms') : ''"></span>
                                    <template x-if="item.inspectionId">
                                        <a :href="'index.php?page=inspection_detail&id=' + item.inspectionId" target="_blank" class="btn btn-outline-primary btn-sm py-0 px-2">Chi tiết &nearr;</a>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Table Layout -->
            <div class="table-responsive" x-show="viewLayout === 'table'" x-cloak>
                <table class="table table-sm table-modern mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Tên tệp</th>
                            <th>Mã SP</th>
                            <th>Trạng thái</th>
                            <th>Phán quyết QMS</th>
                            <th>Chi tiết lỗi</th>
                            <th class="text-end">Hồ sơ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(item, idx) in filteredQueue()" :key="item.uid">
                            <tr>
                                <td class="font-mono small" x-text="idx + 1"></td>
                                <td class="font-mono small" x-text="item.name"></td>
                                <td class="font-mono fw-semibold small" x-text="item.productCode || '—'"></td>
                                <td>
                                    <span class="status-pill font-mono"
                                          :class="item.status === 'OK' ? 'status-ok' : (item.status === 'DEFECT' ? 'status-defect' : 'status-pending')"
                                          x-text="item.state === 'scanning' ? 'ĐANG QUÉT' : (item.status || 'CHỜ')"></span>
                                </td>
                                <td class="font-mono small" x-text="item.verdict || '—'"></td>
                                <td class="small text-muted" x-text="item.note"></td>
                                <td class="text-end">
                                    <template x-if="item.inspectionId">
                                        <a :href="'index.php?page=inspection_detail&id=' + item.inspectionId" target="_blank" class="btn btn-outline-primary btn-sm py-0">Mở</a>
                                    </template>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODE 2: Upload .ZIP Archive Form -->
    <div x-show="mode === 'zip'" x-cloak>
        <div class="qc-card">
            <div class="qc-card-header">
                <h2 class="qc-card-title"><i class="bi bi-file-earmark-zip text-primary"></i><span>Tải lên gói nén .ZIP chứa nhiều ảnh sản phẩm</span></h2>
            </div>
            <div class="qc-card-body">
                <form method="POST" action="index.php?page=inspection_batch" enctype="multipart/form-data" @submit="zipUploading = true">
                    <?= \App\Services\SecurityHelper::csrfField() ?>
                    <input type="hidden" name="code_prefix" :value="codePrefix">
                    <input type="hidden" name="batch_no" :value="batchNo">
                    <input type="hidden" name="shift_session_id" :value="shiftSessionId">
                    <input type="hidden" name="batch_name" :value="batchName">
                    <input type="hidden" name="material_type" :value="materialType">
                    <input type="hidden" name="confidence_threshold" :value="threshold">
                    <template x-if="enhanceContrast"><input type="hidden" name="enhance_contrast" value="1"></template>
                    <template x-if="tiledInference"><input type="hidden" name="tiled_inference" value="1"></template>

                    <div class="mb-3">
                        <label class="form-label">Chọn tệp <code>.zip</code> chứa các ảnh JPG/PNG/BMP (tối đa 50 ảnh / 50 MB) *</label>
                        <input type="file" name="zip_archive" class="form-control" accept=".zip" required>
                        <div class="form-text small">Hệ thống tự động kiểm tra chống Zip-Slip/Zip-Bomb, giải nén an toàn (không cần php-zip), lưu mã băm SHA-256 từng ảnh và gắn thẳng vào Lô đã chọn ở mục 1.</div>
                    </div>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold" :disabled="zipUploading">
                        <span x-show="!zipUploading"><i class="bi bi-cloud-upload me-1"></i>Giải nén &amp; Kiểm định toàn bộ gói .ZIP</span>
                        <span x-show="zipUploading" x-cloak><span class="spinner-border spinner-border-sm me-1"></span>Đang giải nén &amp; quét AI toàn bộ gói .ZIP, vui lòng đợi...</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function multiImageStation() {
    return {
        mode: 'queue',
        dragging: false,
        batchNo: <?= json_encode($prefillBatchNo ?: $suggestedNewBatch, JSON_UNESCAPED_UNICODE) ?>,
        shiftSessionId: <?= json_encode($defaultShiftId) ?>,
        batchName: '',
        materialType: 'Thép tấm cán nguội SS400',
        codePrefix: 'STEEL-LOT',
        threshold: <?= json_encode((string)($defaultThreshold ?? '0.45')) ?>,
        concurrency: 2,
        enhanceContrast: false,
        tiledInference: false,
        queue: [],
        running: false,
        paused: false,
        zipUploading: false,
        viewLayout: 'grid',
        resultFilter: 'ALL',
        doneCount: 0,
        okCount: 0,
        defectCount: 0,
        dupCount: 0,

        generateNewBatch() {
            const now = new Date();
            const pad = n => String(n).padStart(2, '0');
            this.batchNo = `BATCH-${now.getFullYear()}${pad(now.getMonth()+1)}${pad(now.getDate())}-${pad(now.getHours())}${pad(now.getMinutes())}${pad(now.getSeconds())}`;
            if (!this.batchName) {
                this.batchName = 'Lô quét đa ảnh ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
            }
        },

        onDrop(e) {
            this.dragging = false;
            if (e.dataTransfer && e.dataTransfer.files) {
                this.addFiles(e.dataTransfer.files);
            }
        },

        addFiles(fileList) {
            const allowed = ['jpg', 'jpeg', 'png', 'bmp'];
            Array.from(fileList || []).forEach(f => {
                const ext = (f.name.split('.').pop() || '').toLowerCase();
                if (!allowed.includes(ext)) return;
                this.queue.push({
                    uid: Math.random().toString(36).slice(2) + Date.now(),
                    file: f,
                    name: f.name,
                    kb: Math.max(1, Math.round(f.size / 1024)),
                    previewUrl: URL.createObjectURL(f),
                    resultImage: null,
                    state: 'queued',
                    status: null,
                    verdict: null,
                    productCode: null,
                    inspectionId: null,
                    latencyMs: null,
                    duplicateOf: null,
                    note: ''
                });
            });
        },

        clearQueue() {
            this.queue.forEach(i => { if (i.previewUrl) URL.revokeObjectURL(i.previewUrl); });
            this.queue = [];
            this.doneCount = 0;
            this.okCount = 0;
            this.defectCount = 0;
            this.dupCount = 0;
        },

        filteredQueue() {
            if (this.resultFilter === 'ALL') return this.queue;
            return this.queue.filter(i => i.status === this.resultFilter);
        },

        pauseQueue() {
            this.paused = true;
            this.running = false;
        },

        async startQueue() {
            if (this.running) return;
            this.running = true;
            this.paused = false;
            const workers = Math.max(1, Math.min(3, Number(this.concurrency) || 2));
            const tasks = [];
            for (let w = 0; w < workers; w++) {
                tasks.push(this.workerLoop());
            }
            await Promise.all(tasks);
            this.running = false;
        },

        async workerLoop() {
            while (!this.paused) {
                const nextIdx = this.queue.findIndex(i => i.state === 'queued');
                if (nextIdx === -1) break;
                const item = this.queue[nextIdx];
                item.state = 'scanning';
                await this.scanSingleItem(item, nextIdx + 1);
            }
        },

        async scanSingleItem(item, seqIndex) {
            try {
                const fd = new FormData();
                fd.append('csrf_token', <?= json_encode($csrfTokenValue) ?>);
                fd.append('surface_image', item.file, item.name);
                fd.append('code_prefix', this.codePrefix);
                fd.append('seq_index', String(seqIndex));
                fd.append('batch_no', this.batchNo);
                if (this.shiftSessionId) fd.append('shift_session_id', this.shiftSessionId);
                fd.append('batch_name', this.batchName);
                fd.append('material_type', this.materialType);
                fd.append('expected_total', String(this.queue.length));
                fd.append('confidence_threshold', String(this.threshold));
                if (this.enhanceContrast) fd.append('enhance_contrast', '1');
                if (this.tiledInference) fd.append('tiled_inference', '1');

                const res = await fetch('index.php?page=api_batch_scan_item', { method: 'POST', body: fd });
                const data = await res.json();
                if (data && data.success) {
                    item.state = 'done';
                    item.status = data.status;
                    item.verdict = data.business_verdict;
                    item.productCode = data.product_code;
                    item.inspectionId = data.id;
                    item.resultImage = data.result_image || data.original_image || item.previewUrl;
                    item.latencyMs = data.processing_time_ms;
                    item.duplicateOf = data.duplicate_of;
                    item.note = data.note;
                    if (data.status === 'OK') this.okCount++;
                    else if (data.status === 'DEFECT') this.defectCount++;
                    if (data.duplicate_of) this.dupCount++;
                } else {
                    item.state = 'error';
                    item.status = 'ERROR';
                    item.note = (data && data.error) ? data.error : 'Lỗi gửi ảnh';
                }
            } catch (err) {
                item.state = 'error';
                item.status = 'ERROR';
                item.note = 'Lỗi kết nối mạng';
            } finally {
                this.doneCount++;
            }
        }
    };
}
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
