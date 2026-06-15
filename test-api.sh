#!/bin/bash
# 登录获取token
RESP=$(curl -s -X POST http://127.0.0.1:8000/admin-api/login \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json' \
  -d '{"username":"admin","password":"admin123"}')

echo "Login response: $RESP"

TOKEN=$(echo "$RESP" | python3 -c 'import sys,json; d=json.load(sys.stdin); print(d.get("data",{}).get("token",d.get("token","")))' 2>/dev/null)

if [ -z "$TOKEN" ]; then
  echo "Login failed, trying password: 123456"
  RESP=$(curl -s -X POST http://127.0.0.1:8000/admin-api/login \
    -H 'Content-Type: application/json' \
    -H 'Accept: application/json' \
    -d '{"username":"admin","password":"123456"}')
  echo "Login response: $RESP"
  TOKEN=$(echo "$RESP" | python3 -c 'import sys,json; d=json.load(sys.stdin); print(d.get("data",{}).get("token",d.get("token","")))' 2>/dev/null)
fi

echo "TOKEN: $TOKEN"
echo ""
echo "=== contract-config/overview ==="
curl -s http://127.0.0.1:8000/admin-api/admin/contract-config/overview \
  -H 'Accept: application/json' \
  -H "Authorization: Bearer $TOKEN"
echo ""
echo ""
echo "=== hy.txt ==="
cat /www/otc/ZNHyue/hy.txt 2>/dev/null || echo "(empty)"
