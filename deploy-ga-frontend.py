import paramiko, os, sys
sys.stdout.reconfigure(encoding='utf-8', errors='replace')

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

backend_files = [
    'blockchain-project/app/Http/Controllers/Api/Escrow/MerchantApplyController.php',
    'blockchain-project/app/Http/Controllers/Api/Escrow/MerchantController.php',
    'blockchain-project/routes/escrow_api.php',
]

frontend_files = [
    'web-frontend/src/app/(main)/merchant/page.tsx',
    'web-frontend/src/app/(main)/merchant/ga-commission/page.tsx',
]

for rel in backend_files:
    sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')
    print(f'Upload: {rel}')

for rel in frontend_files:
    local_path = os.path.join(LOCAL, rel)
    remote_path = f'{REMOTE}/{rel}'
    try:
        sftp.stat(os.path.dirname(remote_path))
    except FileNotFoundError:
        ssh.exec_command(f'mkdir -p "{os.path.dirname(remote_path)}"')[1].read()
    sftp.put(local_path, remote_path)
    print(f'Upload: {rel}')

# Clear Laravel cache
print('Clearing cache...')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan route:clear && docker compose exec -T php php artisan cache:clear'
ssh.exec_command(cmd, timeout=30)[1].read()
print('  Done')

# Build web-frontend
print('Building web-frontend...')
cmd = f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
out = stdout.read().decode('utf-8', errors='replace')
err = stderr.read().decode('utf-8', errors='replace')
print(err[-400:] if len(err) > 400 else err)

print('All done!')
sftp.close()
ssh.close()
