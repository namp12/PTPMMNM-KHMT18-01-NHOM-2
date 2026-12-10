import sys
from pathlib import Path
from types import SimpleNamespace
import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from app.detector import SurfaceDefectDetector
from app.schemas import BoundingBox, DefectItem


class _FakeTensor:
    def __init__(self, value):
        self._value = value

    def tolist(self):
        return list(self._value)

    def item(self):
        return self._value


class _FakeBox:
    def __init__(self, xyxy, conf, cls_idx):
        self.xyxy = [_FakeTensor(xyxy)]
        self.conf = [_FakeTensor(conf)]
        self.cls = [_FakeTensor(cls_idx)]


class _FakeYoloModel:
    """Fake YOLO model that accepts a list of tiles (batch) and returns fixed detections."""

    def __init__(self, detections_per_tile):
        self.detections_per_tile = detections_per_tile
        self.calls = []

    def __call__(self, inputs, conf=0.45, iou=0.5, imgsz=640, verbose=False):
        self.calls.append((len(inputs) if isinstance(inputs, list) else 1, conf, iou, imgsz, verbose))
        if isinstance(inputs, list):
            return [SimpleNamespace(boxes=self.detections_per_tile(tile, idx)) for idx, tile in enumerate(inputs)]
        return [SimpleNamespace(boxes=self.detections_per_tile(inputs, 0))]


def test_nms_defects_is_class_aware_and_suppresses_duplicates():
    detector = SurfaceDefectDetector(model_path="__nonexistent__.pt")
    defects = [
        DefectItem(defect_type="scratches", confidence=0.90, box=BoundingBox(x1=10, y1=10, x2=110, y2=110)),
        DefectItem(defect_type="scratches", confidence=0.70, box=BoundingBox(x1=12, y1=12, x2=108, y2=108)),
        DefectItem(defect_type="inclusion", confidence=0.75, box=BoundingBox(x1=10, y1=10, x2=110, y2=110)),
        DefectItem(defect_type="scratches", confidence=0.60, box=BoundingBox(x1=200, y1=200, x2=260, y2=260)),
    ]

    kept = detector._nms_defects(defects, iou_thresh=0.45)

    assert len(kept) == 3
    assert [(d.defect_type, d.confidence) for d in kept] == [
        ("scratches", 0.90),
        ("inclusion", 0.75),
        ("scratches", 0.60),
    ]


def test_generate_tiles_covers_image_without_duplicates():
    coords = SurfaceDefectDetector._generate_tiles(h=1000, w=1200, tile_size=640, overlap=0.2)

    assert len(coords) == len(set(coords))
    assert any(x0 == 0 and y0 == 0 for (x0, y0, _, _) in coords)
    assert any(x1 == 1200 and y1 == 1000 for (_, _, x1, y1) in coords)
    for x0, y0, x1, y1 in coords:
        assert 0 <= x0 < x1 <= 1200
        assert 0 <= y0 < y1 <= 1000


def test_detect_tiled_batches_tiles_merges_nms_and_does_not_mutate_input():
    detector = SurfaceDefectDetector(model_path="__nonexistent__.pt")
    detector.is_real_yolo = True
    detector.classes = ["crazing", "scratches"]

    # Every tile emits a detection that maps near (550, 550) in overlapping tiles
    def fake_detect(_tile, _idx):
        return [_FakeBox([50, 50, 150, 150], 0.85, 1)]

    fake_model = _FakeYoloModel(fake_detect)
    detector.yolo_model = fake_model

    image = np.full((1000, 1000, 3), 128, dtype=np.uint8)
    original_snapshot = image.copy()

    defects, annotated = detector.detect_tiled(image, conf_threshold=0.4, tile_size=640, overlap=0.2, batch_size=8)

    # Original image must remain untouched (no in-place box drawing on tile views)
    assert np.array_equal(image, original_snapshot)
    assert annotated is not None and annotated.shape == image.shape
    # 2x2 tiles -> single batched YOLO call of size 4
    assert len(fake_model.calls) == 1
    assert fake_model.calls[0][0] == 4
    assert len(defects) == 4
    for d in defects:
        assert d.defect_type == "scratches"
        assert 0 <= d.box.x1 < d.box.x2 <= 1000
        assert 0 <= d.box.y1 < d.box.y2 <= 1000


def test_detector_reload_updates_model_path_safely():
    detector = SurfaceDefectDetector(model_path="__nonexistent__.pt")
    loaded = detector.reload("__another_missing__.pt")
    assert loaded is False
    assert detector.model_path == "__another_missing__.pt"
    assert detector.is_real_yolo is False
