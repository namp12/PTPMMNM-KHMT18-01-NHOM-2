import base64
import struct
import numpy as np
from typing import Tuple, Optional

try:
    import cv2
except ImportError:
    cv2 = None

from app.config import config


def extract_image_dimensions(image_bytes: bytes) -> Optional[Tuple[int, int]]:
    """Đọc nhanh kích thước (width, height) từ header PNG/BMP/JPEG trước khi giải mã toàn bộ."""
    n = len(image_bytes)
    if n < 16:
        return None

    # PNG: 8-byte signature + 4-byte length + b'IHDR' + width(4B) + height(4B)
    if n >= 24 and image_bytes[:8] == b"\x89PNG\r\n\x1a\n" and image_bytes[12:16] == b"IHDR":
        w, h = struct.unpack("!II", image_bytes[16:24])
        return int(w), int(h)

    # BMP: b'BM' + DIB header at offset 14
    if image_bytes[:2] == b"BM" and n >= 26:
        dib_size = struct.unpack("<I", image_bytes[14:18])[0]
        if dib_size >= 12:
            if dib_size == 12:
                w, h = struct.unpack("<HH", image_bytes[18:22])
            else:
                w, h = struct.unpack("<ii", image_bytes[18:26])
            return abs(int(w)), abs(int(h))

    # JPEG: quét các marker SOF
    if image_bytes[:2] == b"\xff\xd8":
        idx = 2
        sof_markers = {
            0xC0, 0xC1, 0xC2, 0xC3,
            0xC5, 0xC6, 0xC7,
            0xC9, 0xCA, 0xCB,
            0xCD, 0xCE, 0xCF,
        }
        while idx + 4 < n:
            if image_bytes[idx] != 0xFF:
                idx += 1
                continue
            while idx < n and image_bytes[idx] == 0xFF:
                idx += 1
            if idx >= n:
                break
            marker = image_bytes[idx]
            idx += 1
            if marker in (0xD8, 0xD9) or (0xD0 <= marker <= 0xD7):
                continue
            if idx + 2 > n:
                break
            seg_len = struct.unpack("!H", image_bytes[idx:idx + 2])[0]
            if seg_len < 2 or idx + seg_len > n:
                break
            if marker in sof_markers and idx + 7 <= n:
                h, w = struct.unpack("!HH", image_bytes[idx + 3:idx + 7])
                return int(w), int(h)
            idx += seg_len

    return None


def is_within_pixel_limit(image_bytes: bytes, max_pixels: Optional[int] = None) -> bool:
    """Kiểm tra ảnh không vượt ngưỡng điểm ảnh tối đa (chống Decompression Bomb / OOM)."""
    limit = max_pixels if max_pixels is not None else config.MAX_IMAGE_PIXELS
    dims = extract_image_dimensions(image_bytes)
    if dims is None:
        return True
    w, h = dims
    return w > 0 and h > 0 and (w * h) <= limit


def decode_image_bytes(image_bytes: bytes) -> Optional[np.ndarray]:
    """Chuyển đổi mảng bytes thô thành ảnh numpy BGR (OpenCV format) có kiểm soát Pixel Bomb."""
    if cv2 is None or not image_bytes:
        return None
    if not is_within_pixel_limit(image_bytes):
        return None
    nparr = np.frombuffer(image_bytes, np.uint8)
    image = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
    if image is None:
        return None
    h, w = image.shape[:2]
    if h <= 0 or w <= 0 or (h * w) > config.MAX_IMAGE_PIXELS:
        return None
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


def assess_image_quality(image: np.ndarray) -> dict:
    """
    Đánh giá chất lượng quang học ảnh đầu vào (độ sắc nét Laplacian, độ phơi sáng, độ tương phản)
    và đề xuất tự động bật CLAHE khi ảnh thiếu sáng hoặc tương phản thấp.
    """
    if image is None or image.size == 0:
        return {
            "sharpness_score": 0.0,
            "mean_brightness": 0.0,
            "contrast_std": 0.0,
            "is_blurry": False,
            "lighting_status": "NORMAL",
            "auto_clahe_recommended": False,
            "warnings": [],
        }

    if image.ndim == 3:
        if cv2 is not None:
            gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        else:
            gray = np.mean(image, axis=2).astype(np.uint8)
    else:
        gray = image

    gray_f = gray.astype(np.float32)
    mean_b = float(np.mean(gray_f))
    contrast = float(np.std(gray_f))

    if cv2 is not None:
        lap = cv2.Laplacian(gray, cv2.CV_64F)
        sharpness = float(lap.var())
    else:
        # 2D discrete Laplacian bằng NumPy thuần khi không có OpenCV
        if gray_f.shape[0] >= 3 and gray_f.shape[1] >= 3:
            lap_np = (
                gray_f[:-2, 1:-1]
                + gray_f[2:, 1:-1]
                + gray_f[1:-1, :-2]
                + gray_f[1:-1, 2:]
                - 4.0 * gray_f[1:-1, 1:-1]
            )
            sharpness = float(np.var(lap_np))
        else:
            sharpness = 0.0

    warnings = []
    # Chỉ cảnh báo nhòe khi ảnh thực sự có chi tiết (contrast > 3) nhưng biên mờ
    is_blurry = contrast > 3.0 and sharpness < 45.0
    if is_blurry:
        warnings.append("Ảnh có dấu hiệu mờ/rung chuyển động (Laplacian thấp), có thể bỏ sót vết nứt mảnh.")

    lighting_status = "NORMAL"
    auto_clahe = False
    if mean_b < 60.0:
        lighting_status = "UNDEREXPOSED"
        auto_clahe = True
        warnings.append("Ảnh thiếu sáng (Underexposed) — đã tự động kích hoạt tăng cường tương phản CLAHE.")
    elif mean_b > 220.0:
        lighting_status = "OVEREXPOSED"
        warnings.append("Ảnh bị lóa/cháy sáng (Overexposed) — nên giảm cường độ đèn chiếu bề mặt.")
    elif 3.0 < contrast < 24.0:
        lighting_status = "LOW_CONTRAST"
        auto_clahe = True
        warnings.append("Độ tương phản bề mặt thấp — đã tự động kích hoạt CLAHE để làm nổi bật khuyết tật.")

    return {
        "sharpness_score": round(sharpness, 2),
        "mean_brightness": round(mean_b, 2),
        "contrast_std": round(contrast, 2),
        "is_blurry": is_blurry,
        "lighting_status": lighting_status,
        "auto_clahe_recommended": auto_clahe,
        "warnings": warnings,
    }
