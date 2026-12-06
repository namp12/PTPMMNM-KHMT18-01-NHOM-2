import hmac
import re
import time
import logging
from typing import Optional
from fastapi import FastAPI, UploadFile, File, Form, HTTPException, Header, Depends, status
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
from fastapi.exceptions import RequestValidationError

from app.config import config
from app.schemas import InspectResponse, HealthResponse, InspectBase64Request
from app.preprocess import (
    decode_image_bytes,
    decode_base64_image,
    encode_image_to_base64,
    enhance_contrast_clahe
)
from app.detector import SurfaceDefectDetector

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(name)s: %(message)s")
logger = logging.getLogger("api")

app = FastAPI(
    title=config.APP_NAME,
    version=config.APP_VERSION,
    description="Microservice AI phát hiện và phân loại khuyết tật bề mặt sản phẩm công nghiệp (Đề 23)."
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=config.ALLOWED_ORIGINS,
    allow_credentials=False,
    allow_methods=["GET", "POST"],
    allow_headers=["Content-Type", "Accept", "X-API-Key"],
)


@app.middleware("http")
async def add_security_headers(request, call_next):
    response = await call_next(request)
    response.headers["X-Content-Type-Options"] = "nosniff"
    response.headers["X-Frame-Options"] = "DENY"
    response.headers["Cache-Control"] = "no-store"
    return response

detector = SurfaceDefectDetector()

AI_STATS = {
    "total_requests": 0,
    "total_defects": 0,
    "total_latency_ms": 0.0,
    "class_counts": {},
}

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
    """Kiểm tra trạng thái hoạt động của microservice và mô hình."""
    return HealthResponse(
        status="healthy",
        app_name=config.APP_NAME,
        version=config.APP_VERSION,
        model_loaded=detector.is_real_yolo,
        model_path=detector.model_path,
        defect_classes=detector.classes
    )


@app.get("/v1/stats")
def get_ai_stats():
    """Thống kê hiệu năng suy luận AI theo thời gian thực."""
    total_req = AI_STATS["total_requests"]
    avg_ms = round(AI_STATS["total_latency_ms"] / total_req, 2) if total_req > 0 else 0.0
    return {
        "active_model": detector.model_path,
        "model_loaded": detector.is_real_yolo,
        "total_requests": total_req,
        "total_defects": AI_STATS["total_defects"],
        "avg_latency_ms": avg_ms,
        "class_counts": AI_STATS["class_counts"],
    }


@app.get("/v1/classes")
def list_defect_classes():
    """Trả về danh mục các loại khuyết tật bề mặt được hỗ trợ."""
    return {
        "classes": config.DEFECT_CLASSES,
        "count": len(config.DEFECT_CLASSES),
        "model_version": config.MODEL_VERSION
    }


@app.post("/v1/inspect", response_model=InspectResponse, dependencies=[Depends(verify_api_key)])
async def inspect_surface(
    file: UploadFile = File(..., description="File ảnh bề mặt sản phẩm cần kiểm định"),
    product_code: str = Form(..., description="Mã sản phẩm"),
    confidence_threshold: Optional[float] = Form(None, description="Ngưỡng tin cậy (0.05 - 0.99)"),
    enhance_contrast: bool = Form(False, description="Tùy chọn tăng cường tương phản CLAHE")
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

        if enhance_contrast:
            image = enhance_contrast_clahe(image)

        defects, annotated_image = detector.detect(image, conf_threshold=confidence_threshold)

        defect_count = len(defects)
        final_status = "DEFECT" if defect_count > 0 else "OK"
        max_conf = max([d.confidence for d in defects], default=0.0)

        annotated_b64 = encode_image_to_base64(annotated_image) if annotated_image is not None else None
        processing_time = round((time.time() - start_time) * 1000, 2)
        active_model_ver = config.MODEL_VERSION if detector.is_real_yolo else f"{config.MODEL_VERSION}-opencv-baseline"

        return InspectResponse(
            success=True,
            product_code=clean_code,
            status=final_status,
            defect_count=defect_count,
            max_confidence=round(max_conf, 4),
            defects=defects,
            annotated_image_base64=annotated_b64,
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

        if payload.enhance_contrast:
            image = enhance_contrast_clahe(image)

        defects, annotated_image = detector.detect(image, conf_threshold=payload.confidence_threshold)
        defect_count = len(defects)
        final_status = "DEFECT" if defect_count > 0 else "OK"
        max_conf = max([d.confidence for d in defects], default=0.0)

        annotated_b64 = encode_image_to_base64(annotated_image) if annotated_image is not None else None
        processing_time = round((time.time() - start_time) * 1000, 2)
        active_model_ver = config.MODEL_VERSION if detector.is_real_yolo else f"{config.MODEL_VERSION}-opencv-baseline"

        return InspectResponse(
            success=True,
            product_code=clean_code,
            status=final_status,
            defect_count=defect_count,
            max_confidence=round(max_conf, 4),
            defects=defects,
            annotated_image_base64=annotated_b64,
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


@app.post("/v1/models/reload", dependencies=[Depends(verify_api_key)])
def reload_model(model_path: str = Form(...)):
    """Nạp lại trọng số YOLOv8 động từ thư mục service-python/models/."""
    import os
    models_root = os.path.realpath(os.path.join(os.path.dirname(os.path.dirname(__file__)), "models"))
    candidate = os.path.realpath(os.path.join(models_root, os.path.basename(model_path)))

    if not candidate.startswith(models_root) or not os.path.isfile(candidate) or not candidate.endswith(".pt"):
        return _error_response(
            status.HTTP_404_NOT_FOUND,
            "MODEL_NOT_FOUND",
            "model_path",
            f"Không tìm thấy tệp trọng số .pt hợp lệ trong models/: {os.path.basename(model_path)}"
        )

    detector.model_path = candidate
    detector.classes = list(config.DEFECT_CLASSES)
    detector.yolo_model = None
    detector.is_real_yolo = False
    detector._initialize_model()

    return {
        "success": True,
        "model_loaded": detector.is_real_yolo,
        "model_path": detector.model_path,
        "defect_classes": detector.classes,
    }


@app.post("/v1/analyze-severity", dependencies=[Depends(verify_api_key)])
async def analyze_severity(
    file: UploadFile = File(...),
    confidence_threshold: Optional[float] = Form(default=None),
    enhance_contrast: bool = Form(default=False),
):
    """Phân tích mức độ nghiêm trọng & tỷ lệ diện tích khuyết tật trên toàn bề mặt."""
    raw = await file.read()
    image = decode_image_bytes(raw)
    if image is None:
        return _error_response(status.HTTP_422_UNPROCESSABLE_ENTITY, "UNDECODABLE_IMAGE", "file", "Không đọc được ảnh.")

    if enhance_contrast:
        image = enhance_contrast_clahe(image)

    h, w = image.shape[:2]
    total_area = max(1, h * w)
    defects, _ = detector.detect(image, conf_threshold=confidence_threshold)

    defect_area = sum(max(0, (d.box.x2 - d.box.x1) * (d.box.y2 - d.box.y1)) for d in defects)
    coverage_pct = round(min(100.0, (defect_area / total_area) * 100.0), 2)

    if len(defects) == 0:
        grade = "NONE"
    elif coverage_pct >= 15.0 or len(defects) >= 4:
        grade = "CRITICAL"
    elif coverage_pct >= 5.0 or len(defects) >= 2:
        grade = "HIGH"
    elif coverage_pct >= 1.5:
        grade = "MEDIUM"
    else:
        grade = "LOW"

    return {
        "success": True,
        "image_size": {"width": w, "height": h},
        "defect_count": len(defects),
        "defect_coverage_pct": coverage_pct,
        "severity_grade": grade,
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
        raw = await f.read()
        img = decode_image_bytes(raw)
        if img is None:
            results.append({"filename": f.filename, "success": False, "error": "Ảnh không hợp lệ"})
            continue
        if enhance_contrast:
            img = enhance_contrast_clahe(img)
        defects, _ = detector.detect(img, conf_threshold=confidence_threshold)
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
