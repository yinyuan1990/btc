#!/usr/bin/env python3
"""Check how admin-frontend is served"""

import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

# Check if there's a build output in /opt/admin (from host nginx config)
cmd = 'ls -la /opt/admin/ 2>/dev/null | head -20'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=10)
print("/opt/admin/:")
print(stdout.read().decode('utf-8', errors='replace'))

# Check if there's a local build script or process
cmd2 = 'ls -la /www/otc/ZNHyue/admin-frontend/dist/ 2>/dev/null | head -10'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=10)
print("admin-frontend/dist/:")
print(stdout2.read().decode('utf-8', errors='replace'))

# Check if admin is served from /opt/admin or Docker
cmd3 = 'ls -la /opt/admin/index.html 2>/dev/null && head -5 /opt/admin/index.html 2>/dev/null'
stdin3, stdout3, stderr3 = ssh.exec_command(cmd3, timeout=10)
print("index.html:")
print(stdout3.read().decode('utf-8', errors='replace'))

ssh.close()
