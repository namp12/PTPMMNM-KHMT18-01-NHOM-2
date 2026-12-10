import os
import logging
import threading
from typing import Dict, List, Optional, Tuple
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
        self.classes = list(config.DEFECT_CLASSES)
        self.yolo_model = None
        self.is_real_yolo = False
        self._lock = threading.RLock()
        self._initialize_model()

    def _initialize_model(self):
        """Khởi tạo mô hình YOLOv8 hoặc fallback chế độ baseline/heuristic."""
        with self._lock:
            if os.path.exists(self.model_path):
                try:
                    from ultralytics import YOLO
                    model = YOLO(self.model_path)
                    # Tự động đồng bộ tên lớp từ trọng số best.pt nếu model có khai báo
                    model_names = getattr(model, "names", None)
                    classes = list(config.DEFECT_CLASSES)
                    if isinstance(model_names, dict) and model_names:
                        classes = [str(model_names[k]) for k in sorted(model_names.keys())]
                    elif isinstance(model_names, list) and model_names:
                        classes = [str(x) for x in model_names]

                    self.yolo_model = model
                    self.classes = classes
                    self.is_real_yolo = True
                    logger.info(f"Loaded YOLO model from {self.model_path} with classes: {self.classes}")
                    return
                except Exception as e:
                    logger.warning(f"Could not load YOLO model from {self.model_path}: {e}")

            logger.info(f"Model file {self.model_path} not found or Ultralytics unavailable. Using OpenCV baseline heuristic.")
            self.yolo_model = None
            self.classes = list(config.DEFECT_CLASSES)
            self.is_real_yolo = False

    def reload(self, model_path: str) -> bool:
        """Nạp nóng trọng số YOLOv8 mới một cách an toàn luồng (thread-safe)."""
        with self._lock:
            self.model_path = model_path
            self._initialize_model()
            return self.is_real_yolo

    def detect(self, image: np.ndarray, conf_threshold: float = None) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        """
        Nhận diện khuyết tật trên ảnh bề mặt.
        Trả về danh sách DefectItem và ảnh đã vẽ bounding box.
        """
        if image is None:
            return [], None

        threshold = conf_threshold if conf_threshold is not None else config.CONFIDENCE_THRESHOLD
        annotated_image = image.copy()

        with self._lock:
            is_yolo = self.is_real_yolo and self.yolo_model is not None

        if is_yolo:
            return self._detect_yolo(image, threshold, annotated_image)
        return self._detect_baseline_heuristic(image, threshold, annotated_image)

    @staticmethod
    def _iou(a: BoundingBox, b: BoundingBox) -> float:
        ix1, iy1 = max(a.x1, b.x1), max(a.y1, b.y1)
        ix2, iy2 = min(a.x2, b.x2), min(a.y2, b.y2)
        inter = max(0, ix2 - ix1) * max(0, iy2 - iy1)
        if inter == 0:
            return 0.0
        area_a = max(1, (a.x2 - a.x1) * (a.y2 - a.y1))
        area_b = max(1, (b.x2 - b.x1) * (b.y2 - b.y1))
        return inter / float(area_a + area_b - inter)

    def _nms_defects(self, defects: List[DefectItem], iou_thresh: float = 0.45) -> List[DefectItem]:
        """Class-aware Non-Maximum Suppression sử dụng NumPy vector hóa theo từng nhóm lỗi."""
        if len(defects) <= 1:
            return list(defects)

        grouped: Dict[str, List[DefectItem]] = {}
        for d in defects:
            grouped.setdefault(d.defect_type, []).append(d)

        kept: List[DefectItem] = []
        for items in grouped.values():
            if len(items) == 1:
                kept.append(items[0])
                continue

            boxes = np.array(
                [[d.box.x1, d.box.y1, d.box.x2, d.box.y2] for d in items],
                dtype=np.float32,
            )
            scores = np.array([d.confidence for d in items], dtype=np.float32)

            x1, y1, x2, y2 = boxes[:, 0], boxes[:, 1], boxes[:, 2], boxes[:, 3]
            areas = np.maximum(1.0, (x2 - x1) * (y2 - y1))
            order = scores.argsort()[::-1]

            while order.size > 0:
                i = int(order[0])
                kept.append(items[i])
                if order.size == 1:
                    break

                rest = order[1:]
                xx1 = np.maximum(x1[i], x1[rest])
                yy1 = np.maximum(y1[i], y1[rest])
                xx2 = np.minimum(x2[i], x2[rest])
                yy2 = np.minimum(y2[i], y2[rest])

                inter = np.maximum(0.0, xx2 - xx1) * np.maximum(0.0, yy2 - yy1)
                iou = inter / (areas[i] + areas[rest] - inter + 1e-6)
                order = rest[iou < iou_thresh]

        kept.sort(key=lambda d: d.confidence, reverse=True)
        return kept

    @staticmethod
    def _generate_tiles(h: int, w: int, tile_size: int, overlap: float) -> List[Tuple[int, int, int, int]]:
        """Sinh danh sách tọa độ tile (x0, y0, x1, y1) không trùng lặp, phủ kín toàn bộ ảnh."""
        safe_tile = max(64, int(tile_size))
        safe_overlap = min(max(float(overlap), 0.0), 0.75)
        stride = max(1, int(safe_tile * (1.0 - safe_overlap)))

        ys: List[Tuple[int, int]] = []
        for y0 in range(0, h, stride):
            y1 = min(h, y0 + safe_tile)
            y0_adj = max(0, y1 - safe_tile)
            if not ys or ys[-1] != (y0_adj, y1):
                ys.append((y0_adj, y1))
            if y1 == h:
                break

        xs: List[Tuple[int, int]] = []
        for x0 in range(0, w, stride):
            x1 = min(w, x0 + safe_tile)
            x0_adj = max(0, x1 - safe_tile)
            if not xs or xs[-1] != (x0_adj, x1):
                xs.append((x0_adj, x1))
            if x1 == w:
                break

        return [(x0, y0, x1, y1) for (y0, y1) in ys for (x0, x1) in xs]

    def detect_tiled(
        self,
        image: np.ndarray,
        conf_threshold: float = None,
        tile_size: int = 640,
        overlap: float = 0.2,
        batch_size: int = 8,
    ) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        """SAHI-style Tiled Inference theo batch cho ảnh độ phân giải lớn để bắt lỗi siêu nhỏ."""
        if image is None:
            return [], None

        h, w = image.shape[:2]
        with self._lock:
            is_yolo = self.is_real_yolo and self.yolo_model is not None

        if max(h, w) <= tile_size or not is_yolo:
            return self.detect(image, conf_threshold)

        threshold = conf_threshold if conf_threshold is not None else config.CONFIDENCE_THRESHOLD
        coords = self._generate_tiles(h, w, tile_size, overlap)
        all_defects: List[DefectItem] = []

        # Chạy suy luận theo batch trên các tile read-only (không vẽ đè lên ảnh gốc)
        safe_batch = max(1, int(batch_size))
        for start in range(0, len(coords), safe_batch):
            chunk_coords = coords[start:start + safe_batch]
            tile_batch = [image[y0:y1, x0:x1] for (x0, y0, x1, y1) in chunk_coords]
            with self._lock:
                results = self.yolo_model(
                    tile_batch,
                    conf=threshold,
                    iou=config.IOU_THRESHOLD,
                    imgsz=config.IMAGE_SIZE,
                    verbose=False,
                )
                classes_snapshot = list(self.classes)

            for (x0, y0, _, _), r in zip(chunk_coords, results):
                boxes = getattr(r, "boxes", None)
                if boxes is None:
                    continue
                for box in boxes:
                    bx1, by1, bx2, by2 = map(int, box.xyxy[0].tolist())
                    conf = float(box.conf[0].item())
                    cls_idx = int(box.cls[0].item())
                    class_name = classes_snapshot[cls_idx] if cls_idx < len(classes_snapshot) else f"defect_{cls_idx}"

                    gx1 = max(0, min(w, bx1 + x0))
                    gy1 = max(0, min(h, by1 + y0))
                    gx2 = max(0, min(w, bx2 + x0))
                    gy2 = max(0, min(h, by2 + y0))
                    if gx2 <= gx1 or gy2 <= gy1:
                        continue

                    all_defects.append(
                        DefectItem(
                            defect_type=class_name,
                            confidence=round(conf, 4),
                            box=BoundingBox(x1=gx1, y1=gy1, x2=gx2, y2=gy2),
                        )
                    )

        merged = self._nms_defects(all_defects, iou_thresh=config.IOU_THRESHOLD)
        annotated = image.copy()
        for d in merged:
            self._draw_defect_box(annotated, d)
        return merged, annotated

    def _detect_yolo(
        self,
        image: np.ndarray,
        threshold: float,
        annotated: Optional[np.ndarray],
    ) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        with self._lock:
            results = self.yolo_model(
                image,
                conf=threshold,
                iou=config.IOU_THRESHOLD,
                imgsz=config.IMAGE_SIZE,
                verbose=False,
            )
            classes_snapshot = list(self.classes)

        h, w = image.shape[:2]
        defects: List[DefectItem] = []

        for r in results:
            boxes = getattr(r, "boxes", None)
            if boxes is None:
                continue
            for box in boxes:
                x1, y1, x2, y2 = map(int, box.xyxy[0].tolist())
                x1, y1 = max(0, min(w, x1)), max(0, min(h, y1))
                x2, y2 = max(0, min(w, x2)), max(0, min(h, y2))
                if x2 <= x1 or y2 <= y1:
                    continue

                conf = float(box.conf[0].item())
                cls_idx = int(box.cls[0].item())
                class_name = classes_snapshot[cls_idx] if cls_idx < len(classes_snapshot) else f"defect_{cls_idx}"

                defect = DefectItem(
                    defect_type=class_name,
                    confidence=round(conf, 4),
                    box=BoundingBox(x1=x1, y1=y1, x2=x2, y2=y2)
                )
                defects.append(defect)
                self._draw_defect_box(annotated, defect)

        return defects, annotated

    def _detect_baseline_heuristic(
        self,
        image: np.ndarray,
        threshold: float,
        annotated: Optional[np.ndarray],
    ) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        """
        Phương pháp OpenCV baseline khi chưa có file best.pt:
        Phát hiện dị vật hoặc vết xước dựa trên sai khác độ sáng cục bộ và hình thái contour.
        """
        if cv2 is None:
            return [], annotated

        h, w = image.shape[:2]
        gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)

        blurred = cv2.GaussianBlur(gray, (15, 15), 0)
        diff = cv2.absdiff(gray, blurred)

        # Otsu trong OpenCV bỏ qua tham số thresh đầu vào; cần đặt sàn tối thiểu để tránh bắt nhiễu nền sạch
        otsu_val, _ = cv2.threshold(diff, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        effective_thresh = max(25.0, float(otsu_val))
        _, thresh = cv2.threshold(diff, effective_thresh, 255, cv2.THRESH_BINARY)

        kernel = cv2.getStructuringElement(cv2.MORPH_RECT, (3, 3))
        cleaned = cv2.morphologyEx(thresh, cv2.MORPH_OPEN, kernel)
        cleaned = cv2.morphologyEx(cleaned, cv2.MORPH_CLOSE, kernel)

        contours, _ = cv2.findContours(cleaned, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        raw_defects: List[DefectItem] = []

        img_area = h * w
        min_area = max(50, int(img_area * 0.0005))
        max_area = img_area * 0.65

        for cnt in contours:
            area = cv2.contourArea(cnt)
            if area < min_area or area > max_area:
                continue

            x, y, bw, bh = cv2.boundingRect(cnt)
            aspect_ratio = bw / float(bh) if bh > 0 else 1.0

            # Tính điểm tin cậy động dựa trên độ tương phản cục bộ trong ROI
            roi_diff = diff[y:y + bh, x:x + bw]
            contrast_strength = float(np.mean(roi_diff)) / 100.0 if roi_diff.size > 0 else 0.0
            contrast_bonus = min(0.22, max(0.0, contrast_strength * 0.25))

            if aspect_ratio > 3.0 or aspect_ratio < 0.33:
                defect_type = "scratches"
                base_conf = 0.68
            elif area < max(400, int(img_area * 0.005)):
                defect_type = "pitted_surface"
                base_conf = 0.62
            else:
                defect_type = "inclusion"
                base_conf = 0.56

            conf = min(0.95, base_conf + contrast_bonus)
            if conf >= threshold:
                raw_defects.append(
                    DefectItem(
                        defect_type=defect_type,
                        confidence=round(conf, 4),
                        box=BoundingBox(x1=x, y1=y, x2=x + bw, y2=y + bh),
                    )
                )

        defects = self._nms_defects(raw_defects, iou_thresh=config.IOU_THRESHOLD)
        for defect in defects:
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
