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

class InspectBase64Request(BaseModel):
    product_code: str = Field(..., description="Mã nhận diện sản phẩm")
    image_base64: str = Field(..., description="Dữ liệu ảnh dưới dạng Base64 string")
    confidence_threshold: Optional[float] = Field(None, description="Ngưỡng tin cậy (0.05 - 0.99)")
    enhance_contrast: bool = Field(False, description="Tùy chọn tăng cường tương phản CLAHE")
    tiled_inference: bool = Field(False, description="Chế độ quét siêu chi tiết SAHI cho ảnh lớn")

class InspectResponse(BaseModel):
    success: bool = True
    product_code: str
    status: str = Field(..., description="Kết quả phân loại: OK hoặc DEFECT")
    defect_count: int = Field(0, description="Số lượng khuyết tật phát hiện được")
    max_confidence: float = Field(0.0, description="Độ tin cậy cao nhất trong các lỗi")
    defects: List[DefectItem] = []
    annotated_image_base64: Optional[str] = None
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
