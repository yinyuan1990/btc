import paramiko, os

SERVER = '111.170.34.80'
USER = 'root'
PASSWORD = 'ojt574zk'
LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(SERVER, port=22, username=USER, password=PASSWORD)
sftp = ssh.open_sftp()

backend_files = [
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
    'blockchain-project/app/Http/Controllers/Api/Escrow/C2CController.php',
    'blockchain-project/app/Http/Controllers/Api/Admin/MerchantManageController.php',
    'blockchain-project/app/Http/Controllers/Admin/UserController.php',
    'blockchain-project/routes/escrow_api.php',
]

web_files = [
    'web-frontend/src/hooks/use-heartbeat.ts',
    'web-frontend/src/app/(main)/layout.tsx',
]

admin_files = [
    'admin-frontend/src/pages/User/List.tsx',
    'admin-frontend/src/pages/Merchant/List.tsx',
]

# ===== Upload =====
for rel in backend_files + admin_files + web_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

# ===== Backend: clear cache only =====
print('\nClearing Laravel cache...')
cmd = f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', errors='replace'))
print('  Backend done!')

# ===== Admin frontend: Docker rebuild =====
print('\nBuilding admin-frontend...')
cmd = f'cd {REMOTE_BASE} && docker compose build admin-frontend && docker compose up -d admin-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
stdout.read()
print('  Admin done!')

# ===== Web frontend: Docker rebuild =====
print('\nBuilding web-frontend...')
cmd = f'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
stdout.read()
print('  Web done!')

sftp.close()
ssh.close()
print('\nAll done!')
