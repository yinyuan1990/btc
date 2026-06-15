#!/usr/bin/env python3
"""
Deploy: Fix deposit check logic for buy listings + frontend timeout fix
- MerchantService: buy listings no longer require deposit
- EscrowOrderService: sell order matching no longer checks merchant deposit
- Admin-frontend: increase axios timeout from 10s to 30s (deposit: 120s)
"""

import paramiko
import os

SERVER = '111.170.34.80'
PORT = 22
USER = 'root'
PASSWORD = 'ojt574zk'

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

BACKEND_FILES = [
    'blockchain-project/app/Services/Escrow/MerchantService.php',
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
]

ADMIN_FILES = [
    'admin-frontend/src/lib/request.ts',
    'admin-frontend/src/api/forexPlatform.ts',
    'admin-frontend/src/pages/ForexPlatform/List.tsx',
]

def deploy():
    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    ssh.connect(SERVER, port=PORT, username=USER, password=PASSWORD)
    sftp = ssh.open_sftp()

    print("=== Uploading backend files ===")
    for rel in BACKEND_FILES:
        local_path = os.path.join(LOCAL_BASE, rel)
        remote_path = f"{REMOTE_BASE}/{rel}"
        print(f"  {rel}")
        sftp.put(local_path, remote_path)

    print("\n=== Uploading admin-frontend files ===")
    for rel in ADMIN_FILES:
        local_path = os.path.join(LOCAL_BASE, rel)
        remote_path = f"{REMOTE_BASE}/{rel}"
        print(f"  {rel}")
        sftp.put(local_path, remote_path)

    print("\n=== Clearing Laravel cache ===")
    cmd = f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace')
    print(out)

    print("\n=== Finding admin-frontend build path ===")
    cmd2 = f'cd {REMOTE_BASE} && docker compose exec -T admin-frontend ls / | head -20'
    stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=15)
    out2 = stdout2.read().decode('utf-8', errors='replace')
    print(f"Root listing: {out2}")

    cmd3 = f'cd {REMOTE_BASE} && cat docker/admin-frontend/Dockerfile'
    stdin3, stdout3, stderr3 = ssh.exec_command(cmd3, timeout=15)
    out3 = stdout3.read().decode('utf-8', errors='replace')
    print(f"\nDockerfile:\n{out3}")

    sftp.close()
    ssh.close()
    print("\n=== Backend deployed. Admin-frontend needs rebuild - checking build path ===")

if __name__ == '__main__':
    deploy()
