import os
from pathlib import Path
from pydantic import BaseModel

BASE_DIR = Path(__file__).resolve().parent.parent

class AppConfig(BaseModel):
    APP_NAME: str = "Surface Defect Detection AI Service"
    APP_VERSION: str = "1.0.0"
    MODEL_VERSION: str = "yolov8n-surface-v1"
    
    HOST: str = os.getenv("PYTHON_SERVICE_HOST", "0.0.0.0")
    PORT: int = int(os.getenv("PYTHON_SERVICE_PORT", "8000"))
    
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
