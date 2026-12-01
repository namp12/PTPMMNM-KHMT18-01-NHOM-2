import time
import logging
from typing import Optional
from fastapi import FastAPI, UploadFile, File, Form, HTTPException, status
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
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

detector = SurfaceDefectDetector()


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


@app.get("/v1/classes")
def list_defect_classes():
    """Trả về danh mục các loại khuyết tật bề mặt được hỗ trợ."""
    return {
        "classes": config.DEFECT_CLASSES,
        "count": len(config.DEFECT_CLASSES),
        "model_version": config.MODEL_VERSION
    }


@app.post("/v1/inspect", response_model=InspectResponse)
async def inspect_surface(
    file: UploadFile = File(..., description="File ảnh bề mặt sản phẩm cần kiểm định"),
    product_code: str = Form(..., description="Mã sản phẩm"),
    confidence_threshold: Optional[float] = Form(None, description="Ngưỡng tin cậy (0.05 - 0.99)"),
    enhance_contrast: bool = Form(False, description="Tùy chọn tăng cường tương phản CLAHE")
):
    """
    Endpoint chính tiếp nhận tệp ảnh tải lên (Multipart Form),
    tiền xử lý bằng preprocess.py, suy luận lỗi và trả về JSON kèm ảnh khoanh vùng Base64.
    """
    start_time = time.time()

    if not product_code or not product_code.strip():
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "MISSING_FIELD",
            "product_code",
            "Trường 'product_code' không được để trống."
        )

    if confidence_threshold is not None and not (0.05 <= confidence_threshold <= 0.99):
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "INVALID_RANGE",
            "confidence_threshold",
            "Trường 'confidence_threshold' phải nằm trong khoảng từ 0.05 đến 0.99."
        )

    # Kiểm tra định dạng file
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
        image_bytes = await file.read()
        if len(image_bytes) == 0:
            return _error_response(
                status.HTTP_400_BAD_REQUEST,
                "EMPTY_FILE",
                "file",
                "Tệp ảnh tải lên có kích thước rỗng (0 bytes)."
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
            product_code=product_code.strip(),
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
    except Exception as e:
        logger.error(f"Lỗi xử lý kiểm định: {str(e)}", exc_info=True)
        return _error_response(
            status.HTTP_500_INTERNAL_SERVER_ERROR,
            "INTERNAL_ERROR",
            "server",
            f"Lỗi nội bộ dịch vụ AI: {str(e)}"
        )


@app.post("/v1/inspect-base64", response_model=InspectResponse)
async def inspect_surface_base64(payload: InspectBase64Request):
    """Hỗ trợ kiểm định thông qua chuỗi JSON Base64 (tiện test nhanh bằng curl.exe)."""
    start_time = time.time()

    if not payload.product_code or not payload.product_code.strip():
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "MISSING_FIELD",
            "product_code",
            "Trường 'product_code' không được để trống."
        )

    if payload.confidence_threshold is not None and not (0.05 <= payload.confidence_threshold <= 0.99):
        return _error_response(
            status.HTTP_422_UNPROCESSABLE_ENTITY,
            "INVALID_RANGE",
            "confidence_threshold",
            "Trường 'confidence_threshold' phải nằm trong khoảng từ 0.05 đến 0.99."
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
            product_code=payload.product_code.strip(),
            status=final_status,
            defect_count=defect_count,
            max_confidence=round(max_conf, 4),
            defects=defects,
            annotated_image_base64=annotated_b64,
            model_version=active_model_ver,
            processing_time_ms=processing_time,
            message="Kiểm định bề mặt từ Base64 thành công"
        )
    except Exception as e:
        return _error_response(500, "INTERNAL_ERROR", "image_base64", f"Lỗi giải mã hoặc suy luận ảnh: {str(e)}")
