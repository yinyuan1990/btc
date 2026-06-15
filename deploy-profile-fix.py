#!/usr/bin/env python3
import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

sftp = ssh.open_sftp()
sftp.put(
    r'd:\soft\end\ZNHyue\web-frontend\src\app\(main)\profile\page.tsx',
    '/www/otc/ZNHyue/web-frontend/src/app/(main)/profile/page.tsx'
)
print('Uploaded profile/page.tsx')
sftp.close()

print('Rebuilding web-frontend...')
cmd = 'cd /www/otc/ZNHyue && docker compose build web-frontend 2>&1 && docker compose up -d web-frontend 2>&1'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
raw = stdout.read().decode('utf-8', errors='replace')
tail = raw[-600:] if len(raw) > 600 else raw
sys.stdout.buffer.write(tail.encode('utf-8', errors='replace'))

ssh.close()
print('\nDone!')
