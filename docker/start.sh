#!/usr/bin/env bash
set -euo pipefail

export PORT="${PORT:-8080}"
export STORAGE_DIR="${STORAGE_DIR:-/var/data/deped-medical-v2-data}"

mkdir -p "$STORAGE_DIR"
chown -R www-data:www-data "$STORAGE_DIR"

# Bind Apache dynamically to $PORT (required by Railway, Render, Fly.io)
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
if ! grep -q "^Listen ${PORT}" /etc/apache2/ports.conf; then
  echo "Listen ${PORT}" > /etc/apache2/ports.conf
fi

# Initialize MySQL/MariaDB schema & demo accounts on first boot
php /var/www/html/docker/init-db.php || true

# Start RapidOCR extraction daemon locally inside the container
/opt/ocr-venv/bin/python /var/www/html/ocr/server.py --engine auto &
OCR_PID=$!
trap 'kill "$OCR_PID" 2>/dev/null || true' EXIT

echo "[start] RapidOCR started (pid=${OCR_PID}); launching Apache on port ${PORT}..."
exec apache2-foreground
