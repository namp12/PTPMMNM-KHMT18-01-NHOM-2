#!/usr/bin/env bash
set -euo pipefail

# Script khoi dong nhanh Python FastAPI + PHP Web Server tren Ubuntu / WSL
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PYTHON_DIR="$ROOT_DIR/service-python"
PHP_PUBLIC_DIR="$ROOT_DIR/app-php/public"
ENV_FILE="$ROOT_DIR/.env"

echo "========================================================"
echo "  KHOI DONG HE THONG KIEM DINH LOI BE MAT (UBUNTU / WSL)"
echo "========================================================"

# 1. Khoi dong MySQL neu chua chay
if command -v service >/dev/null 2>&1; then
    if ! sudo service mysql status >/dev/null 2>&1; then
        echo "[0/3] Dang bat MySQL Server..."
        sudo service mysql start || true
    fi
fi

# 2. Tu dong dong bo tai khoan MySQL & chay migration neu thieu bang
if command -v mysql >/dev/null 2>&1 && [ -f "$ENV_FILE" ]; then
    DB_NAME="$(grep -E '^DB_NAME=' "$ENV_FILE" | head -n1 | cut -d= -f2- | tr -d '\r\n"'\'' ')"
    DB_USER="$(grep -E '^DB_USER=' "$ENV_FILE" | head -n1 | cut -d= -f2- | tr -d '\r\n"'\'' ')"
    DB_PASS="$(grep -E '^DB_PASS=' "$ENV_FILE" | head -n1 | cut -d= -f2- | tr -d '\r\n"'\''')"
    DB_NAME="${DB_NAME:-surface_defect_db}"
    DB_USER="${DB_USER:-qc_app}"

    if [ -n "$DB_USER" ] && [ "$DB_USER" != "root" ]; then
        echo "[0/3] Dang kiem tra & dong bo quyen MySQL cho '${DB_USER}'..."
        ESC_PASS="${DB_PASS//\'/\'\'}"
        sudo mysql -e "
            CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
            CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${ESC_PASS}';
            ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${ESC_PASS}';
            CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${ESC_PASS}';
            ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${ESC_PASS}';
            GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
            GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
            FLUSH PRIVILEGES;
        " 2>/dev/null || true
    fi

    # Neu thieu bang cot loi hoac bang QMS/Director moi nhat thi tu dong nap migrations 001..007
    HAS_OUTBOX="$(sudo mysql -N -s -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}' AND table_name='company_settings';" 2>/dev/null || echo 0)"
    HAS_USERS="$(sudo mysql -N -s -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}' AND table_name='users';" 2>/dev/null || echo 0)"
    if [ "${HAS_USERS:-0}" = "0" ] || [ "${HAS_OUTBOX:-0}" = "0" ]; then
        echo "[0/3] Phat hien CSDL chua du bang, dang tu dong nap migrations..."
        for mf in "$ROOT_DIR"/database/migrations/*.sql; do
            [ -f "$mf" ] && sudo mysql "$DB_NAME" < "$mf" 2>/dev/null || true
        done
        if [ "${HAS_USERS:-0}" = "0" ] && [ -f "$ROOT_DIR/database/seed/001_seed.sql" ]; then
            sudo mysql "$DB_NAME" < "$ROOT_DIR/database/seed/001_seed.sql" 2>/dev/null || true
        fi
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
    exec php -d upload_max_filesize=64M -d post_max_size=64M -d max_file_uploads=200 -d max_execution_time=300 -S 127.0.0.1:8080
) &
PHP_PID=$!

echo ""
echo "He thong da san sang! Nhan Ctrl+C de dung."
echo " - Web QC (mo tren trinh duyet Windows): http://127.0.0.1:8080"
echo " - Swagger API AI (Python)            : http://127.0.0.1:8000/docs"
echo ""

wait "$PY_PID" "$PHP_PID"
