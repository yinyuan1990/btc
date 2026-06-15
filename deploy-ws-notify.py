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
            for line in out.split('\n')[:80]:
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

# 1) Backend files
backend_files = [
    'blockchain-project/app/Events/OrderStatusChanged.php',
    'blockchain-project/app/Events/BalanceChanged.php',
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
]

print('=== 1. Upload backend files ===')
for rel in backend_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== 2. Clear backend cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')

# 2) Web frontend files
web_files = [
    'web-frontend/src/lib/echo.ts',
    'web-frontend/src/hooks/use-notification-websocket.ts',
]

print('\n=== 3. Upload web-frontend files ===')
for rel in web_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== 4. Build web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend', timeout=600)

print('\n=== 5. Restart web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d web-frontend', timeout=60)

# 3) Verify
print('\n=== 6. Verify containers ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-")

# 4) Check echo server is running
print('\n=== 7. Verify echo server ===')
run("docker logs otc-echo --tail 5 2>&1")

sftp.close()
ssh.close()
print('\nDone!')
