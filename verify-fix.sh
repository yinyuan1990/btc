#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project
echo "=== Check C2CController for excludeUserId ==="
grep -n "excludeUserId\|auth('api')\|user_id.*!=" app/Http/Controllers/Api/Escrow/C2CController.php

echo ""
echo "=== Check EscrowOrderService for self-match prevention ==="
grep -n "user_id.*!=.*memberId\|deposit_amount.*>=.*usdtAmount" app/Services/Escrow/EscrowOrderService.php
