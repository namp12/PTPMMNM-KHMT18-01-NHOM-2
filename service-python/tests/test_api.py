import base64
import struct
import sys
import zlib
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from fastapi.testclient import TestClient
from app.main import app

client = TestClient(app)


def _create_dummy_png_bytes(width: int = 120, height: int = 120) -> bytes:
    """Tạo ảnh PNG hợp lệ tối giản trong bộ nhớ để test không cần file ngoài."""
    raw = b"".join(b"\x00" + (b"\xc8\xc8\xc8" * width) for _ in range(height))
    def chunk(tag: bytes, data: bytes) -> bytes:
        return struct.pack("!I", len(data)) + tag + data + struct.pack("!I", zlib.crc32(tag + data) & 0xFFFFFFFF)
    ihdr = struct.pack("!IIBBBBB", width, height, 8, 2, 0, 0, 0)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", ihdr) + chunk(b"IDAT", zlib.compress(raw)) + chunk(b"IEND", b"")


def test_health_check():
    """Test endpoint kiểm tra sức khỏe hệ thống."""
    response = client.get("/health")
    assert response.status_code == 200
    data = response.json()
    assert data["status"] == "healthy"
    assert "defect_classes" in data
    assert len(data["defect_classes"]) > 0


def test_list_classes():
    """Test endpoint lấy danh sách lớp lỗi."""
    response = client.get("/v1/classes")
    assert response.status_code == 200
    data = response.json()
    assert "classes" in data
    assert "crazing" in data["classes"]


def test_inspect_valid_image():
    """Test gọi API /v1/inspect với đầy đủ trường và ảnh PNG hợp lệ."""
    png_bytes = _create_dummy_png_bytes()
    files = {"file": ("surface_ok.png", png_bytes, "image/png")}
    data = {"product_code": "DEMO-023", "confidence_threshold": "0.45"}
    response = client.post("/v1/inspect", files=files, data=data)
    assert response.status_code == 200
    body = response.json()
    assert body["success"] is True
    assert body["product_code"] == "DEMO-023"
    assert body["status"] in ("OK", "DEFECT")
    assert "model_version" in body
    assert 0.0 <= body["max_confidence"] <= 1.0


def test_inspect_missing_product_code():
    """Test thiếu trường product_code phải trả 422 và chỉ đúng tên trường."""
    png_bytes = _create_dummy_png_bytes()
    files = {"file": ("surface_ok.png", png_bytes, "image/png")}
    response = client.post("/v1/inspect", files=files)
    assert response.status_code == 422
    body = response.json()
    assert body["field"] == "product_code"


def test_inspect_missing_file():
    """Test gọi API inspect khi thiếu file phải chỉ rõ trường file."""
    response = client.post("/v1/inspect", data={"product_code": "DEMO-023"})
    assert response.status_code == 422
    body = response.json()
    assert body["field"] == "file"


def test_inspect_invalid_file_type():
    """Test gọi API inspect với tệp văn bản thay vì ảnh."""
    files = {"file": ("test.txt", b"Day khong phai la file anh", "text/plain")}
    response = client.post("/v1/inspect", files=files, data={"product_code": "DEMO-023"})
    assert response.status_code in [400, 422]
    assert response.json()["field"] == "file"


def test_inspect_invalid_threshold():
    """Test ngưỡng tin cậy ngoài miền [0.05, 0.99] phải chỉ rõ trường confidence_threshold."""
    png_bytes = _create_dummy_png_bytes()
    files = {"file": ("surface_ok.png", png_bytes, "image/png")}
    response = client.post(
        "/v1/inspect",
        files=files,
        data={"product_code": "DEMO-023", "confidence_threshold": "1.5"}
    )
    assert response.status_code == 422
    assert response.json()["field"] == "confidence_threshold"


def test_inspect_base64_valid():
    """Test endpoint /v1/inspect-base64 với ảnh hợp lệ."""
    b64 = base64.b64encode(_create_dummy_png_bytes()).decode("utf-8")
    payload = {
        "product_code": "DEMO-023-B64",
        "image_base64": b64,
        "confidence_threshold": 0.45
    }
    response = client.post("/v1/inspect-base64", json=payload)
    assert response.status_code == 200
    body = response.json()
    assert body["product_code"] == "DEMO-023-B64"
    assert body["status"] in ("OK", "DEFECT")


def test_stats_and_uncertainty_samples():
    """Test thống kê /v1/stats được cập nhật và /v1/uncertainty-samples lọc đúng thứ tự bất định."""
    from app import main as api_main
    from app.schemas import BoundingBox, DefectItem

    api_main.RECENT_PREDICTIONS.clear()
    api_main._record_inference_telemetry(
        "HIGH-CONF",
        [DefectItem(defect_type="scratches", confidence=0.92, box=BoundingBox(x1=0, y1=0, x2=10, y2=10))],
        12.5,
    )
    api_main._record_inference_telemetry(
        "LOW-CONF-1",
        [DefectItem(defect_type="crazing", confidence=0.41, box=BoundingBox(x1=0, y1=0, x2=10, y2=10))],
        15.0,
    )
    api_main._record_inference_telemetry(
        "MIXED-CONF",
        [
            DefectItem(defect_type="scratches", confidence=0.95, box=BoundingBox(x1=0, y1=0, x2=10, y2=10)),
            DefectItem(defect_type="inclusion", confidence=0.35, box=BoundingBox(x1=20, y1=20, x2=30, y2=30)),
        ],
        18.0,
    )
    api_main._record_inference_telemetry("CLEAN-OK", [], 9.0)

    stats_resp = client.get("/v1/stats")
    assert stats_resp.status_code == 200
    stats = stats_resp.json()
    assert stats["total_requests"] >= 4
    assert stats["total_defects"] >= 4

    resp = client.get("/v1/uncertainty-samples?threshold=0.6&limit=10")
    assert resp.status_code == 200
    data = resp.json()
    assert data["count"] == 2
    # Most uncertain (min_confidence 0.35) comes first, OK sample excluded by default
    assert [s["product_code"] for s in data["samples"]] == ["MIXED-CONF", "LOW-CONF-1"]

    resp_with_ok = client.get("/v1/uncertainty-samples?threshold=0.6&limit=10&include_ok=true")
    assert resp_with_ok.status_code == 200
    assert resp_with_ok.json()["count"] == 3

