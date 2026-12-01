#!/usr/bin/env bash
set -euo pipefail

# Script khoi tao CSDL MySQL tren Ubuntu / WSL
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SCHEMA_SQL="$ROOT_DIR/database/migrations/001_schema.sql"
SEED_SQL="$ROOT_DIR/database/seed/001_seed.sql"
ENV_FILE="$ROOT_DIR/.env"

echo "========================================================"
echo "  KHOI TAO MYSQL DATABASE TREN UBUNTU / WSL (DE 23)"
echo "========================================================"

if ! command -v mysql >/dev/null 2>&1; then
    echo "[LOI] Chua cai dat mysql-server/mysql-client. Hay chay:"
    echo "      sudo apt update && sudo apt install -y mysql-server"
    exit 1
fi

echo "[1/4] Kiem tra va khoi dong dich vu MySQL..."
if ! sudo service mysql status >/dev/null 2>&1; then
    sudo service mysql start
fi

if [ ! -f "$SCHEMA_SQL" ] || [ ! -f "$SEED_SQL" ]; then
    echo "[LOI] Khong tim thay file SQL trong $ROOT_DIR/database/"
    exit 1
fi

echo "[2/4] Dang nap schema (001_schema.sql)..."
sudo mysql < "$SCHEMA_SQL"

echo "[3/4] Dang nap du lieu mau (001_seed.sql)..."
sudo mysql < "$SEED_SQL"

# Doc thong tin user tu .env (hoac mac dinh qc_app tranh loi auth_socket cua root)
DB_USER="qc_app"
DB_PASS="QcApp@2026"
if [ -f "$ENV_FILE" ]; then
    ENV_USER=$(grep -E '^DB_USER=' "$ENV_FILE" | head -n1 | cut -d'=' -f2- | tr -d '\r"'\'' ')
    ENV_PASS=$(grep -E '^DB_PASS=' "$ENV_FILE" | head -n1 | cut -d'=' -f2- | tr -d '\r"'\'' ')
    if [ -n "$ENV_USER" ] && [ "$ENV_USER" != "root" ]; then
        DB_USER="$ENV_USER"
        if [ -n "$ENV_PASS" ]; then
            DB_PASS="$ENV_PASS"
        fi
    fi
fi

echo "[4/4] Cau hinh tai khoan MySQL cho PHP ($DB_USER@127.0.0.1)..."
sudo mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}'; GRANT ALL PRIVILEGES ON surface_defect_db.* TO '${DB_USER}'@'127.0.0.1'; FLUSH PRIVILEGES;"

echo ""
echo "[THANH CONG] Da khoi tao 'surface_defect_db'!"
echo "Hay dam bao trong .env co:"
echo "  DB_HOST=127.0.0.1"
echo "  DB_USER=${DB_USER}"
echo "  DB_PASS=${DB_PASS}"
