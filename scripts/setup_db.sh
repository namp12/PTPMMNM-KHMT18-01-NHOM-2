#!/usr/bin/env bash
set -euo pipefail

# Script khoi tao CSDL MySQL tren Ubuntu / WSL
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SCHEMA_SQL="$ROOT_DIR/database/migrations/001_schema.sql"
QUALITY_SQL="$ROOT_DIR/database/migrations/002_batch_quality_actions.sql"
QMS_SQL="$ROOT_DIR/database/migrations/003_qms_ncr_capa.sql"
QMS_P1_SQL="$ROOT_DIR/database/migrations/004_qms_phase1_foundation.sql"
QMS_P2_SQL="$ROOT_DIR/database/migrations/005_qms_phase2_enterprise.sql"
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

echo "[1/6] Kiem tra va khoi dong dich vu MySQL..."
if ! sudo service mysql status >/dev/null 2>&1; then
    sudo service mysql start
fi

if [ ! -f "$SCHEMA_SQL" ] || [ ! -f "$QUALITY_SQL" ] || [ ! -f "$QMS_SQL" ]; then
    echo "[LOI] Khong tim thay file SQL trong $ROOT_DIR/database/"
    exit 1
fi

echo "[2/6] Dang nap schema (001_schema.sql)..."
sudo mysql < "$SCHEMA_SQL"

echo "[3/6] Dang nap mo rong quan ly lo (002_batch_quality_actions.sql)..."
sudo mysql < "$QUALITY_SQL"

echo "[4/7] Dang nap QMS NCR/CAPA (003_qms_ncr_capa.sql)..."
sudo mysql < "$QMS_SQL"

if [ -f "$QMS_P1_SQL" ]; then
    echo "[5/8] Dang nap QMS Phase 1 Foundation (004_qms_phase1_foundation.sql)..."
    sudo mysql < "$QMS_P1_SQL"
fi

if [ -f "$QMS_P2_SQL" ]; then
    echo "[6/8] Dang nap QMS Phase 2 Enterprise (005_qms_phase2_enterprise.sql)..."
    sudo mysql < "$QMS_P2_SQL"
fi

if [ -f "$SEED_SQL" ]; then
    echo "[5/6] Dang nap du lieu mau (001_seed.sql)..."
    sudo mysql < "$SEED_SQL"
else
    echo "[5/6] Bo qua seed demo: khong tim thay database/seed/001_seed.sql."
fi

# Doc thong tin user tu .env (hoac sinh mat khau ngau nhien cho qc_app)
DB_USER="qc_app"
DB_PASS=""
if [ -f "$ENV_FILE" ]; then
    ENV_USER=$(grep -E '^DB_USER=' "$ENV_FILE" | head -n1 | cut -d'=' -f2- | tr -d '\r"'\'' ')
    ENV_PASS=$(grep -E '^DB_PASS=' "$ENV_FILE" | head -n1 | cut -d'=' -f2- | tr -d '\r"'\'' ')
    if [ -n "$ENV_USER" ] && [ "$ENV_USER" != "root" ]; then
        DB_USER="$ENV_USER"
        DB_PASS="$ENV_PASS"
    fi
fi

if [ -z "$DB_PASS" ]; then
    DB_PASS="$(openssl rand -hex 12)"
fi

echo "[6/6] Cau hinh tai khoan MySQL cho PHP ($DB_USER@127.0.0.1)..."
sudo mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}'; GRANT ALL PRIVILEGES ON surface_defect_db.* TO '${DB_USER}'@'127.0.0.1'; FLUSH PRIVILEGES;"

echo ""
echo "[THANH CONG] Da khoi tao 'surface_defect_db'!"
echo "Hay dam bao trong .env co:"
echo "  DB_HOST=127.0.0.1"
echo "  DB_USER=${DB_USER}"
echo "  DB_PASS=${DB_PASS}"
