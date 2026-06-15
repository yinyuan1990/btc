#!/usr/bin/env python3
"""Build admin-frontend on server and deploy to /opt/admin"""

import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

# Check if node is available on host
cmd = 'which node && node -v && which npm && npm -v 2>/dev/null'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=10)
print("Node/npm on host:")
print(stdout.read().decode('utf-8', errors='replace'))

# Check if there's a package.json in admin-frontend dir
cmd2 = 'ls /www/otc/ZNHyue/admin-frontend/package.json 2>/dev/null && cat /www/otc/ZNHyue/admin-frontend/.env* 2>/dev/null'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=10)
print("package.json and env:")
print(stdout2.read().decode('utf-8', errors='replace'))

# Check if node_modules exists
cmd3 = 'ls -d /www/otc/ZNHyue/admin-frontend/node_modules 2>/dev/null && echo "exists" || echo "no node_modules"'
stdin3, stdout3, stderr3 = ssh.exec_command(cmd3, timeout=10)
print("node_modules:", stdout3.read().decode('utf-8', errors='replace'))

ssh.close()
