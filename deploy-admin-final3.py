#!/usr/bin/env python3
"""Check assets dir to make sure CSS/JS was built"""

import paramiko
import sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmd = 'ls -la /opt/admin/assets/ && echo "---" && cat /opt/admin/index.html'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=10)
out = stdout.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(out.encode('utf-8', errors='replace'))
sys.stdout.buffer.write(b'\n')

ssh.close()
