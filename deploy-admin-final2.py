#!/usr/bin/env python3
"""Build admin-frontend inside Docker and copy to /opt/admin"""

import paramiko
import sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

# Check if dist was created from previous build
print("=== Checking dist output ===")
cmd = 'ls -la /www/otc/ZNHyue/admin-frontend/dist/ 2>/dev/null | head -10'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=10)
out = stdout.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(out.encode('utf-8', errors='replace'))
sys.stdout.buffer.write(b'\n')

if 'index.html' in out:
    print("=== Dist found, copying to /opt/admin ===")
    cmd2 = 'rm -rf /opt/admin/* && cp -r /www/otc/ZNHyue/admin-frontend/dist/* /opt/admin/ && ls -la /opt/admin/'
    stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=15)
    out2 = stdout2.read().decode('utf-8', errors='replace')
    sys.stdout.buffer.write(out2.encode('utf-8', errors='replace'))
    sys.stdout.buffer.write(b'\n')
    print("=== Deploy complete! ===")
else:
    print("Dist not found, checking if build was running...")
    cmd3 = 'ls -la /www/otc/ZNHyue/admin-frontend/dist/ 2>/dev/null; ls -la /www/otc/ZNHyue/admin-frontend/node_modules/.package-lock.json 2>/dev/null'
    stdin3, stdout3, stderr3 = ssh.exec_command(cmd3, timeout=10)
    out3 = stdout3.read().decode('utf-8', errors='replace')
    sys.stdout.buffer.write(out3.encode('utf-8', errors='replace'))

ssh.close()
