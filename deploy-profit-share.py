import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[:5000].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[:2000].encode("ascii", errors="replace").decode()}')
    print()
    return out

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

# === Backend files ===
php_files = [
    'blockchain-project/app/Models/RateConfig.php',
    'blockchain-project/app/Services/ConfigService.php',
    'blockchain-project/app/Services/Escrow/RateConfigService.php',
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
    'blockchain-project/app/Http/Controllers/Admin/ConfigController.php',
    'blockchain-project/app/Http/Controllers/Api/Escrow/C2CController.php',
    'blockchain-project/routes/admin_api.php',
    'blockchain-project/database/migrations/2026_04_21_200000_add_c2c_float_rate_to_rate_configs.php',
]

print('=== Uploading PHP backend files ===')
for rel in php_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

# === Admin frontend files ===
admin_files = [
    'admin-frontend/src/pages/Config/RateConfig.tsx',
    'admin-frontend/src/pages/Config/ProfitShare.tsx',
    'admin-frontend/src/api/config.ts',
    'admin-frontend/src/App.tsx',
    'admin-frontend/src/components/Layout/AdminLayout.tsx',
]

print('\n=== Uploading admin-frontend files ===')
for rel in admin_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

# === Run migration (direct SQL via php container) ===
print('\n=== Adding C2C rate columns to rate_configs ===')
alter_sql = "SET @exist_col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='rate_configs' AND COLUMN_NAME='c2c_buy_float_rate'); SET @sql = IF(@exist_col=0, 'ALTER TABLE rate_configs ADD COLUMN c2c_buy_float_rate DECIMAL(8,4) NULL AFTER sell_float_rate, ADD COLUMN c2c_sell_float_rate DECIMAL(8,4) NULL AFTER c2c_buy_float_rate', 'SELECT 1'); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;"
run(f'cd {REMOTE_BASE} && docker compose exec -T mysql mysql -u root -proot blockchain -e "{alter_sql}"', timeout=30)

# === Clear backend cache ===
print('\n=== Clearing backend cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear')

# === Rebuild admin-frontend ===
print('\n=== Rebuilding admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose build admin-frontend', timeout=600)

print('\n=== Restarting admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d admin-frontend', timeout=60)

# === Verify ===
print('\n=== Verify container status ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep -E 'otc-'")

sftp.close()
ssh.close()
print('\nDone!')
