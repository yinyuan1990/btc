#!/usr/bin/env python3
"""Deploy: Fix axios timeout for forex deposit (10s -> 120s for deposit, 30s global)"""

import paramiko
import os

SERVER = '111.170.34.80'
PORT = 22
USER = 'root'
PASSWORD = 'ojt574zk'

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

ADMIN_FILES = [
    ('admin-frontend/src/lib/request.ts', 'admin-frontend/src/lib/request.ts'),
    ('admin-frontend/src/api/forexPlatform.ts', 'admin-frontend/src/api/forexPlatform.ts'),
    ('admin-frontend/src/pages/ForexPlatform/List.tsx', 'admin-frontend/src/pages/ForexPlatform/List.tsx'),
]

def deploy():
    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    ssh.connect(SERVER, port=PORT, username=USER, password=PASSWORD)
    sftp = ssh.open_sftp()

    print("=== Uploading admin-frontend files ===")
    for local_rel, remote_rel in ADMIN_FILES:
        local_path = os.path.join(LOCAL_BASE, local_rel)
        remote_path = f"{REMOTE_BASE}/{remote_rel}"
        print(f"  {local_rel} -> {remote_path}")
        sftp.put(local_path, remote_path)

    print("\n=== Rebuilding admin-frontend ===")
    cmd = f'cd {REMOTE_BASE} && docker compose exec -T admin-frontend sh -c "cd /app && npm run build" 2>&1'
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=120)
    out = stdout.read().decode('utf-8', errors='replace')
    print(out[-2000:] if len(out) > 2000 else out)

    sftp.close()
    ssh.close()
    print("\n=== Done ===")

if __name__ == '__main__':
    deploy()
