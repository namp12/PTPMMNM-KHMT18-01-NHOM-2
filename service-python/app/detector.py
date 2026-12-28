import os
import logging
import threading
from typing import Dict, List, Optional, Sequence, Tuple
import numpy as np

try:
    import cv2
except ImportError:
    cv2 = None

from app.config import config
from app.schemas import BoundingBox, DefectItem

logger = logging.getLogger("detector")

# Bảng màu BGR trực quan cho toàn bộ 15 lớp khuyết tật công nghiệp (NEU-DET + GC10-DET)
DEFECT_COLORS_BGR = {
    "crazing": (45, 45, 235),          # Đỏ đậm
    "scratches": (60, 20, 220),        # Đỏ tươi
    "pitted_surface": (0, 125, 255),   # Cam đậm
    "inclusion": (0, 165, 255),        # Cam vàng
    "inclusion_gc10": (0, 180, 240),   # Vàng hổ phách
    "patches": (200, 130, 30),         # Xanh dương
    "rolled-in_scale": (180, 60, 170), # Tím
    "rolled_in_scale": (180, 60, 170), # Tím (alias)
    "crease": (140, 190, 20),          # Xanh lục vàng
    "crescent_gap": (50, 50, 250),     # Đỏ cảnh báo
    "oil_spot": (30, 170, 120),        # Xanh rêu
    "punching": (90, 30, 240),         # Hồng đậm
    "punching_hole": (90, 30, 240),    # Hồng đậm (alias)
    "rolled_pit": (0, 105, 235),       # Cam đỏ
    "silk_spot": (210, 165, 40),       # Xanh lam sáng
    "waist_folding": (160, 90, 210),   # Tím hồng
    "water_spot": (225, 185, 50),      # Xanh ngọc
    "welding_line": (40, 140, 255),    # Cam sáng
}

# Hệ số nhạy thích ứng theo độ khó từng lớp (giúp bắt các lỗi vi mô như crazing, rolled_pit)
CLASS_SENSITIVITY_MULTIPLIERS: Dict[str, float] = {
    "crazing": 0.78,
    "rolled_pit": 0.76,
    "silk_spot": 0.82,
    "crease": 0.85,
    "rolled-in_scale": 0.88,
    "rolled_in_scale": 0.88,
}

# Đồng nhất tên lớp khi chạy Ensemble đa mô hình (best.pt + best_gc10.pt)
ENSEMBLE_CLASS_ALIASES: Dict[str, str] = {
    "rolled_in_scale": "rolled-in_scale",
    "punching": "punching_hole",
    "inclusion_gc10": "inclusion",
}


class SurfaceDefectDetector:
    def __init__(self, model_path: str = None):
        self.model_path = model_path or config.MODEL_PATH
        self.classes = list(config.DEFECT_CLASSES)
        self.yolo_model = None
        self.is_real_yolo = False
        self.device = "cpu"
        self._lock = threading.RLock()
        self._initialize_model()

    @staticmethod
    def _detect_compute_device() -> str:
        try:
            import torch
            if torch.cuda.is_available():
                return "cuda:0"
            if hasattr(torch.backends, "mps") and torch.backends.mps.is_available():
                return "mps"
        except Exception:
            pass
        return "cpu"

    def _initialize_model(self):
        """Khởi tạo mô hình YOLOv8 (tự động chọn GPU/CPU & warmup) hoặc fallback chế độ OpenCV đa đặc trưng."""
        with self._lock:
            if os.path.exists(self.model_path):
                try:
                    from ultralytics import YOLO
                    self.device = self._detect_compute_device()
                    model = YOLO(self.model_path)
                    try:
                        model.to(self.device)
                    except Exception:
                        self.device = "cpu"

                    model_names = getattr(model, "names", None)
                    classes = list(config.DEFECT_CLASSES)
                    if isinstance(model_names, dict) and model_names:
                        classes = [str(model_names[k]) for k in sorted(model_names.keys())]
                    elif isinstance(model_names, list) and model_names:
                        classes = [str(x) for x in model_names]

                    # Warmup tensor giả để triệt tiêu độ trễ cold-start ở request đầu tiên
                    try:
                        dummy = np.zeros((320, 320, 3), dtype=np.uint8)
                        model(dummy, conf=0.5, iou=0.5, imgsz=320, verbose=False)
                    except Exception:
                        pass

                    self.yolo_model = model
                    self.classes = classes
                    self.is_real_yolo = True
                    logger.info(f"Loaded YOLO model from {self.model_path} on {self.device} with classes: {self.classes}")
                    return
                except Exception as e:
                    logger.warning(f"Could not load YOLO model from {self.model_path}: {e}")

            logger.info(f"Model file {self.model_path} not found or Ultralytics unavailable. Using OpenCV multi-feature baseline.")
            self.yolo_model = None
            self.classes = list(config.DEFECT_CLASSES)
            self.is_real_yolo = False
            self.device = "cpu"

    def reload(self, model_path: str) -> bool:
        """Nạp nóng trọng số YOLOv8 mới một cách an toàn luồng (thread-safe)."""
        with self._lock:
            self.model_path = model_path
            self._initialize_model()
            return self.is_real_yolo

    def detect(
        self,
        image: np.ndarray,
        conf_threshold: float = None,
        use_tta: bool = False,
    ) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        """
        Nhận diện khuyết tật trên ảnh bề mặt (hỗ trợ Test-Time Augmentation khi bật use_tta=True).
        Trả về danh sách DefectItem và ảnh đã vẽ bounding box.
        """
        if image is None:
            return [], None

        threshold = conf_threshold if conf_threshold is not None else config.CONFIDENCE_THRESHOLD
        with self._lock:
            is_yolo = self.is_real_yolo and self.yolo_model is not None

        if is_yolo:
            if use_tta:
                return self.detect_tta(image, conf_threshold=threshold)
            annotated_image = image.copy()
            return self._detect_yolo(image, threshold, annotated_image)

        annotated_image = image.copy()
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

    @staticmethod
    def _ios(a: BoundingBox, b: BoundingBox) -> float:
        """Intersection-over-Smaller-Area (IOS): phát hiện mảnh box con nằm gọn trong box lớn ở biên tile."""
        ix1, iy1 = max(a.x1, b.x1), max(a.y1, b.y1)
        ix2, iy2 = min(a.x2, b.x2), min(a.y2, b.y2)
        inter = max(0, ix2 - ix1) * max(0, iy2 - iy1)
        if inter == 0:
            return 0.0
        area_a = max(1, (a.x2 - a.x1) * (a.y2 - a.y1))
        area_b = max(1, (b.x2 - b.x1) * (b.y2 - b.y1))
        return inter / float(min(area_a, area_b))

    def _nms_defects(
        self,
        defects: List[DefectItem],
        iou_thresh: float = 0.45,
        ios_thresh: float = 0.88,
    ) -> List[DefectItem]:
        """Class-aware Vectorized NMS kết hợp triệt tiêu box lồng nhau (IOS containment)."""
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
                ios = inter / (np.minimum(areas[i], areas[rest]) + 1e-6)
                order = rest[(iou < iou_thresh) & (ios < ios_thresh)]

        kept.sort(key=lambda d: d.confidence, reverse=True)
        return kept

    def _wbf_defects(
        self,
        defects: List[DefectItem],
        iou_thresh: float = 0.45,
        ios_thresh: float = 0.82,
        consensus_boost: float = 0.025,
    ) -> List[DefectItem]:
        """
        Weighted Box Fusion (WBF) + Containment Merging cho TTA, Hybrid SAHI và Multi-Model Ensemble:
        Hợp nhất tọa độ theo trọng số độ tin cậy thay vì chỉ vứt bỏ box lân cận như NMS cứng.
        """
        if len(defects) <= 1:
            return list(defects)

        grouped: Dict[str, List[DefectItem]] = {}
        for d in defects:
            grouped.setdefault(d.defect_type, []).append(d)

        fused_all: List[DefectItem] = []
        for cls_name, items in grouped.items():
            ordered = sorted(items, key=lambda d: d.confidence, reverse=True)
            clusters: List[List[DefectItem]] = []
            anchors: List[BoundingBox] = []

            for cand in ordered:
                matched_idx = -1
                best_score = -1.0
                for idx, anchor in enumerate(anchors):
                    iou_val = self._iou(cand.bbox if hasattr(cand, "bbox") else cand.box, anchor)
                    ios_val = self._ios(cand.box, anchor)
                    if iou_val >= iou_thresh or ios_val >= ios_thresh:
                        score = max(iou_val, ios_val * 0.9)
                        if score > best_score:
                            best_score = score
                            matched_idx = idx

                if matched_idx == -1:
                    clusters.append([cand])
                    anchors.append(BoundingBox(x1=cand.box.x1, y1=cand.box.y1, x2=cand.box.x2, y2=cand.box.y2))
                else:
                    clusters[matched_idx].append(cand)
                    cluster = clusters[matched_idx]
                    weights = np.array([max(1e-3, c.confidence) for c in cluster], dtype=np.float64)
                    w_sum = float(np.sum(weights))
                    wx1 = int(round(sum(w * c.box.x1 for w, c in zip(weights, cluster)) / w_sum))
                    wy1 = int(round(sum(w * c.box.y1 for w, c in zip(weights, cluster)) / w_sum))
                    wx2 = int(round(sum(w * c.box.x2 for w, c in zip(weights, cluster)) / w_sum))
                    wy2 = int(round(sum(w * c.box.y2 for w, c in zip(weights, cluster)) / w_sum))
                    # Nếu có mảnh cắt ở biên tile (IOS cao), mở rộng nhẹ về bao biên hợp nhất
                    if self._ios(cand.box, anchors[matched_idx]) >= ios_thresh:
                        wx1 = min(wx1, cand.box.x1, anchors[matched_idx].x1)
                        wy1 = min(wy1, cand.box.y1, anchors[matched_idx].y1)
                        wx2 = max(wx2, cand.box.x2, anchors[matched_idx].x2)
                        wy2 = max(wy2, cand.box.y2, anchors[matched_idx].y2)
                    anchors[matched_idx] = BoundingBox(x1=wx1, y1=wy1, x2=max(wx1 + 1, wx2), y2=max(wy1 + 1, wy2))

            for cluster, anchor in zip(clusters, anchors):
                top_conf = max(c.confidence for c in cluster)
                boost = consensus_boost * min(3, len(cluster) - 1) if len(cluster) > 1 else 0.0
                final_conf = round(min(0.99, top_conf + boost), 4)
                fused_all.append(
                    DefectItem(
                        defect_type=cls_name,
                        confidence=final_conf,
                        box=anchor,
                    )
                )

        fused_all.sort(key=lambda d: d.confidence, reverse=True)
        return fused_all

    @staticmethod
    def _is_specular_glare_artifact(image: np.ndarray, x1: int, y1: int, x2: int, y2: int) -> bool:
        """
        Phát hiện đốm lóa đèn xưởng phản chiếu gương (Specular Glare) trên tấm nhôm/thép nhẵn:
        Độ chói cực cao (V > 246), bão hòa màu gần bằng 0 (S < 14) và bên trong phẳng không có vân nứt.
        """
        if cv2 is None or image is None or image.ndim != 3:
            return False
        roi = image[y1:y2, x1:x2]
        if roi.size == 0 or roi.shape[0] < 6 or roi.shape[1] < 6:
            return False
        hsv = cv2.cvtColor(roi, cv2.COLOR_BGR2HSV)
        mean_s = float(np.mean(hsv[:, :, 1]))
        mean_v = float(np.mean(hsv[:, :, 2]))
        if mean_v < 246.0 or mean_s > 14.0:
            return False
        gray_roi = hsv[:, :, 2].astype(np.float32)
        gx = cv2.Sobel(gray_roi, cv2.CV_32F, 1, 0, ksize=3)
        gy = cv2.Sobel(gray_roi, cv2.CV_32F, 0, 1, ksize=3)
        internal_grad = float(np.mean(cv2.magnitude(gx, gy)))
        return internal_grad < 18.0

    def _effective_class_threshold(self, class_name: str, base_threshold: float) -> float:
        mult = CLASS_SENSITIVITY_MULTIPLIERS.get(class_name, 1.0)
        return max(0.05, round(base_threshold * mult, 4))

    def _extract_yolo_boxes(
        self,
        result_obj,
        classes_snapshot: List[str],
        base_threshold: float,
        img_w: int,
        img_h: int,
        offset_x: int = 0,
        offset_y: int = 0,
        source_image: Optional[np.ndarray] = None,
    ) -> List[DefectItem]:
        boxes = getattr(result_obj, "boxes", None)
        if boxes is None:
            return []

        extracted: List[DefectItem] = []
        for box in boxes:
            bx1, by1, bx2, by2 = map(int, box.xyxy[0].tolist())
            gx1 = max(0, min(img_w, bx1 + offset_x))
            gy1 = max(0, min(img_h, by1 + offset_y))
            gx2 = max(0, min(img_w, bx2 + offset_x))
            gy2 = max(0, min(img_h, by2 + offset_y))
            if gx2 <= gx1 or gy2 <= gy1:
                continue

            conf = float(box.conf[0].item())
            cls_idx = int(box.cls[0].item())
            class_name = classes_snapshot[cls_idx] if cls_idx < len(classes_snapshot) else f"defect_{cls_idx}"

            # Giảm trọng số nếu vùng dự đoán chỉ là vệt lóa đèn phản chiếu gương
            if source_image is not None and class_name in ("inclusion", "patches", "oil_spot", "water_spot"):
                if self._is_specular_glare_artifact(source_image, gx1, gy1, gx2, gy2):
                    conf *= 0.62

            if conf < self._effective_class_threshold(class_name, base_threshold):
                continue

            extracted.append(
                DefectItem(
                    defect_type=class_name,
                    confidence=round(conf, 4),
                    box=BoundingBox(x1=gx1, y1=gy1, x2=gx2, y2=gy2),
                )
            )
        return extracted

    def detect_tta(
        self,
        image: np.ndarray,
        conf_threshold: float = None,
    ) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        """
        Test-Time Augmentation (TTA): Suy luận batch trên 3 góc nhìn bất biến hướng [Gốc, Lật ngang, Lật dọc]
        và hợp nhất tọa độ bằng Weighted Box Fusion (WBF) để tăng Recall cho vết nứt mảnh.
        """
        if image is None:
            return [], None

        threshold = conf_threshold if conf_threshold is not None else config.CONFIDENCE_THRESHOLD
        with self._lock:
            is_yolo = self.is_real_yolo and self.yolo_model is not None

        if not is_yolo:
            return self.detect(image, conf_threshold=threshold, use_tta=False)

        h, w = image.shape[:2]
        img_hflip = np.fliplr(image) if cv2 is None else cv2.flip(image, 1)
        img_vflip = np.flipud(image) if cv2 is None else cv2.flip(image, 0)
        query_conf = max(0.08, round(threshold * 0.75, 4))

        with self._lock:
            results = self.yolo_model(
                [image, img_hflip, img_vflip],
                conf=query_conf,
                iou=config.IOU_THRESHOLD,
                imgsz=config.IMAGE_SIZE,
                verbose=False,
            )
            classes_snapshot = list(self.classes)

        candidates: List[DefectItem] = []
        if len(results) >= 1:
            candidates.extend(self._extract_yolo_boxes(results[0], classes_snapshot, threshold, w, h, source_image=image))
        if len(results) >= 2:
            for d in self._extract_yolo_boxes(results[1], classes_snapshot, threshold, w, h):
                nx1, nx2 = max(0, w - d.box.x2), min(w, w - d.box.x1)
                if nx2 > nx1:
                    candidates.append(
                        DefectItem(
                            defect_type=d.defect_type,
                            confidence=d.confidence,
                            box=BoundingBox(x1=nx1, y1=d.box.y1, x2=nx2, y2=d.box.y2),
                        )
                    )
        if len(results) >= 3:
            for d in self._extract_yolo_boxes(results[2], classes_snapshot, threshold, w, h):
                ny1, ny2 = max(0, h - d.box.y2), min(h, h - d.box.y1)
                if ny2 > ny1:
                    candidates.append(
                        DefectItem(
                            defect_type=d.defect_type,
                            confidence=d.confidence,
                            box=BoundingBox(x1=d.box.x1, y1=ny1, x2=d.box.x2, y2=ny2),
                        )
                    )

        merged = self._wbf_defects(candidates, iou_thresh=config.IOU_THRESHOLD, consensus_boost=0.025)
        annotated = image.copy()
        for d in merged:
            self._draw_defect_box(annotated, d)
        return merged, annotated

    def detect_ensemble(
        self,
        image: np.ndarray,
        peer_detectors: Sequence["SurfaceDefectDetector"],
        conf_threshold: float = None,
    ) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        """
        Multi-Model Ensemble (ví dụ kết hợp best.pt 15 lớp + best_gc10.pt 10 lớp):
        Đồng nhất tên lớp khuyết tật và hợp nhất hộp giới hạn bằng Weighted Box Fusion.
        """
        if image is None:
            return [], None

        threshold = conf_threshold if conf_threshold is not None else config.CONFIDENCE_THRESHOLD
        models = [self] + [d for d in peer_detectors if d is not None and d is not self]
        pooled: List[DefectItem] = []

        for det in models:
            items, _ = det.detect(image, conf_threshold=threshold, use_tta=False)
            for item in items:
                canonical_cls = ENSEMBLE_CLASS_ALIASES.get(item.defect_type, item.defect_type)
                pooled.append(
                    DefectItem(
                        defect_type=canonical_cls,
                        confidence=item.confidence,
                        box=BoundingBox(x1=item.box.x1, y1=item.box.y1, x2=item.box.x2, y2=item.box.y2),
                    )
                )

        fused = self._wbf_defects(pooled, iou_thresh=config.IOU_THRESHOLD, consensus_boost=0.03)
        annotated = image.copy()
        for d in fused:
            self._draw_defect_box(annotated, d)
        return fused, annotated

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
        include_full_frame: bool = False,
    ) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        """
        SAHI-style Tiled Inference theo batch cho ảnh độ phân giải lớn:
        Hỗ trợ kết hợp Full-Frame Global Context + Overlapping Tiles và gộp hộp bằng WBF/NMS.
        """
        if image is None:
            return [], None

        h, w = image.shape[:2]
        with self._lock:
            is_yolo = self.is_real_yolo and self.yolo_model is not None

        if max(h, w) <= tile_size or not is_yolo:
            return self.detect(image, conf_threshold)

        threshold = conf_threshold if conf_threshold is not None else config.CONFIDENCE_THRESHOLD
        query_conf = max(0.08, round(threshold * 0.75, 4))
        coords = self._generate_tiles(h, w, tile_size, overlap)
        all_defects: List[DefectItem] = []

        if include_full_frame:
            full_defects, _ = self._detect_yolo(image, threshold, None)
            all_defects.extend(full_defects)

        safe_batch = max(1, int(batch_size))
        for start in range(0, len(coords), safe_batch):
            chunk_coords = coords[start:start + safe_batch]
            tile_batch = [image[y0:y1, x0:x1] for (x0, y0, x1, y1) in chunk_coords]
            with self._lock:
                results = self.yolo_model(
                    tile_batch,
                    conf=query_conf,
                    iou=config.IOU_THRESHOLD,
                    imgsz=config.IMAGE_SIZE,
                    verbose=False,
                )
                classes_snapshot = list(self.classes)

            for (x0, y0, _, _), r in zip(chunk_coords, results):
                all_defects.extend(
                    self._extract_yolo_boxes(
                        r,
                        classes_snapshot,
                        threshold,
                        w,
                        h,
                        offset_x=x0,
                        offset_y=y0,
                        source_image=image,
                    )
                )

        if include_full_frame:
            merged = self._wbf_defects(all_defects, iou_thresh=config.IOU_THRESHOLD, consensus_boost=0.02)
        else:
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
        query_conf = max(0.08, round(threshold * 0.75, 4))
        with self._lock:
            results = self.yolo_model(
                image,
                conf=query_conf,
                iou=config.IOU_THRESHOLD,
                imgsz=config.IMAGE_SIZE,
                verbose=False,
            )
            classes_snapshot = list(self.classes)

        h, w = image.shape[:2]
        raw_defects: List[DefectItem] = []

        for r in results:
            raw_defects.extend(
                self._extract_yolo_boxes(r, classes_snapshot, threshold, w, h, source_image=image)
            )

        defects = self._nms_defects(raw_defects, iou_thresh=config.IOU_THRESHOLD)
        for defect in defects:
            self._draw_defect_box(annotated, defect)

        return defects, annotated

    def _detect_baseline_heuristic(
        self,
        image: np.ndarray,
        threshold: float,
        annotated: Optional[np.ndarray],
    ) -> Tuple[List[DefectItem], Optional[np.ndarray]]:
        """
        Bộ dò thị giác máy tính đa đặc trưng (Multi-Scale Top-Hat / Black-Hat + Canny Texture + Hình thái học):
        Phân loại đầy đủ 6 nhóm khuyết tật chuẩn NEU-DET khi chạy không có GPU/Ultralytics.
        """
        if cv2 is None:
            return [], annotated

        h, w = image.shape[:2]
        gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        smooth = cv2.GaussianBlur(gray, (5, 5), 0)

        # Kết hợp Top-Hat (vết xước sáng) + Black-Hat (hố rỗ/vết nứt tối) + Local Deviation (mảng bám lớn)
        k_fine = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (9, 9))
        k_coarse = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (25, 25))
        tophat = cv2.morphologyEx(smooth, cv2.MORPH_TOPHAT, k_fine)
        blackhat = cv2.morphologyEx(smooth, cv2.MORPH_BLACKHAT, k_coarse)
        local_bg = cv2.GaussianBlur(smooth, (31, 31), 0)
        macro_diff = cv2.absdiff(smooth, local_bg)

        response = cv2.max(cv2.max(tophat, blackhat), macro_diff)

        otsu_val, _ = cv2.threshold(response, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        effective_thresh = max(24.0, float(otsu_val))
        _, binary = cv2.threshold(response, effective_thresh, 255, cv2.THRESH_BINARY)

        k_clean = cv2.getStructuringElement(cv2.MORPH_RECT, (3, 3))
        cleaned = cv2.morphologyEx(binary, cv2.MORPH_OPEN, k_clean)
        cleaned = cv2.morphologyEx(cleaned, cv2.MORPH_CLOSE, cv2.getStructuringElement(cv2.MORPH_RECT, (5, 5)))

        edges = cv2.Canny(smooth, 45, 130)
        contours, _ = cv2.findContours(cleaned, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        raw_defects: List[DefectItem] = []

        img_area = h * w
        min_area = max(45, int(img_area * 0.00045))
        max_area = img_area * 0.65

        for cnt in contours:
            area = cv2.contourArea(cnt)
            if area < min_area or area > max_area:
                continue

            x, y, bw, bh = cv2.boundingRect(cnt)
            if self._is_specular_glare_artifact(image, x, y, x + bw, y + bh):
                continue

            # Đặc trưng hình học xoay bất biến (minAreaRect elongation & convex hull solidity)
            (_, _), (rw, rh), _ = cv2.minAreaRect(cnt)
            major = max(rw, rh, 1.0)
            minor = max(min(rw, rh), 1.0)
            elongation = major / minor

            hull = cv2.convexHull(cnt)
            hull_area = max(1.0, cv2.contourArea(hull))
            solidity = float(area) / hull_area

            roi_resp = response[y:y + bh, x:x + bw]
            roi_edges = edges[y:y + bh, x:x + bw]
            roi_gray = smooth[y:y + bh, x:x + bw]
            edge_density = float(np.count_nonzero(roi_edges)) / max(1.0, float(bw * bh))
            texture_std = float(np.std(roi_gray)) if roi_gray.size > 0 else 0.0
            contrast_strength = float(np.mean(roi_resp)) / 95.0 if roi_resp.size > 0 else 0.0
            contrast_bonus = min(0.24, max(0.0, contrast_strength * 0.24))

            # Cây quyết định đặc trưng vật lý 6 lớp NEU-DET
            if elongation >= 3.2:
                defect_type = "scratches"
                base_conf = 0.70
            elif solidity < 0.52 and edge_density >= 0.08:
                defect_type = "crazing"
                base_conf = 0.65
            elif area < max(420, int(img_area * 0.0045)):
                defect_type = "pitted_surface"
                base_conf = 0.64
            elif area >= int(img_area * 0.035) and edge_density < 0.07:
                defect_type = "patches"
                base_conf = 0.63
            elif texture_std >= 24.0 and 1.4 <= elongation < 3.2:
                defect_type = "rolled-in_scale"
                base_conf = 0.62
            else:
                defect_type = "inclusion"
                base_conf = 0.60

            conf = min(0.96, base_conf + contrast_bonus)
            if conf >= threshold:
                raw_defects.append(
                    DefectItem(
                        defect_type=defect_type,
                        confidence=round(conf, 4),
                        box=BoundingBox(x1=x, y1=y, x2=x + bw, y2=y + bh),
                    )
                )

        defects = self._wbf_defects(raw_defects, iou_thresh=config.IOU_THRESHOLD, consensus_boost=0.015)
        for defect in defects:
            self._draw_defect_box(annotated, defect)

        return defects, annotated

    def _draw_defect_box(self, image: np.ndarray, defect: DefectItem):
        """Vẽ khung chữ nhật và nhãn tiếng Việt (ưu tiên Unicode bằng Pillow, fallback không dấu bằng OpenCV)."""
        if cv2 is None or image is None:
            return

        vi_unicode = {
            "crazing": "Vết rạn chân chim",
            "inclusion": "Tạp chất bề mặt",
            "inclusion_gc10": "Tạp chất xỉ cán",
            "patches": "Mảng bám / Ố màu",
            "pitted_surface": "Rỗ bề mặt",
            "rolled-in_scale": "Vảy cán oxit",
            "rolled_in_scale": "Vảy cán oxit",
            "scratches": "Vết trầy xước",
            "crease": "Nếp gấp / Vết nhăn",
            "crescent_gap": "Khuyết mép lưỡi liềm",
            "oil_spot": "Vết dầu loang",
            "punching": "Lỗi đột lỗ / Thủng",
            "punching_hole": "Lỗi đột lỗ / Thủng",
            "rolled_pit": "Hố rỗ trục cán",
            "silk_spot": "Vết xước sợi mảnh",
            "waist_folding": "Nếp gấp ngang tấm",
            "water_spot": "Vết đọng nước",
            "welding_line": "Đường hàn nối băng",
        }
        vi_ascii = {
            "crazing": "Vet ran chan chim",
            "inclusion": "Tap chat be mat",
            "inclusion_gc10": "Tap chat xi can",
            "patches": "Mang bam / O mau",
            "pitted_surface": "Ro be mat",
            "rolled-in_scale": "Vay can oxit",
            "rolled_in_scale": "Vay can oxit",
            "scratches": "Vet tray xuoc",
            "crease": "Nep gap / Vet nhan",
            "crescent_gap": "Khuyet mep luoi liem",
            "oil_spot": "Vet dau loang",
            "punching": "Loi dot lo / Thung",
            "punching_hole": "Loi dot lo / Thung",
            "rolled_pit": "Ho ro truc can",
            "silk_spot": "Vet xuoc soi manh",
            "waist_folding": "Nep gap ngang tam",
            "water_spot": "Vet dong nuoc",
            "welding_line": "Duong han noi bang",
        }

        h, w = image.shape[:2]
        scale_factor = max(0.45, min(1.05, max(h, w) / 900.0))
        thickness = max(1, int(round(scale_factor * 2.5)))

        box = defect.box
        cls_key = str(defect.defect_type).lower()
        color = DEFECT_COLORS_BGR.get(defect.defect_type, (0, 0, 230))
        cv2.rectangle(image, (box.x1, box.y1), (box.x2, box.y2), color, thickness)

        # Thử vẽ tiếng Việt có dấu bằng Pillow + font hệ thống
        drawn_unicode = False
        try:
            from PIL import Image, ImageDraw, ImageFont
            font_candidates = [
                "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
                "/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf",
                "C:/Windows/Fonts/arialbd.ttf",
                "C:/Windows/Fonts/segoeui.ttf",
            ]
            font_path = next((fp for fp in font_candidates if os.path.isfile(fp)), None)
            if font_path:
                font_size = max(13, int(round(scale_factor * 20)))
                font = ImageFont.truetype(font_path, font_size)
                vi_text = f"{vi_unicode.get(cls_key, vi_unicode.get(cls_key.replace('-', '_'), defect.defect_type))} {int(round(defect.confidence * 100))}%"
                pil_img = Image.fromarray(cv2.cvtColor(image, cv2.COLOR_BGR2RGB))
                draw = ImageDraw.Draw(pil_img)
                bbox_txt = draw.textbbox((0, 0), vi_text, font=font)
                tw = bbox_txt[2] - bbox_txt[0]
                th = bbox_txt[3] - bbox_txt[1]
                ly1 = max(0, box.y1 - th - 8)
                ly2 = max(th + 8, box.y1)
                rgb_color = (int(color[2]), int(color[1]), int(color[0]))
                draw.rectangle([box.x1, ly1, min(w - 1, box.x1 + tw + 10), ly2], fill=rgb_color)
                draw.text((box.x1 + 5, ly1 + 3), vi_text, font=font, fill=(255, 255, 255))
                image[:] = cv2.cvtColor(np.array(pil_img), cv2.COLOR_RGB2BGR)
                drawn_unicode = True
        except Exception:
            drawn_unicode = False

        if not drawn_unicode:
            vi_name = vi_ascii.get(cls_key, vi_ascii.get(cls_key.replace("-", "_"), defect.defect_type))
            label = f"{vi_name} {int(round(defect.confidence * 100))}%"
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
