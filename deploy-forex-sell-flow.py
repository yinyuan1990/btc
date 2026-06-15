#!/usr/bin/env python3
"""Deploy: Complete forex sell U flow fix
- DB migration: add seller_payment columns
- Backend: ForexApiController, OrderController, EscrowOrder model
- Web-frontend: order detail page, merchant hooks
- forex-test.html: add seller payment fields
"""
import paramiko, os, sys

SERVER = '111.170.34.80'
USER = 'root'
PASSWORD = 'ojt574zk'
LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(SERVER, port=22, username=USER, password=PASSWORD)
sftp = ssh.open_sftp()

backend_files = [
    'blockchain-project/database/migrations/2026_04_20_120001_add_seller_payment_to_escrow_orders.php',
    'blockchain-project/app/Models/Escrow/EscrowOrder.php',
    'blockchain-project/app/Http/Controllers/Api/ForexApiController.php',
    'blockchain-project/app/Http/Controllers/Api/Escrow/OrderController.php',
]

web_files = [
    'web-frontend/src/app/(main)/order/[id]/page.tsx',
    'web-frontend/src/hooks/api/merchant.ts',
]

other_files = [
    'forex-test.html',
]

print("=== Uploading backend files ===")
for rel in backend_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'  {rel}')
    sftp.put(local, remote)

print("\n=== Uploading web-frontend files ===")
for rel in web_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'  {rel}')
    sftp.put(local, remote)

print("\n=== Uploading forex-test.html ===")
for rel in other_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'  {rel}')
    sftp.put(local, remote)

print("\n=== Running migration ===")
cmd = f'cd {REMOTE_BASE} && docker compose exec -T php php artisan migrate --force 2>&1'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
out = stdout.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(out.encode('utf-8', errors='replace'))
sys.stdout.buffer.write(b'\n')

print("\n=== Clearing Laravel cache ===")
cmd2 = f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear 2>&1'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=30)
out2 = stdout2.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(out2.encode('utf-8', errors='replace'))

print("\n=== Rebuilding web-frontend ===")
cmd3 = f'cd {REMOTE_BASE} && docker compose build web-frontend 2>&1 && docker compose up -d web-frontend 2>&1'
stdin3, stdout3, stderr3 = ssh.exec_command(cmd3, timeout=600)
raw = stdout3.read()
text = raw.decode('utf-8', errors='replace')
tail = text[-1500:] if len(text) > 1500 else text
sys.stdout.buffer.write(tail.encode('utf-8', errors='replace'))
sys.stdout.buffer.write(b'\n')

sftp.close()
ssh.close()
print("\n=== All done ===")
