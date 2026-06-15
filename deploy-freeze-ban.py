import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

backend_files = [
    'blockchain-project/database/migrations/2026_04_22_000001_add_freeze_ban_fields.php',
    'blockchain-project/app/Models/User.php',
    'blockchain-project/app/Models/Escrow/OtcMerchant.php',
    'blockchain-project/app/Http/Middleware/CheckUserStatus.php',
    'blockchain-project/app/Http/Kernel.php',
    'blockchain-project/app/Http/Controllers/Api/V1/LoginController.php',
    'blockchain-project/app/Http/Controllers/Admin/UserController.php',
    'blockchain-project/app/Http/Controllers/Api/Admin/MerchantManageController.php',
    'blockchain-project/routes/escrow_api.php',
    'blockchain-project/routes/admin_api.php',
]

admin_files = [
    'admin-frontend/src/api/user.ts',
    'admin-frontend/src/pages/User/List.tsx',
    'admin-frontend/src/pages/Merchant/List.tsx',
    'admin-frontend/src/pages/Order/List.tsx',
    'admin-frontend/src/pages/Finance/ProfitList.tsx',
    'admin-frontend/src/pages/Contract/Transactions.tsx',
    'admin-frontend/src/pages/Log/List.tsx',
    'admin-frontend/src/pages/BMember/AccountList.tsx',
]

print('=== Backend ===')
for f in backend_files:
    local_path = os.path.join(LOCAL, f)
    remote_path = f'{REMOTE}/{f}'
    sftp.put(local_path, remote_path)
    print(f'  Upload: {f}')

print('\n=== Admin Frontend ===')
for f in admin_files:
    local_path = os.path.join(LOCAL, f)
    remote_path = f'{REMOTE}/{f}'
    sftp.put(local_path, remote_path)
    print(f'  Upload: {f}')

print('\n=== Run migration ===')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan migrate --force'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=60)
out = stdout.read().decode('utf-8', 'replace')
err = stderr.read().decode('utf-8', 'replace')
print(out.encode('ascii', 'replace').decode('ascii'))
if err:
    print('STDERR:', err.encode('ascii', 'replace').decode('ascii'))

print('\n=== Clear cache ===')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan route:clear'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', 'replace'))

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
