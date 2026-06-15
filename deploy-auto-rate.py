import paramiko, os, time

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

# Backend files (volume mounted, no rebuild needed)
backend_files = [
    'blockchain-project/app/Services/Escrow/AutoRateService.php',
    'blockchain-project/app/Services/Escrow/RateConfigService.php',
    'blockchain-project/app/Http/Controllers/Admin/RateConfigController.php',
    'blockchain-project/routes/admin_api.php',
]

# Admin frontend files
admin_files = [
    'admin-frontend/src/api/rateConfig.ts',
    'admin-frontend/src/pages/Config/RateConfig.tsx',
]

print('=== Uploading backend files ===')
for f in backend_files:
    local_path = os.path.join(LOCAL, f)
    remote_path = f'{REMOTE}/{f}'
    # Ensure remote dir exists
    remote_dir = '/'.join(remote_path.split('/')[:-1])
    try:
        sftp.stat(remote_dir)
    except FileNotFoundError:
        ssh.exec_command(f'mkdir -p {remote_dir}')
        time.sleep(1)
    sftp.put(local_path, remote_path)
    print(f'  Upload: {f}')

print('\n=== Uploading admin frontend files ===')
for f in admin_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'  Upload: {f}')

print('\n=== Clearing Laravel cache ===')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', errors='replace'))

print('\n=== Rebuilding admin frontend ===')
cmd = f'cd {REMOTE} && docker compose build admin-frontend && docker compose up -d --force-recreate admin-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=300)
out = stdout.read().decode('utf-8', errors='replace')
err = stderr.read().decode('utf-8', errors='replace')
print(out.encode('ascii', errors='replace').decode('ascii'))
if err:
    print(err.encode('ascii', errors='replace').decode('ascii'))

print('\nDone!')
sftp.close()
ssh.close()
