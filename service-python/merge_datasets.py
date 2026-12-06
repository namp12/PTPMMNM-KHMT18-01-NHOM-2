"""
Gộp NEU-DET (6 lớp) + GC10-DET (10 lớp) -> 15 lớp khuyết tật bề mặt thống nhất
và huấn luyện thành 1 file trọng số YOLOv8n duy nhất (models/best.pt).
"""

import shutil
from pathlib import Path

MERGED_CLASSES = [
    "crazing",          # 0 (NEU)
    "inclusion",        # 1 (NEU + GC10 shared)
    "patches",          # 2 (NEU)
    "pitted_surface",   # 3 (NEU)
    "rolled-in_scale",  # 4 (NEU)
    "scratches",        # 5 (NEU)
    "crease",           # 6 (GC10: 0)
    "crescent_gap",     # 7 (GC10: 1)
    "oil_spot",         # 8 (GC10: 3)
    "punching_hole",    # 9 (GC10: 4)
    "rolled_pit",       # 10 (GC10: 5)
    "silk_spot",        # 11 (GC10: 6)
    "waist_folding",    # 12 (GC10: 7)
    "water_spot",       # 13 (GC10: 8)
    "welding_line",     # 14 (GC10: 9)
]

NEU_MAP = {0: 0, 1: 1, 2: 2, 3: 3, 4: 4, 5: 5}
GC10_MAP = {0: 6, 1: 7, 2: 1, 3: 8, 4: 9, 5: 10, 6: 11, 7: 12, 8: 13, 9: 14}


def _copy_split(src_img_dir: Path, src_lbl_dir: Path, dst_img_dir: Path, dst_lbl_dir: Path, prefix: str, cls_map: dict) -> int:
    count = 0
    if not src_img_dir.is_dir():
        return 0
    for img_path in src_img_dir.iterdir():
        if img_path.suffix.lower() not in {".jpg", ".jpeg", ".png", ".bmp"}:
            continue
        stem = f"{prefix}_{img_path.stem}"
        shutil.copy2(img_path, dst_img_dir / f"{stem}{img_path.suffix.lower()}")

        lbl_src = src_lbl_dir / f"{img_path.stem}.txt"
        out_lines = []
        if lbl_src.is_file():
            for line in lbl_src.read_text(encoding="utf-8").splitlines():
                parts = line.strip().split()
                if len(parts) >= 5:
                    old_cls = int(float(parts[0]))
                    if old_cls in cls_map:
                        out_lines.append(f"{cls_map[old_cls]} " + " ".join(parts[1:5]))
        (dst_lbl_dir / f"{stem}.txt").write_text("\n".join(out_lines), encoding="utf-8")
        count += 1
    return count


def build_merged_dataset(out_root: Path) -> Path:
    neu_root = Path("/mnt/d/ptpmmnm/data/datasets/neu-det-yolo")
    gc10_root = Path("/mnt/d/ptpmmnm/data/datasets/gc10-det/data")

    for split in ("train", "val"):
        (out_root / "images" / split).mkdir(parents=True, exist_ok=True)
        (out_root / "labels" / split).mkdir(parents=True, exist_ok=True)

    n_tr = _copy_split(neu_root / "images" / "train", neu_root / "labels" / "train", out_root / "images" / "train", out_root / "labels" / "train", "neu", NEU_MAP)
    n_va = _copy_split(neu_root / "images" / "val", neu_root / "labels" / "val", out_root / "images" / "val", out_root / "labels" / "val", "neu", NEU_MAP)
    g_tr = _copy_split(gc10_root / "images" / "train", gc10_root / "labels" / "train", out_root / "images" / "train", out_root / "labels" / "train", "gc10", GC10_MAP)
    g_va = _copy_split(gc10_root / "images" / "valid", gc10_root / "labels" / "valid", out_root / "images" / "val", out_root / "labels" / "val", "gc10", GC10_MAP)

    print(f"[merge] Train={n_tr + g_tr} (NEU {n_tr} + GC10 {g_tr}), Val={n_va + g_va} (NEU {n_va} + GC10 {g_va})")

    yaml_path = out_root / "data.yaml"
    names_block = "\n".join(f"  {i}: {name}" for i, name in enumerate(MERGED_CLASSES))
    yaml_path.write_text(
        f"path: {out_root.resolve()}\n"
        f"train: images/train\n"
        f"val: images/val\n"
        f"nc: {len(MERGED_CLASSES)}\n"
        f"names:\n{names_block}\n",
        encoding="utf-8",
    )
    return yaml_path


if __name__ == "__main__":
    out_dir = Path("/mnt/d/ptpmmnm/data/datasets/merged-surface-15")
    yaml_file = build_merged_dataset(out_dir)
    print(f"[merge] Wrote {yaml_file}")
