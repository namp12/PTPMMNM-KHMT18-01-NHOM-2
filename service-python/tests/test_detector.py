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


def test_wbf_defects_fuses_coordinates_and_merges_contained_fragments():
    detector = SurfaceDefectDetector(model_path="__nonexistent__.pt")
    defects = [
        DefectItem(defect_type="scratches", confidence=0.80, box=BoundingBox(x1=100, y1=100, x2=200, y2=140)),
        DefectItem(defect_type="scratches", confidence=0.80, box=BoundingBox(x1=110, y1=100, x2=210, y2=140)),
        # Small sliced fragment 100% contained inside the main scratch (low IoU, IOS = 1.0)
        DefectItem(defect_type="scratches", confidence=0.60, box=BoundingBox(x1=120, y1=105, x2=145, y2=135)),
    ]

    fused = detector._wbf_defects(defects, iou_thresh=0.45, ios_thresh=0.82, consensus_boost=0.025)
    assert len(fused) == 1
    assert fused[0].defect_type == "scratches"
    # Consensus boost from 3 agreeing detections
    assert fused[0].confidence > 0.80
    assert 100 <= fused[0].box.x1 <= 106
    assert 204 <= fused[0].box.x2 <= 210


def test_detect_tta_batches_three_views_unflips_and_fuses_with_wbf():
    detector = SurfaceDefectDetector(model_path="__nonexistent__.pt")
    detector.is_real_yolo = True
    detector.classes = ["crazing", "scratches"]

    # Image width=400, height=300. True defect at [60, 80, 140, 140]:
    # - View 0 (orig): [60, 80, 140, 140]
    # - View 1 (hflip): [400-140, 80, 400-60, 140] = [260, 80, 340, 140]
    # - View 2 (vflip): [60, 300-140, 140, 300-80] = [60, 160, 140, 220]
    def tta_detect(_img, idx):
        if idx == 0:
            return [_FakeBox([60, 80, 140, 140], 0.76, 0)]
        if idx == 1:
            return [_FakeBox([260, 80, 340, 140], 0.74, 0)]
        return [_FakeBox([60, 160, 140, 220], 0.72, 0)]

    fake_model = _FakeYoloModel(tta_detect)
    detector.yolo_model = fake_model
    img = np.full((300, 400, 3), 120, dtype=np.uint8)

    defects, _ = detector.detect(img, conf_threshold=0.45, use_tta=True)
    # Single batched call of 3 views
    assert len(fake_model.calls) == 1
    assert fake_model.calls[0][0] == 3
    assert len(defects) == 1
    assert defects[0].defect_type == "crazing"
    assert defects[0].confidence > 0.76
    assert (defects[0].box.x1, defects[0].box.y1, defects[0].box.x2, defects[0].box.y2) == (60, 80, 140, 140)


def test_class_adaptive_sensitivity_recovers_faint_micro_defects():
    detector = SurfaceDefectDetector(model_path="__nonexistent__.pt")
    detector.is_real_yolo = True
    detector.classes = ["crazing", "patches"]

    # Both predicted at conf=0.38 with base threshold=0.45:
    # crazing (0.45 * 0.78 = 0.351) should be kept, while patches (0.45 * 1.0 = 0.45) filtered out
    fake_model = _FakeYoloModel(lambda _img, _i: [
        _FakeBox([10, 10, 80, 80], 0.38, 0),
        _FakeBox([120, 120, 220, 220], 0.38, 1),
    ])
    detector.yolo_model = fake_model
    img = np.full((300, 300, 3), 140, dtype=np.uint8)

    defects, _ = detector.detect(img, conf_threshold=0.45)
    assert [d.defect_type for d in defects] == ["crazing"]


def test_detect_ensemble_normalizes_class_aliases_and_fuses_models():
    det_a = SurfaceDefectDetector(model_path="__nonexistent_a__.pt")
    det_a.is_real_yolo = True
    det_a.classes = ["rolled-in_scale"]
    det_a.yolo_model = _FakeYoloModel(lambda _img, _i: [_FakeBox([40, 40, 140, 140], 0.80, 0)])

    det_b = SurfaceDefectDetector(model_path="__nonexistent_b__.pt")
    det_b.is_real_yolo = True
    det_b.classes = ["rolled_in_scale"]
    det_b.yolo_model = _FakeYoloModel(lambda _img, _i: [_FakeBox([42, 42, 138, 138], 0.82, 0)])

    img = np.full((240, 240, 3), 130, dtype=np.uint8)
    fused, _ = det_a.detect_ensemble(img, [det_b], conf_threshold=0.45)
    assert len(fused) == 1
    assert fused[0].defect_type == "rolled-in_scale"
    assert fused[0].confidence > 0.82

