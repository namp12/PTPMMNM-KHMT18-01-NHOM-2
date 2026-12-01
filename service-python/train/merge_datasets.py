"""
merge_datasets.py: Công cụ gộp nhiều bộ dữ liệu bề mặt (NEU-DET, GC10-DET,
ảnh tự chụp, ảnh bề mặt sạch OK) thành một bộ chuẩn YOLOv8 và chia tập theo
nhóm vật thể (group_split_by_object) để tránh rò rỉ dữ liệu.

Ví dụ sử dụng:
  python merge_datasets.py --sources D:/datasets/neu D:/datasets/self_captured --ok-dir D:/datasets/ok_surfaces --out D:/datasets/merged_surface
"""
import argparse
import shutil
from pathlib import Path
from typing import Dict, List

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
            if candidate_txt.exists():
                pairs.append((img_path, candidate_txt))
            elif labels_sibling.exists():
                pairs.append((img_path, labels_sibling))
    return pairs


def collect_ok_images(ok_dir: Path) -> List[Path]:
    """Thu thập ảnh bề mặt sạch (negative samples - không có khuyết tật)."""
    if not ok_dir or not ok_dir.exists():
        return []
    return [p for p in sorted(ok_dir.rglob("*")) if p.suffix.lower() in IMAGE_EXTS]


def build_merged_dataset(source_dirs: List[Path], ok_dir: Path, output_dir: Path, class_names: List[str]):
    labeled_pairs = collect_labeled_images(source_dirs)
    ok_images = collect_ok_images(ok_dir)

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

    build_merged_dataset(
        source_dirs=[Path(s) for s in args.sources],
        ok_dir=Path(args.ok_dir) if args.ok_dir else None,
        output_dir=Path(args.out),
        class_names=STANDARD_CLASSES,
    )
