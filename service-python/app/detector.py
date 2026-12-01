import os
import logging
from typing import List, Tuple
import numpy as np

try:
    import cv2
except ImportError:
    cv2 = None

from app.config import config
from app.schemas import BoundingBox, DefectItem

logger = logging.getLogger("detector")

# Bảng màu BGR trực quan theo nhóm lỗi công nghiệp
DEFECT_COLORS_BGR = {
    "crazing": (45, 45, 235),          # Đỏ đậm
    "scratches": (60, 20, 220),        # Đỏ tươi
    "pitted_surface": (0, 125, 255),   # Cam đậm
    "inclusion": (0, 165, 255),        # Cam vàng
    "patches": (200, 130, 30),         # Xanh dương
    "rolled-in_scale": (180, 60, 170), # Tím
}


class SurfaceDefectDetector:
    def __init__(self, model_path: str = None):
        self.model_path = model_path or config.MODEL_PATH
        self.classes = config.DEFECT_CLASSES
        self.yolo_model = None
        self.is_real_yolo = False
        self._initialize_model()

    def _initialize_model(self):
        """Khởi tạo mô hình YOLOv8 hoặc fallback chế độ baseline/heuristic."""
        if os.path.exists(self.model_path):
            try:
                from ultralytics import YOLO
                self.yolo_model = YOLO(self.model_path)
                # Tự động đồng bộ tên lớp từ trọng số best.pt nếu model có khai báo
                model_names = getattr(self.yolo_model, "names", None)
                if isinstance(model_names, dict) and model_names:
                    self.classes = [str(model_names[k]) for k in sorted(model_names.keys())]
                elif isinstance(model_names, list) and model_names:
                    self.classes = [str(x) for x in model_names]

                self.is_real_yolo = True
                logger.info(f"Loaded YOLO model from {self.model_path} with classes: {self.classes}")
                return
            except Exception as e:
                logger.warning(f"Could not load YOLO model from {self.model_path}: {e}")

        logger.info(f"Model file {self.model_path} not found or Ultralytics unavailable. Using OpenCV baseline heuristic.")
        self.is_real_yolo = False

    def detect(self, image: np.ndarray, conf_threshold: float = None) -> Tuple[List[DefectItem], np.ndarray]:
        """
        Nhận diện khuyết tật trên ảnh bề mặt.
        Trả về danh sách DefectItem và ảnh đã vẽ bounding box.
        """
        threshold = conf_threshold if conf_threshold is not None else config.CONFIDENCE_THRESHOLD
        annotated_image = image.copy() if image is not None else None

        if image is None:
            return [], None

        if self.is_real_yolo and self.yolo_model is not None:
            return self._detect_yolo(image, threshold, annotated_image)
        return self._detect_baseline_heuristic(image, threshold, annotated_image)

    def _detect_yolo(self, image: np.ndarray, threshold: float, annotated: np.ndarray) -> Tuple[List[DefectItem], np.ndarray]:
        results = self.yolo_model(image, conf=threshold, iou=config.IOU_THRESHOLD, imgsz=config.IMAGE_SIZE)
        defects: List[DefectItem] = []

        for r in results:
            boxes = r.boxes
            for box in boxes:
                x1, y1, x2, y2 = map(int, box.xyxy[0].tolist())
                conf = float(box.conf[0].item())
                cls_idx = int(box.cls[0].item())
                class_name = self.classes[cls_idx] if cls_idx < len(self.classes) else f"defect_{cls_idx}"

                defect = DefectItem(
                    defect_type=class_name,
                    confidence=round(conf, 4),
                    box=BoundingBox(x1=x1, y1=y1, x2=x2, y2=y2)
                )
                defects.append(defect)
                self._draw_defect_box(annotated, defect)

        return defects, annotated

    def _detect_baseline_heuristic(self, image: np.ndarray, threshold: float, annotated: np.ndarray) -> Tuple[List[DefectItem], np.ndarray]:
        """
        Phương pháp OpenCV baseline khi chưa có file best.pt:
        Phát hiện dị vật hoặc vết xước dựa trên sai khác độ sáng và hình thái contour.
        """
        if cv2 is None:
            return [], annotated

        h, w = image.shape[:2]
        gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)

        blurred = cv2.GaussianBlur(gray, (21, 21), 0)
        diff = cv2.absdiff(gray, blurred)

        _, thresh = cv2.threshold(diff, 30, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        kernel = cv2.getStructuringElement(cv2.MORPH_RECT, (5, 5))
        cleaned = cv2.morphologyEx(thresh, cv2.MORPH_CLOSE, kernel)

        contours, _ = cv2.findContours(cleaned, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        defects: List[DefectItem] = []

        min_area = max(50, int((h * w) * 0.0005))
        for cnt in contours:
            area = cv2.contourArea(cnt)
            if area < min_area or area > (h * w * 0.65):
                continue

            x, y, bw, bh = cv2.boundingRect(cnt)
            aspect_ratio = bw / float(bh) if bh > 0 else 1.0

            if aspect_ratio > 3.0 or aspect_ratio < 0.33:
                defect_type = "scratches"
                conf = 0.82
            elif area < max(400, int((h * w) * 0.005)):
                defect_type = "pitted_surface"
                conf = 0.75
            else:
                defect_type = "inclusion"
                conf = 0.68

            if conf >= threshold:
                defect = DefectItem(
                    defect_type=defect_type,
                    confidence=round(conf, 4),
                    box=BoundingBox(x1=x, y1=y, x2=x + bw, y2=y + bh)
                )
                defects.append(defect)
                self._draw_defect_box(annotated, defect)

        return defects, annotated

    def _draw_defect_box(self, image: np.ndarray, defect: DefectItem):
        """Vẽ khung chữ nhật và nhãn tự động điều chỉnh tỷ lệ theo kích thước ảnh."""
        if cv2 is None or image is None:
            return

        h, w = image.shape[:2]
        scale_factor = max(0.4, min(1.1, max(h, w) / 900.0))
        thickness = max(1, int(round(scale_factor * 2.5)))

        box = defect.box
        color = DEFECT_COLORS_BGR.get(defect.defect_type, (0, 0, 230))
        cv2.rectangle(image, (box.x1, box.y1), (box.x2, box.y2), color, thickness)

        label = f"{defect.defect_type} {defect.confidence:.2f}"
        (tw, th), _ = cv2.getTextSize(label, cv2.FONT_HERSHEY_SIMPLEX, scale_factor, 1)

        label_y1 = max(0, box.y1 - th - 8)
        label_y2 = max(th + 8, box.y1)
        cv2.rectangle(image, (box.x1, label_y1), (min(w - 1, box.x1 + tw + 8), label_y2), color, -1)
        cv2.putText(
            image,
            label,
            (box.x1 + 4, label_y2 - 4),
            cv2.FONT_HERSHEY_SIMPLEX,
            scale_factor,
            (255, 255, 255),
            1,
            cv2.LINE_AA
        )
