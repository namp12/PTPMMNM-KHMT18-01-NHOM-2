"""
train_yolo.py: Huấn luyện mô hình YOLOv8 trên tập dữ liệu khuyết tật bề mặt (NEU-DET).
Lưu ý chuẩn FIT4111: Khi chia tập train/val/test cho bài toán ảnh, cần nhóm các ảnh
chụp từ cùng một vật thể / tấm kim loại vào cùng một tập để tránh rò rỉ dữ liệu (data leakage).
"""
import argparse
import shutil
from collections import defaultdict
from pathlib import Path
from typing import Dict, List


def group_split_by_object(image_paths: List[Path], train_ratio: float = 0.7, val_ratio: float = 0.15) -> Dict[str, List[Path]]:
    """
    Chia tập dữ liệu theo nhóm vật thể (dựa trên prefix mã vật thể trước dấu '_' hoặc '-').
    Đảm bảo các ảnh cùng một vật thể không bị chia lẫn giữa train và val/test.
    """
    groups: Dict[str, List[Path]] = defaultdict(list)
    for p in sorted(image_paths):
        # Ví dụ: scratches_102_a.jpg & scratches_102_b.jpg -> group key 'scratches_102'
        parts = p.stem.split("_")
        group_key = "_".join(parts[:2]) if len(parts) >= 2 else p.stem
        groups[group_key].append(p)

    group_keys = sorted(groups.keys())
    n = len(group_keys)
    if n == 1:
        train_end = 1
        val_end = 1
    elif n == 2:
        train_end = 1
        val_end = 2
    elif n > 2:
        train_end = max(1, min(n - 2, int(n * train_ratio)))
        val_end = max(train_end + 1, min(n - 1, int(n * (train_ratio + val_ratio))))
    else:
        train_end = 0
        val_end = 0

    splits = {"train": [], "val": [], "test": []}
    for idx, key in enumerate(group_keys):
        if idx < train_end:
            splits["train"].extend(groups[key])
        elif idx < val_end:
            splits["val"].extend(groups[key])
        else:
            splits["test"].extend(groups[key])
    return splits


def train(data_yaml: str, epochs: int = 50, batch_size: int = 16, imgsz: int = 640, base_model: str = "yolov8n.pt"):
    try:
        from ultralytics import YOLO
    except ImportError:
        print("Ultralytics chưa được cài đặt. Hãy chạy: pip install -r ../requirements.txt")
        return

    print("=====================================================")
    print(" BẮT ĐẦU QUÁ TRÌNH HUẤN LUYỆN YOLOV8 SURFACE DEFECT ")
    print(f" Dataset config: {data_yaml}")
    print(f" Số Epochs: {epochs} | Batch size: {batch_size} | Kích thước ảnh: {imgsz}")
    print("=====================================================")

    model = YOLO(base_model)
    model.train(
        data=data_yaml,
        epochs=epochs,
        batch=batch_size,
        imgsz=imgsz,
        save=True,
        project="runs/surface_defect",
        name="yolov8_neu_experiment",
        optimizer="AdamW",
        lr0=0.001,
        verbose=True
    )

    metrics = model.val()
    print("Kết quả đánh giá mô hình trên tập validation:")
    print(f"mAP@50: {metrics.box.map50:.4f}")
    print(f"mAP@50-95: {metrics.box.map:.4f}")

    best_weights_path = Path("runs/surface_defect/yolov8_neu_experiment/weights/best.pt")
    target_weights_path = Path("../models/best.pt")
    if best_weights_path.exists():
        target_weights_path.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy(best_weights_path, target_weights_path)
        print(f"Đã lưu trọng số tốt nhất vào: {target_weights_path.resolve()}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Huấn luyện YOLOv8 cho phát hiện lỗi bề mặt")
    parser.add_argument("--data", type=str, default="data.yaml", help="Đường dẫn file data.yaml")
    parser.add_argument("--epochs", type=int, default=30, help="Số epochs")
    parser.add_argument("--batch", type=int, default=16, help="Kích thước batch")
    parser.add_argument("--model", type=str, default="yolov8n.pt", help="Mô hình nền (yolov8n.pt, yolov8s.pt)")
    args = parser.parse_args()

    train(data_yaml=args.data, epochs=args.epochs, batch_size=args.batch, base_model=args.model)
