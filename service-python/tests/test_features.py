import sys
from pathlib import Path
import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from app.preprocess import assess_image_quality
from app.schemas import BoundingBox, DefectItem


def test_assess_image_quality_detects_underexposed_overexposed_and_sharp():
    # Underexposed dark image -> recommends Auto-CLAHE
    dark = np.full((120, 120, 3), 25, dtype=np.uint8)
    q_dark = assess_image_quality(dark)
    assert q_dark["lighting_status"] == "UNDEREXPOSED"
    assert q_dark["auto_clahe_recommended"] is True
    assert len(q_dark["warnings"]) >= 1

    # Overexposed bright image -> warns without CLAHE
    bright = np.full((120, 120, 3), 240, dtype=np.uint8)
    q_bright = assess_image_quality(bright)
    assert q_bright["lighting_status"] == "OVEREXPOSED"
    assert q_bright["auto_clahe_recommended"] is False

    # High-contrast sharp checkerboard -> NORMAL & not blurry
    checker = np.zeros((120, 120, 3), dtype=np.uint8)
    checker[::2, ::2] = 220
    checker[1::2, 1::2] = 220
    q_sharp = assess_image_quality(checker)
    assert q_sharp["lighting_status"] == "NORMAL"
    assert q_sharp["is_blurry"] is False
    assert q_sharp["sharpness_score"] > 100.0

    # Strong diagonal illumination gradient -> uneven_illumination=True
    grad = np.zeros((120, 120, 3), dtype=np.uint8)
    grad[:60, :60] = 65
    grad[60:, 60:] = 200
    grad[:60, 60:] = 130
    grad[60:, :60] = 130
    q_uneven = assess_image_quality(grad)
    assert q_uneven["uneven_illumination"] is True


def test_evaluate_severity_and_action_dispositions(eval_fn=None):
    if eval_fn is None:
        from app.main import _evaluate_severity_and_action as eval_fn

    # 0 defects -> PASS
    r_pass = eval_fn((1000, 1000, 3), [])
    assert r_pass["severity_grade"] == "NONE"
    assert r_pass["recommended_action"] == "PASS"
    assert r_pass["defect_coverage_pct"] == 0.0

    # 1 small defect (0.25% area) -> LOW / REWORK
    d_small = [DefectItem(defect_type="pitted_surface", confidence=0.72, box=BoundingBox(x1=10, y1=10, x2=60, y2=60))]
    r_rework = eval_fn((1000, 1000, 3), d_small)
    assert r_rework["severity_grade"] == "LOW"
    assert r_rework["recommended_action"] == "REWORK"

    # 1 medium defect (2.25% area) -> MEDIUM / REWORK
    d_med = [DefectItem(defect_type="patches", confidence=0.80, box=BoundingBox(x1=0, y1=0, x2=150, y2=150))]
    r_med = eval_fn((1000, 1000, 3), d_med)
    assert r_med["severity_grade"] == "MEDIUM"
    assert r_med["recommended_action"] == "REWORK"

    # Large defect (25% area) -> CRITICAL / SCRAP
    d_crit = [DefectItem(defect_type="scratches", confidence=0.95, box=BoundingBox(x1=0, y1=0, x2=500, y2=500))]
    r_scrap = eval_fn((1000, 1000, 3), d_crit)
    assert r_scrap["severity_grade"] == "CRITICAL"
    assert r_scrap["recommended_action"] == "SCRAP"
    assert r_scrap["defect_coverage_pct"] == 25.0


def test_defect_item_auto_translates_vietnamese_name():
    item_scratch = DefectItem(defect_type="scratches", confidence=0.88, box=BoundingBox(x1=0, y1=0, x2=20, y2=20))
    assert item_scratch.defect_type_vi == "Vết trầy xước"

    item_gc10 = DefectItem(defect_type="crescent_gap", confidence=0.91, box=BoundingBox(x1=0, y1=0, x2=20, y2=20))
    assert item_gc10.defect_type_vi == "Khuyết mép lưỡi liềm"

