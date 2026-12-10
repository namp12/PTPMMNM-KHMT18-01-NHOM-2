import base64
import numpy as np
from typing import Tuple, Optional

try:
    import cv2
except ImportError:
    cv2 = None

def decode_image_bytes(image_bytes: bytes) -> Optional[np.ndarray]:
    """Chuyển đổi mảng bytes thô thành ảnh numpy BGR (OpenCV format)."""
    if cv2 is None:
        return None
    nparr = np.frombuffer(image_bytes, np.uint8)
    image = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
    return image

def decode_base64_image(base64_str: str) -> Optional[np.ndarray]:
    """Giải mã chuỗi Base64 thành ảnh numpy BGR."""
    if not base64_str:
        return None
    if "," in base64_str:
        base64_str = base64_str.split(",", 1)[1]
    try:
        image_bytes = base64.b64decode(base64_str, validate=False)
    except Exception:
        return None
    return decode_image_bytes(image_bytes)

def encode_image_to_bytes(image: np.ndarray, format: str = ".jpg") -> bytes:
    """Mã hóa ảnh numpy thành bytes JPEG hoặc PNG."""
    if cv2 is None:
        return b""
    success, buffer = cv2.imencode(format, image)
    if not success:
        raise ValueError("Failed to encode image")
    return buffer.tobytes()

def encode_image_to_base64(image: np.ndarray) -> str:
    """Mã hóa ảnh numpy thành chuỗi Base64 JPEG."""
    img_bytes = encode_image_to_bytes(image, ".jpg")
    return base64.b64encode(img_bytes).decode("utf-8")

def enhance_contrast_clahe(image: np.ndarray) -> np.ndarray:
    """Tăng cường độ tương phản cục bộ bằng CLAHE để phát hiện vết nứt/xước rõ hơn."""
    if cv2 is None or image is None:
        return image
    lab = cv2.cvtColor(image, cv2.COLOR_BGR2LAB)
    l, a, b = cv2.split(lab)
    clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
    cl = clahe.apply(l)
    limg = cv2.merge((cl, a, b))
    enhanced = cv2.cvtColor(limg, cv2.COLOR_LAB2BGR)
    return enhanced
