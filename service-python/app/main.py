import hmac
import math
import os
import re
import shutil
import threading
import time
from collections import OrderedDict, deque
import zipfile
import logging
from typing import Optional
from fastapi import FastAPI, UploadFile, File, Form, HTTPException, Header, Depends, Query, WebSocket, WebSocketDisconnect, status
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
from fastapi.exceptions import RequestValidationError

from app.config import config
from app.schemas import InspectResponse, HealthResponse, InspectBase64Request, ImageQualityReport
from app.preprocess import (
    decode_image_bytes,
    decode_base64_image,
    encode_image_to_base64,
    enhance_contrast_clahe,
    normalize_uneven_illumination,
    unsharp_micro_detail,
    generate_saliency_heatmap,
    assess_image_quality,
)
from app.detector import SurfaceDefectDetector

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(name)s: %(message)s")
logger = logging.getLogger("api")

app = FastAPI(
    title=config.APP_NAME,
    version=config.APP_VERSION,
    description="Microservice AI phát hiện và phân loại khuyết tật bề mặt sản phẩm công nghiệp (Đề 23).",
    docs_url="/docs" if config.ENABLE_SWAGGER_DOCS else None,
    redoc_url="/redoc" if config.ENABLE_SWAGGER_DOCS else None,
    openapi_url="/openapi.json" if config.ENABLE_SWAGGER_DOCS else None,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=config.ALLOWED_ORIGINS,
    allow_credentials=False,
    allow_methods=["GET", "POST"],
    allow_headers=["Content-Type", "Accept", "X-API-Key"],
)

_rate_limit_lock = threading.Lock()
_rate_limit_buckets: dict[str, deque] = {}


def _check_ip_rate_limit(client_ip: str, limit_per_min: int) -> bool:
    """Giới hạn tần suất theo IP (Sliding Window 60s) chống ngập lụt yêu cầu suy luận."""
    if limit_per_min <= 0:
        return True
    now = time.monotonic()
    cutoff = now - 60.0
    with _rate_limit_lock:
        if len(_rate_limit_buckets) > 2048:
            stale_ips = [ip for ip, dq in _rate_limit_buckets.items() if not dq or dq[-1] <= cutoff]
            for ip in stale_ips:
                _rate_limit_buckets.pop(ip, None)
        bucket = _rate_limit_buckets.setdefault(client_ip, deque())
        while bucket and bucket[0] <= cutoff:
            bucket.popleft()
        if len(bucket) >= limit_per_min:
            return False
        bucket.append(now)
        return True


@app.middleware("http")
async def add_security_headers(request, call_next):
    path = request.url.path
    if path not in ("/", "/health") and config.RATE_LIMIT_PER_MINUTE > 0:
        client_ip = request.client.host if request.client else "unknown"
        if not _check_ip_rate_limit(client_ip, config.RATE_LIMIT_PER_MINUTE):
            return JSONResponse(
                status_code=status.HTTP_429_TOO_MANY_REQUESTS,
                content={
                    "success": False,
                    "error_code": "RATE_LIMITED",
                    "field": "client",
                    "detail": "Vượt quá giới hạn tần suất gọi API. Vui lòng thử lại sau ít giây.",
                },
                headers={
                    "Retry-After": "60",
                    "X-Content-Type-Options": "nosniff",
                    "X-Frame-Options": "DENY",
                    "Cache-Control": "no-store",
                },
            )

    response = await call_next(request)
    response.headers["X-Content-Type-Options"] = "nosniff"
    response.headers["X-Frame-Options"] = "DENY"
    response.headers["Referrer-Policy"] = "no-referrer"
    response.headers["Cross-Origin-Resource-Policy"] = "same-origin"
    response.headers["Permissions-Policy"] = "camera=(), microphone=(), geolocation=()"
    response.headers["Cache-Control"] = "no-store"
    return response

detector = SurfaceDefectDetector()

_model_cache_lock = threading.Lock()
_SECONDARY_DETECTOR_CACHE: "OrderedDict[str, tuple[float, SurfaceDefectDetector]]" = OrderedDict()
MAX_CACHED_MODELS = 3


def _get_cached_detector(pt_path: str) -> SurfaceDefectDetector:
    """Lấy hoặc nạp mô hình phụ có bộ nhớ đệm LRU theo mtime, tăng tốc Ensemble và A/B Compare gấp ~10 lần."""
    real_pt = os.path.realpath(pt_path)
    if os.path.realpath(detector.model_path) == real_pt:
        return detector

    mtime = os.path.getmtime(real_pt) if os.path.isfile(real_pt) else 0.0
    with _model_cache_lock:
        cached = _SECONDARY_DETECTOR_CACHE.get(real_pt)
        if cached is not None and cached[0] == mtime:
            _SECONDARY_DETECTOR_CACHE.move_to_end(real_pt)
            return cached[1]

    loaded = SurfaceDefectDetector(model_path=real_pt)
    with _model_cache_lock:
        _SECONDARY_DETECTOR_CACHE[real_pt] = (mtime, loaded)
        _SECONDARY_DETECTOR_CACHE.move_to_end(real_pt)
        while len(_SECONDARY_DETECTOR_CACHE) > MAX_CACHED_MODELS:
            _SECONDARY_DETECTOR_CACHE.popitem(last=False)
    return loaded


def _adaptive_preprocess_surface(image, force_clahe: bool = False):
    """Tiền xử lý quang học tự thích ứng: cân bằng trường sáng xiên, khử mờ vi biên và CLAHE thông minh."""
    quality_raw = assess_image_quality(image)
    processed = image
    if quality_raw.get("uneven_illumination"):
        processed = normalize_uneven_illumination(processed)
    if quality_raw.get("is_blurry"):
        processed = unsharp_micro_detail(processed, amount=0.40)

    apply_clahe = bool(force_clahe or quality_raw.get("auto_clahe_recommended"))
    if apply_clahe:
        processed = enhance_contrast_clahe(processed)

    report = ImageQualityReport(
        sharpness_score=quality_raw["sharpness_score"],
        mean_brightness=quality_raw["mean_brightness"],
        contrast_std=quality_raw["contrast_std"],
        is_blurry=quality_raw["is_blurry"],
        lighting_status=quality_raw["lighting_status"],
        clahe_applied=apply_clahe,
        warnings=quality_raw["warnings"],
    )
    return processed, quality_raw, report


def _execute_smart_detection(
    image,
    conf_threshold: Optional[float] = None,
    tiled_inference: bool = False,
    use_tta: bool = False,
    ensemble: bool = False,
):
    """Điều phối suy luận AI thông minh: Ensemble đa mô hình, Hybrid Full+Tiled SAHI, TTA 3 góc nhìn hoặc tự động SAHI cho ảnh > 1280px."""
    h, w = image.shape[:2]
    if ensemble:
        models_root = os.path.realpath(os.path.join(os.path.dirname(os.path.dirname(__file__)), "models"))
        peers = []
        if os.path.isdir(models_root):
            active_real = os.path.realpath(detector.model_path)
            for fn in sorted(os.listdir(models_root)):
                cand = os.path.realpath(os.path.join(models_root, fn))
                if fn.endswith(".pt") and os.path.isfile(cand) and cand != active_real:
                    peers.append(_get_cached_detector(cand))
                    if len(peers) >= 2:
                        break
        if peers:
            defects, annotated = detector.detect_ensemble(image, peers, conf_threshold=conf_threshold)
            return defects, annotated, "ensemble"

    if tiled_inference or (max(h, w) > 1280 and detector.is_real_yolo):
        defects, annotated = detector.detect_tiled(
            image,
            conf_threshold=conf_threshold,
            include_full_frame=True,
        )
        return defects, annotated, "hybrid-sahi"

    if use_tta:
        defects, annotated = detector.detect(image, conf_threshold=conf_threshold, use_tta=True)
        return defects, annotated, "tta"

    defects, annotated = detector.detect(image, conf_threshold=conf_threshold, use_tta=False)
    return defects, annotated, "standard"

RECENT_PREDICTIONS = deque(maxlen=500)
_telemetry_lock = threading.Lock()

AI_STATS = {
    "total_requests": 0,
    "total_defects": 0,
    "total_latency_ms": 0.0,
    "class_counts": {},
}


def _evaluate_severity_and_action(image_shape: tuple, defects: list) -> dict:
    """Tính tỷ lệ diện tích lỗi, phân hạng mức độ nghiêm trọng và khuyến nghị xử lý (PASS / REWORK / SCRAP)."""
    h, w = image_shape[:2]
    total_area = max(1, int(h) * int(w))
    defect_area = sum(
        max(0, min(w, d.box.x2) - max(0, d.box.x1)) * max(0, min(h, d.box.y2) - max(0, d.box.y1))
        for d in defects
    )
    coverage_pct = round(min(100.0, (defect_area / total_area) * 100.0), 2)
    count = len(defects)

    if count == 0:
        grade = "NONE"
        action = "PASS"
    elif coverage_pct >= 15.0 or count >= 4:
        grade = "CRITICAL"
        action = "SCRAP"
    elif coverage_pct >= 5.0 or count >= 2:
        grade = "HIGH"
        action = "SCRAP"
    elif coverage_pct >= 1.5:
        grade = "MEDIUM"
        action = "REWORK"
    else:
        grade = "LOW"
        action = "REWORK"

    return {
        "defect_coverage_pct": coverage_pct,
        "severity_grade": grade,
        "recommended_action": action,
    }


def _binary_entropy(p: float) -> float:
    p_clamped = min(max(float(p), 1e-6), 1.0 - 1e-6)
    return float(-(p_clamped * math.log2(p_clamped) + (1.0 - p_clamped) * math.log2(1.0 - p_clamped)))


def _record_inference_telemetry(product_code: str, defects: list, processing_time_ms: float) -> None:
    """Cập nhật thống kê hiệu năng AI và tính điểm bất định kết hợp Margin + Shannon Entropy cho Active Learning."""
    defect_count = len(defects)
    confidences = [float(d.confidence) for d in defects]
    max_conf = max(confidences, default=0.0)
    min_conf = min(confidences, default=0.0)
    final_status = "DEFECT" if defect_count > 0 else "OK"

    if defect_count > 0:
        max_entropy = max(_binary_entropy(c) for c in confidences)
        # Kết hợp Least-Confidence Margin (75%) + Max Box Shannon Entropy (25%): không bị pha loãng khi ảnh có nhiều lỗi
        uncertainty_score = round(0.75 * (1.0 - min_conf) + 0.25 * max_entropy, 4)
    else:
        max_entropy = 0.0
        uncertainty_score = 1.0

    with _telemetry_lock:
        AI_STATS["total_requests"] += 1
        AI_STATS["total_defects"] += defect_count
        AI_STATS["total_latency_ms"] += float(processing_time_ms)
        for d in defects:
            AI_STATS["class_counts"][d.defect_type] = AI_STATS["class_counts"].get(d.defect_type, 0) + 1

        RECENT_PREDICTIONS.append({
            "product_code": product_code,
            "status": final_status,
            "defect_count": defect_count,
            "max_confidence": round(max_conf, 4),
            "min_confidence": round(min_conf, 4),
            "shannon_entropy": round(max_entropy, 4),
            "uncertainty_score": uncertainty_score,
            "defect_types": [d.defect_type for d in defects],
            "timestamp": time.strftime("%Y-%m-%d %H:%M:%S"),
        })

PRODUCT_CODE_PATTERN = re.compile(r"^[A-Za-z0-9._-]{1,64}$")


def verify_api_key(x_api_key: Optional[str] = Header(default=None)):
    """Xác thực API Key nội bộ nếu biến môi trường AI_API_KEY được cấu hình."""
    expected = config.AI_API_KEY
    if expected:
        if not x_api_key or not hmac.compare_digest(x_api_key, expected):
            raise HTTPException(
                status_code=status.HTTP_401_UNAUTHORIZED,
                detail="API Key không hợp lệ hoặc bị thiếu (X-API-Key)."
            )


@app.exception_handler(RequestValidationError)
async def validation_exception_handler(request, exc: RequestValidationError):
    """Chuẩn hóa thông báo lỗi khi thiếu hoặc sai trường dữ liệu đầu vào."""
    errors = exc.errors()
    first_err = errors[0] if errors else {}
    loc = first_err.get("loc", [])
    field_name = str(loc[-1]) if loc else "unknown"
    return JSONResponse(
        status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
        content={
            "success": False,
            "error_code": "VALIDATION_ERROR",
            "field": field_name,
            "detail": f"Trường '{field_name}' bị thiếu hoặc không hợp lệ: {first_err.get('msg', '')}",
            "errors": errors
        }
    )


def _error_response(http_status: int, error_code: str, field: str, message: str):
    return JSONResponse(
        status_code=http_status,
        content={
            "success": False,
            "error_code": error_code,
            "field": field,
            "detail": message
        }
    )


@app.get("/", response_model=HealthResponse)
@app.get("/health", response_model=HealthResponse)
def health_check():
    """Kiểm tra trạng thái hoạt động của microservice và mô hình (ẩn đường dẫn tuyệt đối máy chủ)."""
    return HealthResponse(
        status="healthy",
        app_name=config.APP_NAME,
        version=config.APP_VERSION,
        model_loaded=detector.is_real_yolo,
        model_path=os.path.basename(detector.model_path),
        defect_classes=detector.classes
    )


@app.get("/v1/stats", dependencies=[Depends(verify_api_key)])
def get_ai_stats():
    """Thống kê hiệu năng suy luận AI theo thời gian thực."""
    with _telemetry_lock:
        total_req = AI_STATS["total_requests"]
        avg_ms = round(AI_STATS["total_latency_ms"] / total_req, 2) if total_req > 0 else 0.0
        total_defects = AI_STATS["total_defects"]
        class_counts = dict(AI_STATS["class_counts"])
    return {
        "active_model": os.path.basename(detector.model_path),
        "model_loaded": detector.is_real_yolo,
        "total_requests": total_req,
        "total_defects": total_defects,
        "avg_latency_ms": avg_ms,
        "class_counts": class_counts,
    }


@app.get("/v1/classes")
def list_defect_classes():
    """Trả về danh mục các loại khuyết tật bề mặt được hỗ trợ."""
    classes = list(detector.classes) if detector.classes else list(config.DEFECT_CLASSES)
    return {
        "classes": classes,
        "count": len(classes),
        "model_version": config.MODEL_VERSION,
    }


@app.get("/v1/uncertainty-samples", dependencies=[Depends(verify_api_key)])
def uncertainty_samples(
    threshold: float = Query(default=0.6, ge=0.05, le=1.0, description="Ngưỡng confidence lọc mẫu bất định"),
    limit: int = Query(default=50, ge=1, le=500, description="Số lượng mẫu tối đa trả về"),
    include_ok: bool = Query(default=False, description="Có bao gồm ảnh OK (0 lỗi) để kiểm tra false-negative không"),
):
    """Trả về các dự đoán có confidence thấp nhất để ưu tiên gán nhãn (Active Learning)."""
    with _telemetry_lock:
        snapshot = list(RECENT_PREDICTIONS)

    candidates = []
    for idx, p in enumerate(snapshot):
        if p["defect_count"] > 0:
            if p["min_confidence"] < threshold:
                candidates.append((idx, p))
        elif include_ok:
            candidates.append((idx, p))

    # Ưu tiên mẫu có uncertainty_score cao nhất (confidence thấp nhất), bằng nhau thì lấy mới nhất
    candidates.sort(key=lambda pair: (pair[1]["uncertainty_score"], pair[0]), reverse=True)
    items = [p for _, p in candidates[:limit]]
    return {
        "count": len(items),
        "threshold": threshold,
        "include_ok": include_ok,
        "samples": items,
    }


@app.post("/v1/inspect", response_model=InspectResponse, dependencies=[Depends(verify_api_key)])
async def inspect_surface(
    file: UploadFile = File(..., description="File ảnh bề mặt sản phẩm cần kiểm định"),
    product_code: str = Form(..., description="Mã sản phẩm"),
    confidence_threshold: Optional[float] = Form(None, description="Ngưỡng tin cậy (0.05 - 0.99)"),
    enhance_contrast: bool = Form(False, description="Tùy chọn tăng cường tương phản CLAHE"),
    tiled_inference: bool = Form(False, description="Chế độ quét siêu chi tiết Hybrid SAHI cho ảnh lớn"),
    use_tta: bool = Form(False, description="Chế độ Test-Time Augmentation 3 góc nhìn + WBF"),
    ensemble: bool = Form(False, description="Chế độ Ensemble đa mô hình .pt"),
    include_heatmap: bool = Form(False, description="Trả kèm bản đồ nhiệt giải thích AI (XAI)"),
):
    """
    Endpoint chính tiếp nhận tệp ảnh tải lên (Multipart Form),
    kiểm tra an toàn kích thước/định dạng, tiền xử lý và suy luận lỗi.
    """
    start_time = time.time()
    clean_code = (product_code or "").strip()

    if not clean_code:
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "MISSING_FIELD",
            "product_code",
            "Trường 'product_code' không được để trống."
        )

    if not PRODUCT_CODE_PATTERN.match(clean_code):
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "INVALID_FORMAT",
            "product_code",
            "Trường 'product_code' chỉ cho phép chữ, số, dấu (- _ .) và tối đa 64 ký tự."
        )

    if confidence_threshold is not None and not (0.05 <= confidence_threshold <= 0.99):
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "INVALID_RANGE",
            "confidence_threshold",
            "Trường 'confidence_threshold' phải nằm trong khoảng từ 0.05 đến 0.99."
        )

    content_type = file.content_type or ""
    filename_lower = (file.filename or "").lower()
    valid_ext = filename_lower.endswith((".jpg", ".jpeg", ".png", ".bmp"))
    valid_mime = any(ext in content_type.lower() for ext in ["image/", "jpeg", "png", "bmp", "jpg"])
    if not (valid_mime or valid_ext):
        return _error_response(
            status.HTTP_400_BAD_REQUEST,
            "INVALID_FILE_TYPE",
            "file",
            f"Định dạng tệp không hợp lệ ({content_type}). Vui lòng tải lên ảnh JPG, PNG hoặc BMP."
        )

    try:
        image_bytes = await file.read(config.MAX_UPLOAD_BYTES + 1)
        if len(image_bytes) == 0:
            return _error_response(
                status.HTTP_400_BAD_REQUEST,
                "EMPTY_FILE",
                "file",
                "Tệp ảnh tải lên có kích thước rỗng (0 bytes)."
            )

        if len(image_bytes) > config.MAX_UPLOAD_BYTES:
            return _error_response(
                status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
                "FILE_TOO_LARGE",
                "file",
                f"Dung lượng tệp vượt quá giới hạn cho phép ({config.MAX_UPLOAD_BYTES // (1024 * 1024)} MB)."
            )

        image = decode_image_bytes(image_bytes)
        if image is None:
            return _error_response(
                status.HTTP_422_UNPROCESSABLE_ENTITY,
                "UNDECODABLE_IMAGE",
                "file",
                "Không thể giải mã tệp ảnh. Tệp có thể bị hỏng hoặc sai cấu trúc."
            )

        processed_img, _, quality_report = _adaptive_preprocess_surface(image, force_clahe=enhance_contrast)
        defects, annotated_image, mode_used = _execute_smart_detection(
            processed_img,
            conf_threshold=confidence_threshold,
            tiled_inference=tiled_inference,
            use_tta=use_tta,
            ensemble=ensemble,
        )

        defect_count = len(defects)
        final_status = "DEFECT" if defect_count > 0 else "OK"
        max_conf = max([d.confidence for d in defects], default=0.0)
        sev = _evaluate_severity_and_action(processed_img.shape, defects)

        annotated_b64 = encode_image_to_base64(annotated_image) if annotated_image is not None else None
        heatmap_b64 = None
        if include_heatmap:
            hm = generate_saliency_heatmap(processed_img, defects)
            heatmap_b64 = encode_image_to_base64(hm) if hm is not None else None

        processing_time = round((time.time() - start_time) * 1000, 2)
        _record_inference_telemetry(clean_code, defects, processing_time)
        active_model_ver = config.MODEL_VERSION if detector.is_real_yolo else f"{config.MODEL_VERSION}-opencv-baseline"

        return InspectResponse(
            success=True,
            product_code=clean_code,
            status=final_status,
            defect_count=defect_count,
            max_confidence=round(max_conf, 4),
            severity_grade=sev["severity_grade"],
            defect_coverage_pct=sev["defect_coverage_pct"],
            recommended_action=sev["recommended_action"],
            inference_mode=mode_used,
            image_quality=quality_report,
            defects=defects,
            annotated_image_base64=annotated_b64,
            saliency_heatmap_base64=heatmap_b64,
            model_version=active_model_ver,
            processing_time_ms=processing_time,
            message="Kiểm định bề mặt thành công"
        )
    except HTTPException:
        raise
    except Exception:
        logger.exception("Lỗi nội bộ khi xử lý kiểm định ảnh")
        return _error_response(
            status.HTTP_500_INTERNAL_SERVER_ERROR,
            "INTERNAL_ERROR",
            "server",
            "Lỗi nội bộ dịch vụ AI trong quá trình xử lý ảnh."
        )


@app.post("/v1/inspect-base64", response_model=InspectResponse, dependencies=[Depends(verify_api_key)])
async def inspect_surface_base64(payload: InspectBase64Request):
    """Hỗ trợ kiểm định thông qua chuỗi JSON Base64."""
    start_time = time.time()
    clean_code = (payload.product_code or "").strip()

    if not clean_code or not PRODUCT_CODE_PATTERN.match(clean_code):
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "INVALID_FORMAT",
            "product_code",
            "Trường 'product_code' không hợp lệ hoặc bị bỏ trống."
        )

    if payload.confidence_threshold is not None and not (0.05 <= payload.confidence_threshold <= 0.99):
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "INVALID_RANGE",
            "confidence_threshold",
            "Trường 'confidence_threshold' phải nằm trong khoảng từ 0.05 đến 0.99."
        )

    max_b64_len = (config.MAX_UPLOAD_BYTES * 4) // 3 + 2048
    if len(payload.image_base64) > max_b64_len:
        return _error_response(
            status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
            "PAYLOAD_TOO_LARGE",
            "image_base64",
            "Dữ liệu Base64 vượt quá giới hạn dung lượng cho phép."
        )

    try:
        image = decode_base64_image(payload.image_base64)
        if image is None:
            return _error_response(
                status.HTTP_422_UNPROCESSABLE_ENTITY,
                "UNDECODABLE_IMAGE",
                "image_base64",
                "Không thể giải mã dữ liệu Base64 thành ảnh hợp lệ."
            )

        processed_img, _, quality_report = _adaptive_preprocess_surface(image, force_clahe=payload.enhance_contrast)
        defects, annotated_image, mode_used = _execute_smart_detection(
            processed_img,
            conf_threshold=payload.confidence_threshold,
            tiled_inference=payload.tiled_inference,
            use_tta=payload.use_tta,
            ensemble=payload.ensemble,
        )
        defect_count = len(defects)
        final_status = "DEFECT" if defect_count > 0 else "OK"
        max_conf = max([d.confidence for d in defects], default=0.0)
        sev = _evaluate_severity_and_action(processed_img.shape, defects)

        annotated_b64 = encode_image_to_base64(annotated_image) if annotated_image is not None else None
        heatmap_b64 = None
        if payload.include_heatmap:
            hm = generate_saliency_heatmap(processed_img, defects)
            heatmap_b64 = encode_image_to_base64(hm) if hm is not None else None

        processing_time = round((time.time() - start_time) * 1000, 2)
        _record_inference_telemetry(clean_code, defects, processing_time)
        active_model_ver = config.MODEL_VERSION if detector.is_real_yolo else f"{config.MODEL_VERSION}-opencv-baseline"

        return InspectResponse(
            success=True,
            product_code=clean_code,
            status=final_status,
            defect_count=defect_count,
            max_confidence=round(max_conf, 4),
            severity_grade=sev["severity_grade"],
            defect_coverage_pct=sev["defect_coverage_pct"],
            recommended_action=sev["recommended_action"],
            inference_mode=mode_used,
            image_quality=quality_report,
            defects=defects,
            annotated_image_base64=annotated_b64,
            saliency_heatmap_base64=heatmap_b64,
            model_version=active_model_ver,
            processing_time_ms=processing_time,
            message="Kiểm định bề mặt từ Base64 thành công"
        )
    except Exception:
        logger.exception("Lỗi nội bộ khi xử lý kiểm định Base64")
        return _error_response(
            status.HTTP_500_INTERNAL_SERVER_ERROR,
            "INTERNAL_ERROR",
            "image_base64",
            "Không thể giải mã hoặc xử lý ảnh Base64."
        )


@app.get("/v1/models/list", dependencies=[Depends(verify_api_key)])
def list_available_models():
    """Liệt kê các tệp trọng số .pt hiện có trong thư mục models/ phục vụ nạp nóng & so sánh A/B."""
    models_root = os.path.realpath(os.path.join(os.path.dirname(os.path.dirname(__file__)), "models"))
    items = []
    if os.path.isdir(models_root):
        for fn in sorted(os.listdir(models_root)):
            full = os.path.join(models_root, fn)
            if fn.endswith(".pt") and os.path.isfile(full):
                items.append({
                    "filename": fn,
                    "size_mb": round(os.path.getsize(full) / (1024 * 1024), 2),
                    "is_active": os.path.basename(detector.model_path) == fn,
                })
    return {"success": True, "active_model": os.path.basename(detector.model_path), "models": items}


@app.post("/v1/compare-models", dependencies=[Depends(verify_api_key)])
async def compare_models(
    file: UploadFile = File(...),
    model_a: str = Form(...),
    model_b: str = Form(...),
    confidence_threshold: Optional[float] = Form(default=0.45),
):
    """Chạy đối chứng A/B hai tệp trọng số .pt trên cùng một ảnh bề mặt để đánh giá trực quan."""
    if confidence_threshold is not None and not (0.05 <= confidence_threshold <= 0.99):
        return _error_response(status.HTTP_422_UNPROCESSABLE_ENTITY, "INVALID_RANGE", "confidence_threshold", "Ngưỡng tin cậy phải từ 0.05 đến 0.99.")

    raw = await file.read(config.MAX_UPLOAD_BYTES + 1)
    if len(raw) == 0 or len(raw) > config.MAX_UPLOAD_BYTES:
        return _error_response(status.HTTP_400_BAD_REQUEST, "INVALID_FILE", "file", "Tệp ảnh rỗng hoặc vượt giới hạn dung lượng.")
    image = decode_image_bytes(raw)
    if image is None:
        return _error_response(status.HTTP_422_UNPROCESSABLE_ENTITY, "UNDECODABLE_IMAGE", "file", "Không thể giải mã tệp ảnh.")

    models_root = os.path.realpath(os.path.join(os.path.dirname(os.path.dirname(__file__)), "models"))

    def _resolve_pt(name: str) -> Optional[str]:
        cand = os.path.realpath(os.path.join(models_root, os.path.basename(name)))
        if os.path.commonpath([models_root, cand]) == models_root and os.path.isfile(cand) and cand.endswith(".pt"):
            return cand
        return None

    path_a = _resolve_pt(model_a)
    path_b = _resolve_pt(model_b)
    if not path_a or not path_b:
        return _error_response(status.HTTP_404_NOT_FOUND, "MODEL_NOT_FOUND", "model_a", "Không tìm thấy tệp trọng số .pt hợp lệ trong models/.")

    processed_img, quality_raw, _ = _adaptive_preprocess_surface(image, force_clahe=False)

    def _run_single(pt_path: str) -> dict:
        cached_det = _get_cached_detector(pt_path)
        t0 = time.time()
        defects, annotated = cached_det.detect(processed_img, conf_threshold=confidence_threshold)
        ms = round((time.time() - t0) * 1000, 2)
        sev = _evaluate_severity_and_action(processed_img.shape, defects)
        return {
            "model": os.path.basename(pt_path),
            "model_loaded": cached_det.is_real_yolo,
            "status": "DEFECT" if defects else "OK",
            "defect_count": len(defects),
            "max_confidence": round(max([d.confidence for d in defects], default=0.0), 4),
            "severity_grade": sev["severity_grade"],
            "recommended_action": sev["recommended_action"],
            "defect_coverage_pct": sev["defect_coverage_pct"],
            "processing_time_ms": ms,
            "defects": [d.model_dump() for d in defects],
            "annotated_image_base64": encode_image_to_base64(annotated) if annotated is not None else None,
        }

    res_a = _run_single(path_a)
    res_b = _run_single(path_b)
    return {
        "success": True,
        "image_quality": quality_raw,
        "model_a": res_a,
        "model_b": res_b,
    }


@app.post("/v1/explain-heatmap", dependencies=[Depends(verify_api_key)])
async def explain_defect_heatmap(
    file: UploadFile = File(...),
    confidence_threshold: Optional[float] = Form(default=None),
    use_tta: bool = Form(default=False),
):
    """Explainable AI (XAI): Sinh bản đồ nhiệt vùng chú ý bất thường kết hợp dự đoán khuyết tật."""
    if confidence_threshold is not None and not (0.05 <= confidence_threshold <= 0.99):
        return _error_response(status.HTTP_422_UNPROCESSABLE_ENTITY, "INVALID_RANGE", "confidence_threshold", "Ngưỡng tin cậy phải từ 0.05 đến 0.99.")

    raw = await file.read(config.MAX_UPLOAD_BYTES + 1)
    if len(raw) == 0 or len(raw) > config.MAX_UPLOAD_BYTES:
        return _error_response(status.HTTP_400_BAD_REQUEST, "INVALID_FILE", "file", "Tệp ảnh rỗng hoặc vượt giới hạn dung lượng.")
    image = decode_image_bytes(raw)
    if image is None:
        return _error_response(status.HTTP_422_UNPROCESSABLE_ENTITY, "UNDECODABLE_IMAGE", "file", "Không thể giải mã tệp ảnh.")

    t0 = time.time()
    processed_img, quality_raw, _ = _adaptive_preprocess_surface(image, force_clahe=False)
    defects, annotated, mode_used = _execute_smart_detection(
        processed_img,
        conf_threshold=confidence_threshold,
        use_tta=use_tta,
    )
    heatmap = generate_saliency_heatmap(processed_img, defects)
    sev = _evaluate_severity_and_action(processed_img.shape, defects)
    ms = round((time.time() - t0) * 1000, 2)

    return {
        "success": True,
        "status": "DEFECT" if defects else "OK",
        "inference_mode": mode_used,
        "defect_count": len(defects),
        "severity_grade": sev["severity_grade"],
        "recommended_action": sev["recommended_action"],
        "defect_coverage_pct": sev["defect_coverage_pct"],
        "image_quality": quality_raw,
        "defects": [d.model_dump() for d in defects],
        "annotated_image_base64": encode_image_to_base64(annotated) if annotated is not None else None,
        "saliency_heatmap_base64": encode_image_to_base64(heatmap) if heatmap is not None else None,
        "processing_time_ms": ms,
    }


@app.post("/v1/models/reload", dependencies=[Depends(verify_api_key)])
def reload_model(model_path: str = Form(...)):
    """Nạp lại trọng số YOLOv8 động từ thư mục service-python/models/."""
    models_root = os.path.realpath(os.path.join(os.path.dirname(os.path.dirname(__file__)), "models"))
    candidate = os.path.realpath(os.path.join(models_root, os.path.basename(model_path)))

    if (
        os.path.commonpath([models_root, candidate]) != models_root
        or not os.path.isfile(candidate)
        or not candidate.endswith(".pt")
    ):
        return _error_response(
            status.HTTP_404_NOT_FOUND,
            "MODEL_NOT_FOUND",
            "model_path",
            f"Không tìm thấy tệp trọng số .pt hợp lệ trong models/: {os.path.basename(model_path)}"
        )

    detector.reload(candidate)

    return {
        "success": True,
        "model_loaded": detector.is_real_yolo,
        "model_path": os.path.basename(detector.model_path),
        "defect_classes": detector.classes,
    }


@app.post("/v1/analyze-severity", dependencies=[Depends(verify_api_key)])
async def analyze_severity(
    file: UploadFile = File(...),
    confidence_threshold: Optional[float] = Form(default=None),
    enhance_contrast: bool = Form(default=False),
):
    """Phân tích mức độ nghiêm trọng & tỷ lệ diện tích khuyết tật trên toàn bề mặt."""
    raw = await file.read(config.MAX_UPLOAD_BYTES + 1)
    if len(raw) > config.MAX_UPLOAD_BYTES:
        return _error_response(
            status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
            "FILE_TOO_LARGE",
            "file",
            f"Dung lượng tệp vượt quá giới hạn cho phép ({config.MAX_UPLOAD_BYTES // (1024 * 1024)} MB)."
        )
    image = decode_image_bytes(raw)
    if image is None:
        return _error_response(status.HTTP_422_UNPROCESSABLE_ENTITY, "UNDECODABLE_IMAGE", "file", "Không đọc được ảnh.")

    if enhance_contrast:
        image = enhance_contrast_clahe(image)

    h, w = image.shape[:2]
    defects, _ = detector.detect(image, conf_threshold=confidence_threshold)
    sev = _evaluate_severity_and_action(image.shape, defects)

    return {
        "success": True,
        "image_size": {"width": w, "height": h},
        "defect_count": len(defects),
        "defect_coverage_pct": sev["defect_coverage_pct"],
        "severity_grade": sev["severity_grade"],
        "recommended_action": sev["recommended_action"],
        "defects": [d.model_dump() for d in defects],
    }


@app.post("/v1/inspect-batch", dependencies=[Depends(verify_api_key)])
async def inspect_batch(
    files: list[UploadFile] = File(...),
    confidence_threshold: Optional[float] = Form(default=None),
    enhance_contrast: bool = Form(default=False),
):
    """Nhận diện hàng loạt nhiều ảnh trong 1 request duy nhất."""
    if len(files) > 10:
        return _error_response(status.HTTP_400_BAD_REQUEST, "TOO_MANY_FILES", "files", "Tối đa 10 ảnh mỗi lượt.")

    results = []
    ok_cnt = 0
    def_cnt = 0
    for f in files:
        item_start = time.time()
        raw = await f.read(config.MAX_UPLOAD_BYTES + 1)
        if len(raw) > config.MAX_UPLOAD_BYTES:
            results.append({"filename": f.filename, "success": False, "error": "Ảnh vượt quá dung lượng cho phép"})
            continue
        img = decode_image_bytes(raw)
        if img is None:
            results.append({"filename": f.filename, "success": False, "error": "Ảnh không hợp lệ"})
            continue
        if enhance_contrast:
            img = enhance_contrast_clahe(img)
        defects, _ = detector.detect(img, conf_threshold=confidence_threshold)
        item_ms = round((time.time() - item_start) * 1000, 2)
        _record_inference_telemetry(f.filename or "batch-item", defects, item_ms)
        st = "DEFECT" if defects else "OK"
        if st == "OK":
            ok_cnt += 1
        else:
            def_cnt += 1
        results.append({
            "filename": f.filename,
            "success": True,
            "status": st,
            "defect_count": len(defects),
            "max_confidence": round(max([d.confidence for d in defects], default=0.0), 4),
        })

    return {
        "success": True,
        "total": len(files),
        "ok_count": ok_cnt,
        "defect_count": def_cnt,
        "results": results,
    }


RETRAIN_STATE = {
    "status": "idle",
    "started_at": None,
    "finished_at": None,
    "epochs": 0,
    "sample_count": 0,
    "progress_pct": 0,
    "message": "Sẵn sàng huấn luyện lại khi có dữ liệu Active Learning mới.",
    "new_model_path": None,
    "metrics": {},
}
_retrain_lock = threading.Lock()


ALLOWED_DATASET_EXTENSIONS = {".jpg", ".jpeg", ".png", ".bmp", ".txt", ".yaml", ".yml"}


def _safe_extract_zip(zip_path: str, extract_dir: str) -> None:
    """Giải nén tệp zip an toàn: chặn Zip Slip, Zip Bomb, symlink và tệp thực thi lạ."""
    base_dir = os.path.realpath(extract_dir)
    os.makedirs(base_dir, exist_ok=True)
    total_uncompressed = 0
    file_count = 0

    with zipfile.ZipFile(zip_path, "r") as zf:
        infos = zf.infolist()
        if len(infos) > config.MAX_RETRAIN_FILES:
            raise ValueError(f"Gói dataset chứa quá nhiều tệp (tối đa {config.MAX_RETRAIN_FILES}).")

        for member in infos:
            raw_name = member.filename.replace("\\", "/")
            if "\x00" in raw_name or raw_name.startswith("/") or ".." in raw_name.split("/"):
                raise ValueError(f"Đường dẫn không hợp lệ trong gói zip: {member.filename}")

            # Chặn symbolic link trong gói nén Unix
            unix_mode = (member.external_attr >> 16) & 0o170000
            if unix_mode == 0o120000:
                raise ValueError(f"Không cho phép symbolic link trong gói dataset: {member.filename}")

            target_path = os.path.realpath(os.path.join(base_dir, raw_name))
            if os.path.commonpath([base_dir, target_path]) != base_dir:
                raise ValueError(f"Đường dẫn vượt ngoài thư mục giải nén: {member.filename}")

            if member.is_dir():
                continue

            ext = os.path.splitext(raw_name)[1].lower()
            if ext not in ALLOWED_DATASET_EXTENSIONS:
                raise ValueError(f"Định dạng tệp không được phép trong gói dataset: {ext or raw_name}")

            file_count += 1
            total_uncompressed += max(0, int(member.file_size))
            if total_uncompressed > config.MAX_RETRAIN_UNZIP_BYTES:
                raise ValueError("Tổng dung lượng giải nén vượt quá giới hạn an toàn (Zip Bomb Guard).")

        total_written = 0
        for member in infos:
            if member.is_dir():
                continue
            raw_name = member.filename.replace("\\", "/")
            target_path = os.path.realpath(os.path.join(base_dir, raw_name))
            os.makedirs(os.path.dirname(target_path), exist_ok=True)
            with zf.open(member, "r") as src, open(target_path, "wb") as dst:
                while True:
                    chunk = src.read(65536)
                    if not chunk:
                        break
                    total_written += len(chunk)
                    if total_written > config.MAX_RETRAIN_UNZIP_BYTES:
                        raise ValueError("Tệp giải nén vượt quá dung lượng khai báo (Zip Bomb Guard).")
                    dst.write(chunk)


def _run_retrain_worker(
    work_dir: str,
    yaml_path: str,
    epochs: int,
    imgsz: int,
    auto_reload: bool,
    prev_map50: Optional[float] = None,
):
    global RETRAIN_STATE
    try:
        from ultralytics import YOLO

        base_weights = config.MODEL_PATH if os.path.isfile(config.MODEL_PATH) else "yolov8n.pt"
        with _retrain_lock:
            RETRAIN_STATE["progress_pct"] = 15
            RETRAIN_STATE["message"] = f"Đang nạp trọng số nền ({os.path.basename(base_weights)}) và bắt đầu fine-tune {epochs} epochs..."

        model = YOLO(base_weights)

        def _on_epoch_end(trainer):
            done = int(getattr(trainer, "epoch", 0)) + 1
            pct = min(95, 15 + int(80 * done / max(1, epochs)))
            with _retrain_lock:
                RETRAIN_STATE["progress_pct"] = pct
                RETRAIN_STATE["message"] = f"Đang huấn luyện epoch {done}/{epochs}..."

        model.add_callback("on_train_epoch_end", _on_epoch_end)
        results = model.train(
            data=yaml_path,
            epochs=epochs,
            imgsz=imgsz,
            project=os.path.join(work_dir, "runs"),
            name="active_retrain",
            exist_ok=True,
            verbose=False,
        )

        best_pt = os.path.join(work_dir, "runs", "active_retrain", "weights", "best.pt")
        models_dir = os.path.dirname(os.path.abspath(config.MODEL_PATH)) or "models"
        os.makedirs(models_dir, exist_ok=True)
        ts = time.strftime("%Y%m%d_%H%M%S")
        dest_pt = os.path.join(models_dir, f"best_al_{ts}.pt")

        metrics = {}
        try:
            if hasattr(results, "results_dict") and isinstance(results.results_dict, dict):
                metrics = {k: round(float(v), 4) for k, v in results.results_dict.items() if isinstance(v, (int, float))}
        except Exception:
            pass

        new_map50 = metrics.get("metrics/mAP50(B)")
        should_reload = auto_reload
        guard_note = ""
        if should_reload and new_map50 is not None and prev_map50 is not None and new_map50 < (prev_map50 - 0.02):
            should_reload = False
            guard_note = f" (Giữ mô hình cũ vì mAP50 mới {new_map50} < {prev_map50})"

        if os.path.isfile(best_pt):
            shutil.copy2(best_pt, dest_pt)
            if should_reload:
                detector.reload(dest_pt)
        else:
            dest_pt = None

        with _retrain_lock:
            RETRAIN_STATE.update({
                "status": "completed",
                "finished_at": time.strftime("%Y-%m-%d %H:%M:%S"),
                "progress_pct": 100,
                "message": "Huấn luyện hoàn tất!" + (" Đã nạp nóng mô hình mới." if (dest_pt and should_reload) else guard_note),
                "new_model_path": os.path.basename(dest_pt) if dest_pt else None,
                "metrics": metrics,
            })
    except Exception as exc:
        logger.exception("Active Learning retrain failed")
        with _retrain_lock:
            RETRAIN_STATE.update({
                "status": "failed",
                "finished_at": time.strftime("%Y-%m-%d %H:%M:%S"),
                "progress_pct": 0,
                "message": f"Lỗi huấn luyện: {exc}",
            })


@app.post("/v1/retrain", dependencies=[Depends(verify_api_key)])
async def start_retrain(
    dataset_zip: UploadFile = File(...),
    epochs: int = Form(default=5),
    imgsz: int = Form(default=640),
    auto_reload: bool = Form(default=True),
):
    """Nhận gói YOLO dataset (.zip) từ PHP Active Learning và fine-tune mô hình ở chế độ nền."""
    with _retrain_lock:
        if RETRAIN_STATE["status"] == "running":
            return JSONResponse(
                status_code=status.HTTP_409_CONFLICT,
                content={"success": False, "detail": "Đang có tiến trình huấn luyện chạy nền."},
            )

    epochs = max(1, min(100, int(epochs)))
    imgsz = max(320, min(1280, int(imgsz)))

    raw_zip = await dataset_zip.read(config.MAX_RETRAIN_ZIP_BYTES + 1)
    if len(raw_zip) == 0:
        return _error_response(status.HTTP_400_BAD_REQUEST, "EMPTY_ZIP", "dataset_zip", "Tệp dataset.zip rỗng.")
    if len(raw_zip) > config.MAX_RETRAIN_ZIP_BYTES:
        return _error_response(
            status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
            "ZIP_TOO_LARGE",
            "dataset_zip",
            f"Gói dataset vượt quá giới hạn ({config.MAX_RETRAIN_ZIP_BYTES // (1024 * 1024)} MB).",
        )

    work_dir = os.path.abspath(os.path.join("train", "active_learning_run"))
    if os.path.isdir(work_dir):
        shutil.rmtree(work_dir, ignore_errors=True)
    os.makedirs(work_dir, exist_ok=True)

    zip_path = os.path.join(work_dir, "dataset.zip")
    with open(zip_path, "wb") as f:
        f.write(raw_zip)

    extract_dir = os.path.join(work_dir, "dataset")
    try:
        _safe_extract_zip(zip_path, extract_dir)
    except (zipfile.BadZipFile, ValueError) as exc:
        return _error_response(status.HTTP_400_BAD_REQUEST, "INVALID_ZIP", "dataset_zip", str(exc))

    yaml_path = None
    sample_count = 0
    for root, _, files_in_dir in os.walk(extract_dir):
        for fn in files_in_dir:
            if fn == "data.yaml" and yaml_path is None:
                yaml_path = os.path.join(root, fn)
            if fn.lower().endswith((".jpg", ".jpeg", ".png", ".bmp")):
                sample_count += 1

    if not yaml_path:
        return _error_response(status.HTTP_400_BAD_REQUEST, "MISSING_YAML", "dataset_zip", "Không tìm thấy data.yaml trong gói dataset.")

    with _retrain_lock:
        prev_map50 = RETRAIN_STATE.get("metrics", {}).get("metrics/mAP50(B)")
        RETRAIN_STATE.update({
            "status": "running",
            "started_at": time.strftime("%Y-%m-%d %H:%M:%S"),
            "finished_at": None,
            "epochs": epochs,
            "sample_count": sample_count,
            "progress_pct": 5,
            "message": f"Đã nhận {sample_count} ảnh, đang khởi tạo huấn luyện...",
            "new_model_path": None,
            "metrics": {},
        })

    t = threading.Thread(
        target=_run_retrain_worker,
        args=(work_dir, yaml_path, epochs, imgsz, auto_reload, prev_map50),
        daemon=True,
    )
    t.start()

    with _retrain_lock:
        state_snapshot = dict(RETRAIN_STATE)
    return {"success": True, "state": state_snapshot}


@app.get("/v1/retrain/status", dependencies=[Depends(verify_api_key)])
async def get_retrain_status():
    """Trả về trạng thái tiến trình tự học (Auto-Retrain) hiện tại."""
    with _retrain_lock:
        return {"success": True, "state": dict(RETRAIN_STATE)}


@app.websocket("/ws/live-inspect")
async def ws_live_inspect(websocket: WebSocket):
    """
    WebSocket suy luận trực tiếp độ trễ thấp (Browser -> FastAPI, bỏ qua vòng trung gian PHP).
    Hỗ trợ cắt vùng băng chuyền (ROI), CLAHE nhanh và phản hồi chất lượng ảnh (độ nét / ánh sáng).
    """
    expected_key = config.AI_API_KEY
    if expected_key:
        supplied = websocket.query_params.get("api_key") or websocket.headers.get("x-api-key") or ""
        if not hmac.compare_digest(supplied, expected_key):
            await websocket.close(code=1008)
            return

    await websocket.accept()
    try:
        while True:
            payload = await websocket.receive_json()
            t0 = time.perf_counter()
            img_b64 = str(payload.get("image_base64") or "")
            if not img_b64:
                await websocket.send_json({"success": False, "error": "Thiếu khung hình image_base64."})
                continue

            try:
                conf = float(payload.get("confidence_threshold", config.CONFIDENCE_THRESHOLD))
            except (TypeError, ValueError):
                conf = config.CONFIDENCE_THRESHOLD
            conf = max(0.05, min(0.99, conf))
            enhance = bool(payload.get("enhance_contrast", False))
            roi = payload.get("roi")

            try:
                image = decode_base64_image(img_b64)
            except Exception as exc:
                await websocket.send_json({"success": False, "error": f"Không giải mã được khung hình: {exc}"})
                continue

            h, w = image.shape[:2]
            ox, oy = 0, 0
            work_img = image
            if isinstance(roi, dict):
                rx1 = max(0, min(w - 2, int(roi.get("x1", 0))))
                ry1 = max(0, min(h - 2, int(roi.get("y1", 0))))
                rx2 = max(rx1 + 2, min(w, int(roi.get("x2", w))))
                ry2 = max(ry1 + 2, min(h, int(roi.get("y2", h))))
                if (rx2 - rx1) >= 32 and (ry2 - ry1) >= 32:
                    work_img = image[ry1:ry2, rx1:rx2]
                    ox, oy = rx1, ry1

            quality = assess_image_quality(work_img)
            if enhance:
                work_img = enhance_contrast_clahe(work_img)

            defects_raw, _ = detector.detect(work_img, conf_threshold=conf, use_tta=False)
            defects_out = []
            max_conf = None
            for d in defects_raw:
                c = round(float(d.confidence), 4)
                if max_conf is None or c > max_conf:
                    max_conf = c
                dk = str(d.defect_type).lower()
                vi_map = {
                    "crazing": "Vết rạn chân chim", "inclusion": "Tạp chất bề mặt",
                    "inclusion_gc10": "Tạp chất xỉ cán", "patches": "Mảng bám / Ố màu",
                    "pitted_surface": "Rỗ bề mặt", "rolled-in_scale": "Vảy cán oxit",
                    "rolled_in_scale": "Vảy cán oxit", "scratches": "Vết trầy xước",
                    "crease": "Nếp gấp / Vết nhăn", "crescent_gap": "Khuyết mép lưỡi liềm",
                    "oil_spot": "Vết dầu loang", "punching": "Lỗi đột lỗ / Thủng",
                    "punching_hole": "Lỗi đột lỗ / Thủng", "rolled_pit": "Hố rỗ trục cán",
                    "silk_spot": "Vết xước sợi mảnh", "waist_folding": "Nếp gấp ngang tấm",
                    "water_spot": "Vết đọng nước", "welding_line": "Đường hàn nối băng",
                }
                defects_out.append({
                    "defect_type": d.defect_type,
                    "defect_type_vi": vi_map.get(dk, vi_map.get(dk.replace("-", "_"), d.defect_type)),
                    "confidence": c,
                    "box": {
                        "x1": int(d.box.x1) + ox,
                        "y1": int(d.box.y1) + oy,
                        "x2": int(d.box.x2) + ox,
                        "y2": int(d.box.y2) + ox,
                    },
                })

            elapsed_ms = round((time.perf_counter() - t0) * 1000.0, 1)
            await websocket.send_json({
                "success": True,
                "transport": "websocket",
                "status": "DEFECT" if defects_out else "OK",
                "defect_count": len(defects_out),
                "max_confidence": max_conf,
                "defects": defects_out,
                "processing_time_ms": elapsed_ms,
                "sharpness_score": quality.get("sharpness_score"),
                "lighting_status": {"OK": "Ổn định", "GOOD": "Ổn định", "DARK": "Thiếu sáng", "TOO_DARK": "Quá tối", "BRIGHT": "Hơi chói", "OVEREXPOSED": "Quá chói", "UNEVEN": "Không đều"}.get(str(quality.get("lighting_status") or "OK").upper(), "Ổn định"),
                "is_blurry": bool(quality.get("is_blurry")),
            })
    except WebSocketDisconnect:
        pass
    except Exception as exc:
        logger.warning("WebSocket /ws/live-inspect closed with error: %s", exc)
        try:
            await websocket.close(code=1011)
        except Exception:
            pass
