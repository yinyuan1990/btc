import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

backend_files = [
    'blockchain-project/app/Http/Resources/EscrowOrderResource.php',
]

web_files = [
    'web-frontend/src/types/index.ts',
    'web-frontend/src/app/(main)/order/page.tsx',
    'web-frontend/src/app/(main)/order/[id]/page.tsx',
]

for f in backend_files + web_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'Upload: {f}')

print('Clearing Laravel cache...')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
ssh.exec_command(cmd, timeout=30)[1].read()
print('  Done')

print('Rebuilding web-frontend...')
cmd = f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
stdout.read()
sys.stdout.buffer.write(stderr.read())

print('\nDone!')
sftp.close()
ssh.close()
