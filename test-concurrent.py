#!/usr/bin/env python3
"""Concurrent forex buy order test: cancel all active orders, then fire 2 orders simultaneously"""
import hashlib
import time
import uuid
import requests
import threading
import paramiko

API_BASE = 'http://111.170.34.80:8000/api/forex/order'
APPID = 'FX2AD8E32A053204CA'
SECRET = '86375232025b5ef8ace19d104fe8702705de298dfabf9e40a0f3d2aff49901bb'

SERVER = '111.170.34.80'
SSH_USER = 'root'
SSH_PASS = 'ojt574zk'


def sign_params(params: dict) -> dict:
    ts = str(int(time.time()))
    p = dict(params)
    p['appid'] = APPID
    p['timestamp'] = ts
    sorted_p = dict(sorted(p.items()))
    raw = requests.compat.urlencode(sorted_p) + SECRET + ts
    p['sign'] = hashlib.md5(raw.encode()).hexdigest()
    return p


def cancel_all_active_orders():
    """Cancel all uncompleted escrow orders via MySQL"""
    print("=" * 60)
    print("[Step 0] Cancelling all active orders...")
    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    ssh.connect(SERVER, port=22, username=SSH_USER, password=SSH_PASS)

    cmd = '''cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -u root -proot blockchain -e "UPDATE escrow_orders SET status=4 WHERE status NOT IN (3,4);" 2>&1 | grep -v Warning'''
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    print(f"  {stdout.read().decode().strip()}")

    cmd2 = '''cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -u root -proot blockchain -e "SELECT COUNT(*) as active FROM escrow_orders WHERE status NOT IN (3,4);" 2>&1 | grep -v Warning'''
    stdin, stdout, stderr = ssh.exec_command(cmd2, timeout=15)
    print(f"  Remaining active: {stdout.read().decode().strip()}")

    cmd3 = '''cd /www/otc/ZNHyue && docker compose exec -T redis redis-cli -n 1 KEYS "*online*"'''
    stdin, stdout, stderr = ssh.exec_command(cmd3, timeout=10)
    out = stdout.read().decode().strip()
    stderr.read()
    print(f"  Online keys: {out}")

    ssh.close()
    print()


def create_buy_order(order_idx, results):
    """Create a forex buy order"""
    forex_id = f"FXTEST{int(time.time())}{uuid.uuid4().hex[:6].upper()}"
    params = sign_params({
        'forex_order_id': forex_id,
        'usdt_amount': '10',
        'pay_method': 'bank',
    })
    try:
        r = requests.post(f'{API_BASE}/buy', data=params, timeout=30)
        data = r.json()
        results[order_idx] = {
            'forex_id': forex_id,
            'code': data.get('code'),
            'message': data.get('message'),
            'order_no': data.get('data', {}).get('order_no') if data.get('data') else None,
            'merchant_id': data.get('data', {}).get('merchant_id') if data.get('data') else None,
        }
    except Exception as e:
        results[order_idx] = {'forex_id': forex_id, 'error': str(e)}


def read_pplj():
    """Read last part of pplj.txt from server"""
    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    ssh.connect(SERVER, port=22, username=SSH_USER, password=SSH_PASS)
    cmd = 'cd /www/otc/ZNHyue && docker compose exec -T php tail -60 /var/www/html/pplj.txt 2>/dev/null'
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    out = stdout.read().decode()
    stderr.read()
    ssh.close()
    return out


def run_test(test_num):
    print("=" * 60)
    print(f"[Test {test_num}] Firing 2 concurrent buy orders (10U, bank)...")

    results = {}
    threads = []
    for i in range(2):
        t = threading.Thread(target=create_buy_order, args=(i, results))
        threads.append(t)

    for t in threads:
        t.start()
    for t in threads:
        t.join()

    print(f"\n[Test {test_num}] Results:")
    matched_merchants = []
    for i in range(2):
        r = results.get(i, {})
        status = "MATCHED" if r.get('code') == 0 else "FAILED"
        mid = r.get('merchant_id', 'N/A')
        print(f"  Order {i}: {status} | merchant_id={mid} | order_no={r.get('order_no', 'N/A')} | msg={r.get('message', r.get('error', 'N/A'))}")
        if r.get('code') == 0:
            matched_merchants.append(mid)

    if len(matched_merchants) == 2:
        if matched_merchants[0] != matched_merchants[1]:
            print(f"  >>> PASS: Orders distributed to different merchants: {matched_merchants}")
        else:
            print(f"  >>> WARN: Both orders went to same merchant: {matched_merchants}")
    else:
        print(f"  >>> Only {len(matched_merchants)}/2 matched")
    print()


if __name__ == '__main__':
    cancel_all_active_orders()

    time.sleep(1)
    run_test(1)

    time.sleep(2)
    cancel_all_active_orders()

    time.sleep(1)
    run_test(2)

    print("=" * 60)
    print("[pplj.txt log tail]:")
    print(read_pplj())
