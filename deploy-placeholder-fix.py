import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

files = [
    'admin-frontend/src/index.css',
    'admin-frontend/src/pages/BMember/AccountList.css',
    'admin-frontend/src/pages/BMember/AccountList.tsx',
]

print('=== Upload ===')
for f in files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'  {f}')

print('\n=== Build admin ===')
cmd = f'cd {REMOTE} && docker compose build admin-frontend && docker compose up -d --force-recreate admin-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=300)
out = stdout.read().decode('utf-8', 'replace')
err = stderr.read().decode('utf-8', 'replace')
print(out.encode('ascii', 'replace').decode('ascii'))
if err:
    print(err.encode('ascii', 'replace').decode('ascii'))

print('\nDone!')
sftp.close()
ssh.close()
