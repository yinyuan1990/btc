#!/usr/bin/env python3
"""Deploy: Fix axios timeout for forex deposit"""

import paramiko
import os

SERVER = '111.170.34.80'
PORT = 22
USER = 'root'
PASSWORD = 'ojt574zk'
REMOTE_BASE = '/www/otc/ZNHyue'

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(SERVER, port=PORT, username=USER, password=PASSWORD)

# Find the workdir of admin-frontend container
cmd = f'cd {REMOTE_BASE} && docker compose exec -T admin-frontend pwd'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
out = stdout.read().decode('utf-8', errors='replace').strip()
print(f"admin-frontend workdir: {out}")

# Check Dockerfile for context
cmd2 = f'cat {REMOTE_BASE}/docker/admin-frontend/Dockerfile'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=15)
out2 = stdout2.read().decode('utf-8', errors='replace')
print(f"\nDockerfile:\n{out2}")

ssh.close()
