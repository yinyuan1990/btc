import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

admin_files = [
    'admin-frontend/src/pages/Order/List.tsx',
    'admin-frontend/src/pages/Order/Detail.tsx',
]

web_files = [
    'web-frontend/src/app/(main)/order/[id]/page.tsx',
]

for f in admin_files + web_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'Upload: {f}')

print('Building admin-frontend...')
cmd = f'cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
stdout.read()
sys.stdout.buffer.write(stderr.read())

print('\nBuilding web-frontend...')
cmd = f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
stdout.read()
sys.stdout.buffer.write(stderr.read())

print('\nDone!')
sftp.close()
ssh.close()
