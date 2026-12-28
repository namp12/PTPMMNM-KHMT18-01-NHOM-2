#!/usr/bin/env python3
import os
import sys
import zipfile


def main() -> int:
    if len(sys.argv) < 4:
        return 2
    zip_path = sys.argv[1]
    out_dir = sys.argv[2]
    max_file_bytes = int(sys.argv[3])
    max_total_bytes = 80 * 1024 * 1024
    allowed_ext = (".jpg", ".jpeg", ".png", ".bmp")

    os.makedirs(out_dir, exist_ok=True)
    total_bytes = 0
    count = 0

    with zipfile.ZipFile(zip_path, "r") as zf:
        for info in zf.infolist():
            name = info.filename
            base = os.path.basename(name)
            if info.is_dir() or ".." in name or not base or base.startswith("."):
                continue
            if not base.lower().endswith(allowed_ext):
                continue
            if info.file_size <= 0 or info.file_size > max_file_bytes:
                continue
            if total_bytes + info.file_size > max_total_bytes:
                continue
            data = zf.read(info)
            if len(data) > max_file_bytes:
                continue
            total_bytes += len(data)
            count += 1
            dest = os.path.join(out_dir, f"{count:02d}_{base}")
            with open(dest, "wb") as f:
                f.write(data)
            if count >= 50:
                break
    return 0


if __name__ == "__main__":
    sys.exit(main())
