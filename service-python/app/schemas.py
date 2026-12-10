from typing import List, Optional
from pydantic import BaseModel, Field

class BoundingBox(BaseModel):
    x1: int = Field(..., description="Tọa độ góc trên bên trái x")
    y1: int = Field(..., description="Tọa độ góc trên bên trái y")
    x2: int = Field(..., description="Tọa độ góc dưới bên phải x")
    y2: int = Field(..., description="Tọa độ góc dưới bên phải y")

class DefectItem(BaseModel):
    defect_type: str = Field(..., description="Tên loại lỗi bề mặt")
    confidence: float = Field(..., description="Độ tin cậy của phát hiện (0.0 - 1.0)")
    box: BoundingBox = Field(..., description="Tọa độ bounding box")

class ImageQualityReport(BaseModel):
    sharpness_score: float = Field(..., description="Độ sắc nét (phương sai Laplacian)")
    mean_brightness: float = Field(..., description="Độ sáng trung bình (0 - 255)")
    contrast_std: float = Field(..., description="Độ tương phản (độ lệch chuẩn mức xám)")
    is_blurry: bool = Field(False, description="Cảnh báo ảnh bị rung/mờ chuyển động")
    lighting_status: str = Field("NORMAL", description="NORMAL | UNDEREXPOSED | OVEREXPOSED | LOW_CONTRAST")
    clahe_applied: bool = Field(False, description="Đã áp dụng cân bằng tương phản cục bộ CLAHE")
    warnings: List[str] = Field(default_factory=list, description="Cảnh báo chất lượng ảnh đầu vào")

class InspectBase64Request(BaseModel):
    product_code: str = Field(..., description="Mã nhận diện sản phẩm")
    image_base64: str = Field(..., description="Dữ liệu ảnh dưới dạng Base64 string")
    confidence_threshold: Optional[float] = Field(None, description="Ngưỡng tin cậy (0.05 - 0.99)")
    enhance_contrast: bool = Field(False, description="Tùy chọn tăng cường tương phản CLAHE")
    tiled_inference: bool = Field(False, description="Chế độ quét siêu chi tiết SAHI cho ảnh lớn")
    use_tta: bool = Field(False, description="Chế độ Test-Time Augmentation 3 góc nhìn + WBF")
    ensemble: bool = Field(False, description="Chế độ Ensemble kết hợp đa mô hình trong models/")
    include_heatmap: bool = Field(False, description="Sinh kèm bản đồ nhiệt giải thích AI (XAI Saliency)")

class InspectResponse(BaseModel):
    success: bool = True
    product_code: str
    status: str = Field(..., description="Kết quả phân loại: OK hoặc DEFECT")
    defect_count: int = Field(0, description="Số lượng khuyết tật phát hiện được")
    max_confidence: float = Field(0.0, description="Độ tin cậy cao nhất trong các lỗi")
    severity_grade: str = Field("NONE", description="Mức độ nghiêm trọng: NONE | LOW | MEDIUM | HIGH | CRITICAL")
    defect_coverage_pct: float = Field(0.0, description="Tỷ lệ diện tích bề mặt bị lỗi (%)")
    recommended_action: str = Field("PASS", description="Khuyến nghị xử lý: PASS | REWORK | SCRAP")
    inference_mode: str = Field("standard", description="Chế độ suy luận: standard | tta | hybrid-sahi | ensemble")
    image_quality: Optional[ImageQualityReport] = Field(None, description="Chẩn đoán chất lượng quang học ảnh đầu vào")
    defects: List[DefectItem] = []
    annotated_image_base64: Optional[str] = None
    saliency_heatmap_base64: Optional[str] = Field(None, description="Ảnh bản đồ nhiệt chú ý khuyết tật (XAI)")
    model_version: str
    processing_time_ms: float
    message: str = "Inspection completed successfully"

class HealthResponse(BaseModel):
    status: str = "healthy"
    app_name: str
    version: str
    model_loaded: bool
    model_path: str
    defect_classes: List[str]
