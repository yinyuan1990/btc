import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

def run(cmd, timeout=30):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-1500:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[-500:].encode("ascii", errors="replace").decode()}')
    print()

# 1. Upload PHP files
php_files = [
    'blockchain-project/app/Models/Escrow/OtcMerchant.php',
    'blockchain-project/app/Http/Controllers/Api/Admin/MerchantManageController.php',
    'blockchain-project/routes/admin_api.php',
]
print('=== Upload PHP ===')
for f in php_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'  {f}')

# 2. Upload admin frontend
admin_files = [
    'admin-frontend/src/pages/Merchant/List.tsx',
]
print('\n=== Upload Admin Frontend ===')
for f in admin_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'  {f}')

# 3. Add is_general_agent column if not exists
print('\n=== Add DB column ===')
run("""docker exec otc-mysql mysql -uroot -proot blockchain -e "ALTER TABLE otc_merchants ADD COLUMN is_general_agent tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否总代理' AFTER sell_fee_rate;" 2>&1 || echo 'Column may already exist'""", timeout=15)

# 4. Clear backend cache
print('=== Clear cache ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear', timeout=30)

# 5. Build admin in background
print('=== Build admin-frontend in background ===')
build_cmd = f'cd {REMOTE} && docker compose build --no-cache admin-frontend > /tmp/build-admin.log 2>&1 && docker compose up -d --force-recreate admin-frontend >> /tmp/build-admin.log 2>&1 && echo "BUILD_OK" >> /tmp/build-admin.log'
ssh.exec_command(f'nohup bash -c \'{build_cmd}\' &')
print('Build started in background. Check with step3-check-admin.py')

sftp.close()
ssh.close()
print('Done uploading, build running in background.')
