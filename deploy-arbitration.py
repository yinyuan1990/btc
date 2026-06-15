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
            for line in out.split('\n')[:60]:
                print(line.encode('ascii', errors='replace').decode())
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

# 1) Backend
backend_files = [
    'blockchain-project/app/Http/Controllers/Api/Admin/ArbitrationController.php',
]
print('=== 1. Upload backend ===')
for rel in backend_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== 2. Clear cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')

# 2) Admin frontend
admin_files = [
    'admin-frontend/src/pages/Arbitration/List.tsx',
    'admin-frontend/src/api/arbitration.ts',
]
print('\n=== 3. Upload admin-frontend ===')
for rel in admin_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== 4. Build admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose build admin-frontend', timeout=600)

print('\n=== 5. Restart admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d admin-frontend', timeout=60)

print('\n=== 6. Verify ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-")

sftp.close()
ssh.close()
print('\nDone!')
