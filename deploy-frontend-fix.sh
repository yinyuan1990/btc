#!/bin/bash
set -e
cd /www/otc/ZNHyue

echo "=== 重建 web-frontend ==="
docker compose build --no-cache web-frontend

echo ""
echo "=== 重启 web-frontend ==="
docker compose up -d web-frontend

echo ""
echo "=== Done ==="
