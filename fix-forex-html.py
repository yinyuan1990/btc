#!/usr/bin/env python3
import paramiko, sys, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

# Find where port 8000 serves files from
cmds = [
    'grep -r "8000" /etc/nginx/conf.d/ 2>&1 | head -20',
    'grep -r "forex-test" /etc/nginx/ 2>&1; grep -r "forex-test" /www/otc/ZNHyue/blockchain-project/routes/ 2>&1',
    'find /www/otc/ZNHyue -name "forex-test.html" 2>&1',
    'ls -la /www/otc/ZNHyue/blockchain-project/public/forex-test.html 2>/dev/null; echo "---"; ls -la /opt/admin/forex-test.html 2>/dev/null; echo "---"',
    'docker ps --format "{{.Names}} {{.Ports}}" 2>&1 | grep 8000',
]

for cmd in cmds:
    print(f">>> {cmd}")
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=10)
    out = stdout.read().decode('utf-8', errors='replace')
    sys.stdout.buffer.write(out.encode('utf-8', errors='replace'))
    print()

ssh.close()
