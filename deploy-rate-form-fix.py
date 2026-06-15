import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

files = [
    'admin-frontend/src/pages/Config/RateConfig.tsx',
]

for f in files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'Upload: {f}')

print('\nRebuilding admin frontend...')
cmd = f'cd {REMOTE} && docker compose build admin-frontend && docker compose up -d --force-recreate admin-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=300)
out = stdout.read().decode('utf-8', errors='replace')
err = stderr.read().decode('utf-8', errors='replace')
print(out.encode('ascii', errors='replace').decode('ascii'))
if err:
    print(err.encode('ascii', errors='replace').decode('ascii'))

print('Done!')
sftp.close()
ssh.close()
