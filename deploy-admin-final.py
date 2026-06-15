#!/usr/bin/env python3
"""Build admin-frontend inside Docker and copy to /opt/admin"""

import paramiko
import os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

# Upload changed admin-frontend files
files = [
    'admin-frontend/src/lib/request.ts',
    'admin-frontend/src/api/forexPlatform.ts',
    'admin-frontend/src/pages/ForexPlatform/List.tsx',
]

print("=== Uploading admin-frontend source ===")
for rel in files:
    local_path = os.path.join(LOCAL_BASE, rel)
    remote_path = f"{REMOTE_BASE}/{rel}"
    print(f"  {rel}")
    sftp.put(local_path, remote_path)

# Build using a temporary node container with the source mounted
print("\n=== Building admin-frontend in temp Docker container ===")
build_cmd = (
    f'cd {REMOTE_BASE}/admin-frontend && '
    'docker run --rm '
    f'-v {REMOTE_BASE}/admin-frontend:/app '
    '-w /app '
    '-e VITE_API_BASE_URL=/admin-api '
    'node:22 '
    'sh -c "npm install --legacy-peer-deps 2>/dev/null && npm install vite@6 --save-dev --legacy-peer-deps 2>/dev/null && npm run build" '
    '2>&1'
)
stdin, stdout, stderr = ssh.exec_command(build_cmd, timeout=300)
out = stdout.read().decode('utf-8', errors='replace')
print(out[-2000:] if len(out) > 2000 else out)

# Check if dist was created
print("\n=== Checking dist output ===")
cmd2 = f'ls -la {REMOTE_BASE}/admin-frontend/dist/ 2>/dev/null | head -10'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=10)
out2 = stdout2.read().decode('utf-8', errors='replace')
print(out2)

if 'index.html' in out2:
    # Copy to /opt/admin
    print("=== Copying to /opt/admin ===")
    cmd3 = f'rm -rf /opt/admin/* && cp -r {REMOTE_BASE}/admin-frontend/dist/* /opt/admin/ && ls -la /opt/admin/'
    stdin3, stdout3, stderr3 = ssh.exec_command(cmd3, timeout=15)
    print(stdout3.read().decode('utf-8', errors='replace'))
    print("=== Deploy complete! ===")
else:
    print("ERROR: dist not found, build may have failed")

sftp.close()
ssh.close()
