import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

files = [
    'blockchain-project/app/Http/Controllers/Api/Escrow/AssetController.php',
    'web-frontend/src/app/(main)/asset/history/page.tsx',
]

for rel in files:
    local_path = os.path.join(LOCAL, rel)
    remote_path = f'{REMOTE}/{rel}'
    sftp.put(local_path, remote_path)
    print(f'Upload: {rel}')

print('Building web-frontend...')
stdin, stdout, stderr = ssh.exec_command(f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend', timeout=600)
print(stdout.read().decode('utf-8', errors='replace'))
print(stderr.read().decode('utf-8', errors='replace'))
print('Done!')

sftp.close()
ssh.close()
