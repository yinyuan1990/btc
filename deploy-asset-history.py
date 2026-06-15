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

print('=== Upload backend ===')
sftp.put(
    os.path.join(LOCAL_BASE, 'blockchain-project', 'app', 'Http', 'Controllers', 'Api', 'Escrow', 'AssetController.php'),
    f'{REMOTE_BASE}/blockchain-project/app/Http/Controllers/Api/Escrow/AssetController.php'
)
print('Uploaded AssetController.php')

print('\n=== Upload frontend ===')
sftp.put(
    os.path.join(LOCAL_BASE, 'web-frontend', 'src', 'app', '(main)', 'asset', 'history', 'page.tsx'),
    f'{REMOTE_BASE}/web-frontend/src/app/(main)/asset/history/page.tsx'
)
print('Uploaded asset/history/page.tsx')

print('\n=== Clear Laravel cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear')

print('\n=== Build web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend', timeout=600)

print('\n=== Restart web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d web-frontend', timeout=60)

print('\n=== Verify ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep -E 'otc-web|otc-php'")

# Check if asset_logs table exists
print('\n=== Check asset_logs table ===')
run("docker exec otc-mysql mysql -u root -proot blockchain -e 'SELECT COUNT(*) as total FROM asset_logs' 2>/dev/null || echo 'Table may not exist'")

sftp.close()
ssh.close()
print('\nDone!')
