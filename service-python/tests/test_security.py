import struct
import sys
import zipfile
import zlib
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from app.preprocess import extract_image_dimensions, is_within_pixel_limit


def _build_png_header(width: int, height: int) -> bytes:
    def chunk(tag: bytes, data: bytes) -> bytes:
        return struct.pack("!I", len(data)) + tag + data + struct.pack("!I", zlib.crc32(tag + data) & 0xFFFFFFFF)

    ihdr = struct.pack("!IIBBBBB", width, height, 8, 2, 0, 0, 0)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", ihdr) + chunk(b"IEND", b"")


def _build_bmp_header(width: int, height: int) -> bytes:
    return b"BM" + struct.pack("<IHHI", 54, 0, 0, 54) + struct.pack("<Iii", 40, width, height) + (b"\x00" * 28)


def _build_jpeg_sof0(width: int, height: int) -> bytes:
    sof0_payload = struct.pack("!HBHHB", 17, 8, height, width, 3) + (b"\x01\x11\x00" * 3)
    return b"\xff\xd8\xff\xe0\x00\x04\x00\x00\xff\xc0" + sof0_payload + b"\xff\xd9"


def test_image_dimension_extraction_and_pixel_bomb_guard():
    png_ok = _build_png_header(640, 480)
    assert extract_image_dimensions(png_ok) == (640, 480)
    assert is_within_pixel_limit(png_ok, max_pixels=25_000_000) is True

    png_bomb = _build_png_header(20000, 20000)
    assert extract_image_dimensions(png_bomb) == (20000, 20000)
    assert is_within_pixel_limit(png_bomb, max_pixels=25_000_000) is False

    bmp_bomb = _build_bmp_header(10000, -10000)
    assert extract_image_dimensions(bmp_bomb) == (10000, 10000)
    assert is_within_pixel_limit(bmp_bomb, max_pixels=25_000_000) is False

    jpg_ok = _build_jpeg_sof0(1920, 1080)
    assert extract_image_dimensions(jpg_ok) == (1920, 1080)
    assert is_within_pixel_limit(jpg_ok, max_pixels=25_000_000) is True


def test_safe_extract_zip_blocks_zip_slip_disallowed_ext_and_zip_bomb(tmp_path, safe_extract_fn=None, app_config=None):
    if safe_extract_fn is None or app_config is None:
        from app.main import _safe_extract_zip as safe_extract_fn
        from app.config import config as app_config
    # 1. Block Zip Slip traversal
    traversal_zip = tmp_path / "slip.zip"
    with zipfile.ZipFile(traversal_zip, "w") as zf:
        zf.writestr("../../outside.txt", "pwned")
    try:
        safe_extract_fn(str(traversal_zip), str(tmp_path / "out1"))
    except ValueError:
        pass
    else:
        raise AssertionError("Zip Slip must raise ValueError")

    # 2. Block executable / script files inside dataset zip
    script_zip = tmp_path / "script.zip"
    with zipfile.ZipFile(script_zip, "w") as zf:
        zf.writestr("data.yaml", "nc: 1\nnames: ['scratches']\n")
        zf.writestr("images/train/shell.php", "<?php system($_GET['c']); ?>")
    try:
        safe_extract_fn(str(script_zip), str(tmp_path / "out2"))
    except ValueError:
        pass
    else:
        raise AssertionError("Disallowed file extension must raise ValueError")

    # 3. Block Zip Bomb exceeding MAX_RETRAIN_UNZIP_BYTES
    orig_limit = app_config.MAX_RETRAIN_UNZIP_BYTES
    app_config.MAX_RETRAIN_UNZIP_BYTES = 1024
    try:
        bomb_zip = tmp_path / "bomb.zip"
        with zipfile.ZipFile(bomb_zip, "w", compression=zipfile.ZIP_DEFLATED) as zf:
            zf.writestr("labels/train/huge.txt", "0 " * 2000)
        try:
            safe_extract_fn(str(bomb_zip), str(tmp_path / "out3"))
        except ValueError:
            pass
        else:
            raise AssertionError("Zip Bomb must raise ValueError")
    finally:
        app_config.MAX_RETRAIN_UNZIP_BYTES = orig_limit

    # 4. Allow valid YOLO dataset zip
    valid_zip = tmp_path / "valid.zip"
    with zipfile.ZipFile(valid_zip, "w") as zf:
        zf.writestr("data.yaml", "nc: 1\nnames: ['scratches']\n")
        zf.writestr("labels/train/img1.txt", "0 0.5 0.5 0.2 0.2\n")
    out_valid = tmp_path / "out_valid"
    safe_extract_fn(str(valid_zip), str(out_valid))
    assert (out_valid / "data.yaml").is_file()
    assert (out_valid / "labels" / "train" / "img1.txt").is_file()
