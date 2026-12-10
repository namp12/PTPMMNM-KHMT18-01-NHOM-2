import os
from pathlib import Path
from typing import List
from pydantic import BaseModel

BASE_DIR = Path(__file__).resolve().parent.parent


def _parse_origins(raw: str) -> List[str]:
    return [o.strip() for o in raw.split(",") if o.strip()]


class AppConfig(BaseModel):
    APP_NAME: str = "Surface Defect Detection AI Service"
    APP_VERSION: str = "1.0.0"
    MODEL_VERSION: str = "yolov8n-surface-v1"

    HOST: str = os.getenv("PYTHON_SERVICE_HOST", "127.0.0.1")
    PORT: int = int(os.getenv("PYTHON_SERVICE_PORT", "8000"))

    # Security configuration
    AI_API_KEY: str = os.getenv("AI_API_KEY", "").strip()
    ALLOWED_ORIGINS: List[str] = _parse_origins(
        os.getenv("ALLOWED_ORIGINS", "http://127.0.0.1:8080,http://localhost:8080")
    )
    MAX_UPLOAD_BYTES: int = int(os.getenv("MAX_UPLOAD_MB", "10")) * 1024 * 1024
    MAX_IMAGE_PIXELS: int = int(os.getenv("MAX_IMAGE_PIXELS", "25000000"))
    RATE_LIMIT_PER_MINUTE: int = int(os.getenv("RATE_LIMIT_PER_MINUTE", "120"))
    MAX_RETRAIN_ZIP_BYTES: int = int(os.getenv("MAX_RETRAIN_ZIP_MB", "100")) * 1024 * 1024
    MAX_RETRAIN_UNZIP_BYTES: int = int(os.getenv("MAX_RETRAIN_UNZIP_MB", "250")) * 1024 * 1024
    MAX_RETRAIN_FILES: int = int(os.getenv("MAX_RETRAIN_FILES", "2000"))
    ENABLE_SWAGGER_DOCS: bool = os.getenv("ENABLE_SWAGGER_DOCS", "true").strip().lower() in ("1", "true", "yes")

    # Model configuration
    MODEL_PATH: str = os.getenv("MODEL_PATH", str(BASE_DIR / "models" / "best.pt"))
    CONFIDENCE_THRESHOLD: float = float(os.getenv("CONFIDENCE_THRESHOLD", "0.45"))
    IOU_THRESHOLD: float = float(os.getenv("IOU_THRESHOLD", "0.50"))
    IMAGE_SIZE: int = int(os.getenv("IMAGE_SIZE", "640"))

    # NEU-DET Surface Defect Classes
    DEFECT_CLASSES: list[str] = [
        "crazing",          # Vết rạn / nứt chân chim
        "inclusion",        # Tạp chất / đốm lạ
        "patches",          # Mảng bám / biến màu
        "pitted_surface",   # Rỗ bề mặt
        "rolled-in_scale",  # Vảy cán / oxit bề mặt
        "scratches"         # Vết cào / xước
    ]


config = AppConfig()
