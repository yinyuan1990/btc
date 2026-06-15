#!/usr/bin/env python3
import hashlib, struct

ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz'

def hex_to_base58(hex_addr):
    addr_bytes = bytes.fromhex(hex_addr)
    h1 = hashlib.sha256(addr_bytes).digest()
    h2 = hashlib.sha256(h1).digest()
    checksum = h2[:4]
    full = addr_bytes + checksum
    
    num = int.from_bytes(full, 'big')
    result = ''
    while num > 0:
        num, mod = divmod(num, 58)
        result = ALPHABET[mod] + result
    
    for byte in full:
        if byte == 0:
            result = '1' + result
        else:
            break
    return result

addresses = {
    '414a0b4e44aa9dbfff4c17afc9e269d41cd85a8498': 'Order1 From',
    '41bb04de3bf144b1924400965ea82162240f3d5e7b': 'Order1 To',
    '41a1586251fb4d8a40b3155e6a16233f290c9ca91b': 'Order2 From/To (same!)',
}

print("=== Address Decoding ===")
for hex_addr, label in addresses.items():
    base58 = hex_to_base58(hex_addr)
    print(f"  {label}: {base58}")

# Also check what platform address and forex pool address are
import paramiko, sys
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

cmd = """cd /www/otc/ZNHyue && docker compose exec -T php sh -c 'grep -E "PLATFORM_ADDRESS|TRON_ADDRESS" /var/www/html/.env' 2>&1"""
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=10)
out = stdout.read().decode('utf-8', errors='replace')
print(f"\n=== .env addresses ===\n{out}")

php = r"""<?php
$pdo = new PDO('mysql:host=mysql;dbname=blockchain', 'root', 'root');
$r = $pdo->query("SELECT id, name, tron_address, wallet_address FROM forex_platforms")->fetchAll(PDO::FETCH_ASSOC);
echo "Forex platforms:\n";
foreach($r as $p) echo "  id={$p['id']} name={$p['name']} tron={$p['tron_address']} wallet={$p['wallet_address']}\n";

$m = $pdo->query("SELECT id, wallet_address, deposit_amount FROM otc_merchants WHERE id=8")->fetch(PDO::FETCH_ASSOC);
echo "\nMerchant #8:\n  wallet={$m['wallet_address']} deposit={$m['deposit_amount']}\n";
"""

sftp = ssh.open_sftp()
with sftp.file('/www/otc/ZNHyue/blockchain-project/tmp_check.php', 'w') as f:
    f.write(php)
sftp.close()

cmd2 = 'cd /www/otc/ZNHyue && docker compose exec -T php php tmp_check.php 2>&1'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=10)
out2 = stdout2.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(out2.encode('utf-8', errors='replace'))

ssh.exec_command('rm -f /www/otc/ZNHyue/blockchain-project/tmp_check.php')
ssh.close()
