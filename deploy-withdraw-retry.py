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

backend_files = [
    'blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php',
    'blockchain-project/app/Http/Controllers/Api/Admin/DepositAuditController.php',
    'blockchain-project/routes/admin_api.php',
]

admin_files = [
    'admin-frontend/src/api/depositAudit.ts',
    'admin-frontend/src/pages/DepositAudit/WithdrawalRecords.tsx',
]

print('=== Upload backend files ===')
for rel in backend_files:
    print(f'  {rel}')
    sftp.put(os.path.join(LOCAL_BASE, rel), f'{REMOTE_BASE}/{rel}')

print('\n=== Upload admin frontend files ===')
for rel in admin_files:
    print(f'  {rel}')
    sftp.put(os.path.join(LOCAL_BASE, rel), f'{REMOTE_BASE}/{rel}')

print('\n=== Clear Laravel cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan route:clear')

print('\n=== Build admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose build admin-frontend', timeout=600)

print('\n=== Restart admin-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d admin-frontend', timeout=60)

print('\n=== Container status ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep -E 'otc-admin|otc-php'")

sftp.close()
ssh.close()
print('\nDone!')
