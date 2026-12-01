#!/usr/bin/env bash
set -euo pipefail

# Script khoi dong nhanh Python FastAPI + PHP Web Server tren Ubuntu / WSL
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PYTHON_DIR="$ROOT_DIR/service-python"
PHP_PUBLIC_DIR="$ROOT_DIR/app-php/public"

echo "========================================================"
echo "  KHOI DONG HE THONG KIEM DINH LOI BE MAT (UBUNTU / WSL)"
echo "========================================================"

# Khoi dong MySQL neu chua chay
if command -v service >/dev/null 2>&1; then
    if ! sudo service mysql status >/dev/null 2>&1; then
        echo "[0/2] Dang bat MySQL Server..."
        sudo service mysql start || true
    fi
fi

# Chon Python trong venv neu co (uu tien venv tren ext4 cua WSL de dat toc do cao)
if [ -x "$HOME/.venvs/surface-defect/bin/python" ]; then
    PY_BIN="$HOME/.venvs/surface-defect/bin/python"
elif [ -x "$PYTHON_DIR/venv/bin/python" ]; then
    PY_BIN="$PYTHON_DIR/venv/bin/python"
elif [ -x "$PYTHON_DIR/.venv/bin/python" ]; then
    PY_BIN="$PYTHON_DIR/.venv/bin/python"
else
    PY_BIN="$(command -v python3 || command -v python)"
fi

if ! command -v php >/dev/null 2>&1; then
    echo "[LOI] Chua cai PHP CLI. Hay chay: sudo apt install -y php php-cli php-mysql php-curl php-mbstring"
    exit 1
fi

cleanup() {
    echo ""
    echo "Dang dung cac dich vu..."
    [ -n "${PY_PID:-}" ] && kill "$PY_PID" 2>/dev/null || true
    [ -n "${PHP_PID:-}" ] && kill "$PHP_PID" 2>/dev/null || true
    exit 0
}
trap cleanup INT TERM

echo "[1/2] Dang chay Python FastAPI tai http://127.0.0.1:8000 ..."
(
    cd "$PYTHON_DIR"
    exec "$PY_BIN" -m uvicorn app.main:app --host 127.0.0.1 --port 8000 --reload
) &
PY_PID=$!

echo "[2/2] Dang chay PHP Web App tai http://127.0.0.1:8080 ..."
(
    cd "$PHP_PUBLIC_DIR"
    exec php -S 127.0.0.1:8080
) &
PHP_PID=$!

echo ""
echo "He thong da san sang! Nhan Ctrl+C de dung."
echo " - Web QC (mo tren trinh duyet Windows): http://127.0.0.1:8080"
echo " - Swagger API AI (Python)            : http://127.0.0.1:8000/docs"
echo ""

wait "$PY_PID" "$PHP_PID"
