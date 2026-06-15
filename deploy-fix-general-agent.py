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

php_files = [
    'blockchain-project/app/Services/ConfigService.php',
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
    'blockchain-project/app/Http/Controllers/Admin/ConfigController.php',
]

admin_files = [
    'admin-frontend/src/pages/Config/ProfitShare.tsx',
]

print('=== Uploading PHP files ===')
for rel in php_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== Uploading admin-frontend files ===')
for rel in admin_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== Clearing backend cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear')

print('\n=== Rebuilding admin-frontend (no cache) ===')
run(f'cd {REMOTE_BASE} && docker compose build --no-cache admin-frontend', timeout=600)

print('\n=== Restarting admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d admin-frontend', timeout=60)

print('\n=== Container status ===')
run('docker ps --format "table {{.Names}}\\t{{.Status}}"', timeout=15)

sftp.close()
ssh.close()
print('Done!')
