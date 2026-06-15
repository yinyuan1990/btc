#!/bin/bash
echo "=== Check transaction status ==="

APPROVE_TX="0b7774d9ff098c5ea639e38e52af30b316d842e8f610200fd5b7cd21e53d38db"
DEPOSIT_TX="c9ad600bd5ad8da3a58524cc0f94ba2e272c4ed3709b85067619dab23e4f2f97"

echo "--- Approve TX: $APPROVE_TX ---"
curl -s -X POST https://api.shasta.trongrid.io/wallet/gettransactioninfobyid \
  -H "Content-Type: application/json" \
  -d "{\"value\":\"$APPROVE_TX\"}" | python3 -m json.tool 2>/dev/null || \
curl -s -X POST https://api.shasta.trongrid.io/wallet/gettransactioninfobyid \
  -H "Content-Type: application/json" \
  -d "{\"value\":\"$APPROVE_TX\"}"

echo ""
echo "--- Deposit TX: $DEPOSIT_TX ---"
curl -s -X POST https://api.shasta.trongrid.io/wallet/gettransactioninfobyid \
  -H "Content-Type: application/json" \
  -d "{\"value\":\"$DEPOSIT_TX\"}" | python3 -m json.tool 2>/dev/null || \
curl -s -X POST https://api.shasta.trongrid.io/wallet/gettransactioninfobyid \
  -H "Content-Type: application/json" \
  -d "{\"value\":\"$DEPOSIT_TX\"}"
