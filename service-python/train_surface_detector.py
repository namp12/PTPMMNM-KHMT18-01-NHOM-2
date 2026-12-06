"""
Huấn luyện mô hình YOLOv8 cho hệ thống Surface Defect Detection QC (Đề tài 23).

Cách dùng:
  1. Huấn luyện từ bộ dữ liệu YOLO thật (NEU-DET / Active Learning):
       python train_yolo.py --data /path/to/data.yaml --epochs 50 --imgsz 640

  2. Khởi tạo nhanh trọng số YOLOv8n 6 lớp lỗi bề mặt (dùng khi chưa có NEU-DET trên máy):
       python train_yolo.py --bootstrap-demo --epochs 25
"""

import argparse
import os
import random
import shutil
import tempfile
from pathlib import Path
from typing import List, Tuple

import cv2
import numpy as np

DEFECT_CLASSES: List[str] = [
    "crazing",
    "inclusion",
    "patches",
    "pitted_surface",
    "rolled-in_scale",
    "scratches",
]


def _make_steel_background(size: int, rng: random.Random, np_rng: np.random.Generator) -> np.ndarray:
    """Tạo nền kim loại cán nguội có vân xước dọc nhẹ và ánh sáng công nghiệp."""
    base_val = rng.randint(120, 185)
    img = np.full((size, size, 3), base_val, dtype=np.float32)

    # Vân cán dọc/ngang
    streak_dir = rng.choice(["h", "v"])
    if streak_dir == "h":
        stripes = np_rng.normal(0, 7.5, (size, 1, 1)).astype(np.float32)
    else:
        stripes = np_rng.normal(0, 7.5, (1, size, 1)).astype(np.float32)
    img += stripes

    # Gradient chiếu sáng nhẹ
    grad = np.linspace(-18, 18, size, dtype=np.float32).reshape(1, size, 1)
    if rng.random() < 0.5:
        grad = grad.transpose(1, 0, 2)
    img += grad * rng.uniform(-1.0, 1.0)

    # Nhiễu hạt cảm biến camera
    img += np_rng.normal(0, 5.0, (size, size, 3)).astype(np.float32)
    return np.clip(img, 0, 255).astype(np.uint8)


def _draw_defect(
    img: np.ndarray, cls_idx: int, rng: random.Random
) -> Tuple[int, float, float, float, float]:
    """Vẽ 1 khuyết tật theo đặc trưng từng lớp và trả về YOLO bbox (cls, cx, cy, w, h)."""
    h_img, w_img = img.shape[:2]
    cls_name = DEFECT_CLASSES[cls_idx]

    x1 = rng.randint(24, w_img - 110)
    y1 = rng.randint(24, h_img - 110)
    bw = rng.randint(44, 115)
    bh = rng.randint(44, 115)
    x2 = min(w_img - 10, x1 + bw)
    y2 = min(h_img - 10, y1 + bh)

    if cls_name == "crazing":
        # Mạng vết nứt mảnh chằng chịt
        for _ in range(rng.randint(8, 15)):
            px1, py1 = rng.randint(x1, x2), rng.randint(y1, y2)
            px2, py2 = rng.randint(x1, x2), rng.randint(y1, y2)
            shade = rng.randint(25, 65)
            cv2.line(img, (px1, py1), (px2, py2), (shade, shade, shade), rng.randint(1, 2))
    elif cls_name == "inclusion":
        # Tạp chất sẫm màu có viền rõ
        cx_i, cy_i = (x1 + x2) // 2, (y1 + y2) // 2
        rx, ry = max(8, (x2 - x1) // 3), max(8, (y2 - y1) // 3)
        cv2.ellipse(img, (cx_i, cy_i), (rx, ry), rng.randint(0, 180), 0, 360, (35, 38, 42), -1)
        cv2.ellipse(img, (cx_i, cy_i), (rx + 2, ry + 2), 0, 0, 360, (200, 200, 200), 1)
    elif cls_name == "patches":
        # Mảng bám loang rộng màu sẫm/biến màu
        overlay = img.copy()
        pts = np.array(
            [
                [x1 + rng.randint(0, 15), y1 + rng.randint(0, 15)],
                [x2 - rng.randint(0, 15), y1 + rng.randint(0, 20)],
                [x2 - rng.randint(0, 10), y2 - rng.randint(0, 15)],
                [x1 + rng.randint(0, 15), y2 - rng.randint(0, 10)],
            ],
            dtype=np.int32,
        )
        color = (rng.randint(45, 75), rng.randint(55, 85), rng.randint(60, 95))
        cv2.fillPoly(overlay, [pts], color)
        cv2.addWeighted(overlay, 0.58, img, 0.42, 0, img)
    elif cls_name == "pitted_surface":
        # Cụm hố rỗ li ti trên bề mặt
        for _ in range(rng.randint(16, 30)):
            px = rng.randint(x1 + 5, max(x1 + 6, x2 - 5))
            py = rng.randint(y1 + 5, max(y1 + 6, y2 - 5))
            r = rng.randint(2, 5)
            cv2.circle(img, (px, py), r, (30, 30, 35), -1)
            cv2.circle(img, (px - 1, py - 1), r, (205, 205, 210), 1)
    elif cls_name == "rolled-in_scale":
        # Vảy cán dạng dải gợn sóng sẫm
        for k in range(rng.randint(4, 7)):
            yy = y1 + int((y2 - y1) * (k + 0.5) / 7)
            pts = np.array(
                [[xx, yy + rng.randint(-5, 5)] for xx in range(x1, x2 + 1, 10)],
                dtype=np.int32,
            )
            cv2.polylines(img, [pts], False, (45, 45, 52), rng.randint(2, 4))
    else:  # scratches
        # Vết xước dài sáng hoặc tối sắc cạnh
        if rng.random() < 0.5:
            p1 = (x1, rng.randint(y1, y2))
            p2 = (x2, rng.randint(y1, y2))
        else:
            p1 = (rng.randint(x1, x2), y1)
            p2 = (rng.randint(x1, x2), y2)
        c = rng.randint(215, 248) if rng.random() < 0.5 else rng.randint(20, 50)
        cv2.line(img, p1, p2, (c, c, c), rng.randint(2, 3))
        cv2.line(img, (p1[0] + 1, p1[1] + 1), (p2[0] + 1, p2[1] + 1), (60, 60, 60), 1)

    cx = ((x1 + x2) / 2.0) / w_img
    cy = ((y1 + y2) / 2.0) / h_img
    bw_n = (x2 - x1) / float(w_img)
    bh_n = (y2 - y1) / float(h_img)
    return cls_idx, cx, cy, bw_n, bh_n


def build_bootstrap_dataset(root: Path, train_count: int = 240, val_count: int = 60) -> Path:
    """Sinh tập dữ liệu chuẩn YOLO gồm 6 lớp lỗi bề mặt để huấn luyện nhanh."""
    rng = random.Random(42)
    np_rng = np.random.default_rng(42)
    img_size = 416

    for split, total in [("train", train_count), ("val", val_count)]:
        img_dir = root / "images" / split
        lbl_dir = root / "labels" / split
        img_dir.mkdir(parents=True, exist_ok=True)
        lbl_dir.mkdir(parents=True, exist_ok=True)

        for idx in range(total):
            img = _make_steel_background(img_size, rng, np_rng)
            labels = []

            # ~15% ảnh sạch (negative sample) để giảm báo giả
            if idx % 7 != 0:
                num_defects = rng.randint(1, 2)
                for d_i in range(num_defects):
                    cls_idx = (idx + d_i) % len(DEFECT_CLASSES)
                    bbox = _draw_defect(img, cls_idx, rng)
                    labels.append(
                        f"{bbox[0]} {bbox[1]:.6f} {bbox[2]:.6f} {bbox[3]:.6f} {bbox[4]:.6f}"
                    )

            stem = f"{split}_{idx:04d}"
            cv2.imwrite(str(img_dir / f"{stem}.jpg"), img)
            (lbl_dir / f"{stem}.txt").write_text("\n".join(labels), encoding="utf-8")

    yaml_path = root / "data.yaml"
    names_block = "\n".join(f"  {i}: {name}" for i, name in enumerate(DEFECT_CLASSES))
    yaml_path.write_text(
        f"path: {root.resolve()}\n"
        f"train: images/train\n"
        f"val: images/val\n"
        f"names:\n{names_block}\n",
        encoding="utf-8",
    )
    return yaml_path


def main():
    parser = argparse.ArgumentParser(description="Train YOLOv8 Surface Defect Detector")
    parser.add_argument("--data", type=str, default="", help="Đường dẫn tới data.yaml chuẩn YOLO")
    parser.add_argument(
        "--bootstrap-demo",
        action="store_true",
        help="Sinh tập dữ liệu mẫu 6 lớp để tạo trọng số YOLOv8n khởi đầu",
    )
    parser.add_argument("--base-model", type=str, default="yolov8n.pt", help="Model gốc Ultralytics")
    parser.add_argument("--epochs", type=int, default=25, help="Số epoch huấn luyện")
    parser.add_argument("--imgsz", type=int, default=416, help="Kích thước ảnh huấn luyện")
    parser.add_argument("--batch", type=int, default=16, help="Batch size")
    parser.add_argument(
        "--output",
        type=str,
        default=str(Path(__file__).resolve().parent / "models" / "best.pt"),
        help="Đường dẫn lưu file best.pt đầu ra",
    )
    args = parser.parse_args()

    if not args.data and not args.bootstrap_demo:
        parser.error("Cần truyền --data <path/to/data.yaml> hoặc --bootstrap-demo.")

    import torch
    from ultralytics import YOLO

    device = "0" if torch.cuda.is_available() else "cpu"
    print(f"[train_yolo] Using device={device} (CUDA available: {torch.cuda.is_available()})")

    with tempfile.TemporaryDirectory(prefix="yolo_surface_") as tmp_dir:
        tmp_path = Path(tmp_dir)
        data_yaml = Path(args.data) if args.data else build_bootstrap_dataset(tmp_path / "dataset")
        runs_project = tmp_path / "runs"

        # Đặt base weights vào /tmp để không làm rác thư mục dự án
        base_weights = args.base_model
        if not os.path.exists(base_weights):
            base_weights = str(tmp_path / Path(args.base_model).name)

        model = YOLO(base_weights)
        results = model.train(
            data=str(data_yaml),
            epochs=args.epochs,
            imgsz=args.imgsz,
            batch=args.batch,
            workers=0,
            device=device,
            project=str(runs_project),
            name="surface_qc",
            exist_ok=True,
            verbose=True,
        )

        save_dir = Path(getattr(results, "save_dir", runs_project / "surface_qc"))
        best_pt = save_dir / "weights" / "best.pt"
        if not best_pt.exists():
            best_pt = save_dir / "weights" / "last.pt"
        if not best_pt.exists():
            raise FileNotFoundError(f"Không tìm thấy trọng số sau huấn luyện trong {save_dir}")

        out_path = Path(args.output)
        out_path.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(best_pt, out_path)
        print(f"[train_yolo] Saved trained YOLOv8 weights to: {out_path} ({out_path.stat().st_size} bytes)")


if __name__ == "__main__":
    main()
