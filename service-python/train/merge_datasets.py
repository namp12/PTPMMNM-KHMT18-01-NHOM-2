"""
merge_datasets.py: Công cụ gộp nhiều bộ dữ liệu bề mặt (NEU-DET, GC10-DET,
ảnh tự chụp, ảnh bề mặt sạch OK) thành một bộ chuẩn YOLOv8 và chia tập theo
nhóm vật thể (group_split_by_object) để tránh rò rỉ dữ liệu.

Ví dụ sử dụng:
  python merge_datasets.py --sources D:/datasets/neu D:/datasets/self_captured --ok-dir D:/datasets/ok_surfaces --out D:/datasets/merged_surface
"""
import argparse
import math
import shutil
from pathlib import Path
from typing import Dict, List, Optional

from train_yolo import group_split_by_object

IMAGE_EXTS = {".jpg", ".jpeg", ".png", ".bmp"}

STANDARD_CLASSES = [
    "crazing",
    "inclusion",
    "patches",
    "pitted_surface",
    "rolled-in_scale",
    "scratches",
]


def collect_labeled_images(source_dirs: List[Path]) -> List[tuple[Path, Path]]:
    """Thu thập cặp (ảnh, file nhãn .txt) từ danh sách thư mục nguồn."""
    pairs: List[tuple[Path, Path]] = []
    for src in source_dirs:
        if not src.exists():
            print(f"[CANH BAO] Bo qua thu muc khong ton tai: {src}")
            continue
        for img_path in sorted(src.rglob("*")):
            if img_path.suffix.lower() not in IMAGE_EXTS:
                continue
            # Tìm file nhãn .txt cùng stem trong labels/ hoặc ngay cạnh ảnh
            candidate_txt = img_path.with_suffix(".txt")
            labels_sibling = img_path.parent.parent / "labels" / f"{img_path.stem}.txt"
            split_label: Optional[Path] = None
            for parent in img_path.parents:
                if parent.name.lower() == "images":
                    relative_label = img_path.relative_to(parent).with_suffix(".txt")
                    split_label = parent.parent / "labels" / relative_label
                    break
            if candidate_txt.exists():
                pairs.append((img_path, candidate_txt))
            elif split_label and split_label.exists():
                pairs.append((img_path, split_label))
            elif labels_sibling.exists():
                pairs.append((img_path, labels_sibling))
    return pairs


def collect_ok_images(ok_dir: Optional[Path]) -> List[Path]:
    """Thu thập ảnh bề mặt sạch (negative samples - không có khuyết tật)."""
    if not ok_dir or not ok_dir.exists():
        return []
    return [p for p in sorted(ok_dir.rglob("*")) if p.suffix.lower() in IMAGE_EXTS]


def validate_yolo_labels(labeled_pairs: List[tuple[Path, Path]], class_count: int) -> List[str]:
    errors = []
    for image_path, label_path in labeled_pairs:
        try:
            lines = label_path.read_text(encoding="utf-8").splitlines()
        except (OSError, UnicodeError) as exc:
            errors.append(f"{label_path}: cannot read label file ({exc})")
            continue

        for line_number, line in enumerate(lines, start=1):
            parts = line.split()
            if len(parts) != 5:
                errors.append(f"{label_path}:{line_number}: expected 5 columns (class, x, y, width, height)")
                continue
            try:
                class_id = int(parts[0])
                coordinates = [float(value) for value in parts[1:]]
            except ValueError:
                errors.append(f"{label_path}:{line_number}: class and coordinates must be numeric")
                continue
            if not 0 <= class_id < class_count:
                errors.append(f"{label_path}:{line_number}: class id {class_id} is outside 0..{class_count - 1}")
            if not all(math.isfinite(value) for value in coordinates):
                errors.append(f"{label_path}:{line_number}: coordinates must be finite numbers")
            elif not (
                0 <= coordinates[0] <= 1
                and 0 <= coordinates[1] <= 1
                and 0 < coordinates[2] <= 1
                and 0 < coordinates[3] <= 1
            ):
                errors.append(f"{label_path}:{line_number}: normalized box values must be within [0, 1] and size must be positive")
    return errors


def build_merged_dataset(source_dirs: List[Path], ok_dir: Optional[Path], output_dir: Path, class_names: List[str]):
    labeled_pairs = collect_labeled_images(source_dirs)
    ok_images = collect_ok_images(ok_dir)

    if not class_names:
        raise ValueError("At least one class name is required.")
    label_errors = validate_yolo_labels(labeled_pairs, len(class_names))
    if label_errors:
        preview = "\n".join(f"- {error}" for error in label_errors[:20])
        more = f"\n- ... and {len(label_errors) - 20} more error(s)" if len(label_errors) > 20 else ""
        raise ValueError(f"Found {len(label_errors)} invalid YOLO label(s):\n{preview}{more}")

    label_map: Dict[Path, Path | None] = {img: lbl for img, lbl in labeled_pairs}
    for ok_img in ok_images:
        label_map[ok_img] = None

    all_images = list(label_map.keys())
    if not all_images:
        print("[LOI] Khong tim thay anh nao de gop.")
        return

    splits = group_split_by_object(all_images, train_ratio=0.7, val_ratio=0.2)

    for split_name, imgs in splits.items():
        img_out_dir = output_dir / split_name / "images"
        lbl_out_dir = output_dir / split_name / "labels"
        img_out_dir.mkdir(parents=True, exist_ok=True)
        lbl_out_dir.mkdir(parents=True, exist_ok=True)

        for idx, img_path in enumerate(imgs):
            dest_name = f"{split_name}_{idx:05d}_{img_path.name}"
            shutil.copy2(img_path, img_out_dir / dest_name)

            src_lbl = label_map.get(img_path)
            dest_lbl = lbl_out_dir / Path(dest_name).with_suffix(".txt").name
            if src_lbl and src_lbl.exists():
                shutil.copy2(src_lbl, dest_lbl)
            else:
                # Ảnh sạch OK -> tạo file nhãn rỗng chuẩn YOLO background
                dest_lbl.write_text("", encoding="utf-8")

    # Sinh file data.yaml chuẩn YOLOv8
    yaml_lines = [
        f"path: {output_dir.resolve().as_posix()}",
        "train: train/images",
        "val: val/images",
        "test: test/images",
        "",
        "names:",
    ]
    for idx, name in enumerate(class_names):
        yaml_lines.append(f"  {idx}: {name}")

    yaml_path = output_dir / "data.yaml"
    yaml_path.write_text("\n".join(yaml_lines) + "\n", encoding="utf-8")

    print("=====================================================")
    print(" DA GOP & CHIA TAP DU LIEU CHUAN YOLOV8 THANH CONG ")
    print(f" Tong anh co nhan : {len(labeled_pairs)}")
    print(f" Tong anh sach OK : {len(ok_images)}")
    print(f" Train/Val/Test   : {len(splits['train'])} / {len(splits['val'])} / {len(splits['test'])}")
    print(f" File cau hinh    : {yaml_path.resolve()}")
    print("=====================================================")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Gộp nhiều bộ dữ liệu bề mặt thành chuẩn YOLOv8")
    parser.add_argument("--sources", nargs="+", required=True, help="Danh sách thư mục dataset có ảnh + nhãn YOLO")
    parser.add_argument("--ok-dir", type=str, default="", help="Thư mục ảnh bề mặt sạch (không lỗi)")
    parser.add_argument("--out", type=str, default="./merged_surface_dataset", help="Thư mục đầu ra")
    args = parser.parse_args()

    try:
        build_merged_dataset(
            source_dirs=[Path(s) for s in args.sources],
            ok_dir=Path(args.ok_dir) if args.ok_dir else None,
            output_dir=Path(args.out),
            class_names=STANDARD_CLASSES,
        )
    except ValueError as exc:
        parser.error(str(exc))
