#!/usr/bin/env python3
import paramiko, sys, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

sftp = ssh.open_sftp()

# Create remote dir
try:
    sftp.mkdir('/www/otc/ZNHyue/web-frontend/src/app/(main)/merchant/payment-methods')
except:
    pass

files = [
    ('web-frontend/src/app/(main)/merchant/payment-methods/page.tsx',
     '/www/otc/ZNHyue/web-frontend/src/app/(main)/merchant/payment-methods/page.tsx'),
    ('web-frontend/src/app/(main)/merchant/page.tsx',
     '/www/otc/ZNHyue/web-frontend/src/app/(main)/merchant/page.tsx'),
]

for local_rel, remote in files:
    local = os.path.join(r'd:\soft\end\ZNHyue', local_rel)
    sftp.put(local, remote)
    print(f'Uploaded {local_rel}')

sftp.close()

print('\nRebuilding web-frontend...')
cmd = 'cd /www/otc/ZNHyue && docker compose build web-frontend 2>&1 && docker compose up -d web-frontend 2>&1'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
raw = stdout.read().decode('utf-8', errors='replace')
tail = raw[-800:] if len(raw) > 800 else raw
sys.stdout.buffer.write(tail.encode('utf-8', errors='replace'))
sys.stdout.buffer.write(b'\n')

ssh.close()
print('Done!')
