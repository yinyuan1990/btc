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
    try:
        if out:
            print(out[:5000].encode('ascii', errors='replace').decode())
    except:
        print('[output]')
    try:
        if err and 'Warning' not in err and 'obsolete' not in err:
            print(err[:2000].encode('ascii', errors='replace').decode())
    except:
        pass
    print()
    return out

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

# 1) Backend files
backend_files = [
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
]

print('=== Upload backend files ===')
for rel in backend_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== Clear backend cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php-fpm php artisan config:clear && docker compose exec -T php-fpm php artisan cache:clear && docker compose exec -T php-fpm php artisan route:clear')

# 2) Admin frontend
admin_files = [
    'admin-frontend/src/pages/Config/Order.tsx',
]

print('\n=== Upload admin-frontend files ===')
for rel in admin_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== Build admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose build admin-frontend', timeout=600)

print('\n=== Restart admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d admin-frontend', timeout=60)

# 3) Verify
print('\n=== Verify containers ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep -E 'otc-'")

# 4) Check scheduled task is registered
print('\n=== Verify escrow:handle-timeout command exists ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php-fpm php artisan schedule:list 2>/dev/null | grep escrow || echo "schedule:list not available, checking command..."')
run(f'cd {REMOTE_BASE} && docker compose exec -T php-fpm php artisan list 2>/dev/null | grep escrow')

sftp.close()
ssh.close()
print('\nDone!')
