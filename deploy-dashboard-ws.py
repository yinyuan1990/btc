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
    'blockchain-project/app/Http/Controllers/Admin/StatsController.php',
]

web_files = [
    'web-frontend/src/lib/echo.ts',
]

admin_files = [
    'admin-frontend/src/pages/Dashboard.tsx',
]

# Upload
for rel in backend_files + admin_files + web_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

# Backend: clear cache
print('\nClearing Laravel cache...')
cmd = f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', errors='replace'))
print('Backend done!')

# Admin + Web: parallel build in background
print('\nStarting admin-frontend build...')
ssh.exec_command(f"nohup bash -c 'cd {REMOTE_BASE} && docker compose build admin-frontend && docker compose up -d admin-frontend && echo ADMIN_OK' > /tmp/build-dash-admin.log 2>&1 &")

print('Starting web-frontend build...')
ssh.exec_command(f"nohup bash -c 'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend && echo WEB_OK' > /tmp/build-dash-web.log 2>&1 &")

print('Both builds started in background.\n')

# Poll for completion
import time
for i in range(60):
    time.sleep(5)
    _, out1, _ = ssh.exec_command('tail -1 /tmp/build-dash-admin.log 2>/dev/null')
    admin_status = out1.read().decode('utf-8', errors='replace').strip()
    _, out2, _ = ssh.exec_command('tail -1 /tmp/build-dash-web.log 2>/dev/null')
    web_status = out2.read().decode('utf-8', errors='replace').strip()

    admin_done = 'ADMIN_OK' in admin_status
    web_done = 'WEB_OK' in web_status
    print(f'[{(i+1)*5}s] Admin: {"OK" if admin_done else "building..."} | Web: {"OK" if web_done else "building..."}')

    if admin_done and web_done:
        break

sftp.close()
ssh.close()
print('\nAll done!')
