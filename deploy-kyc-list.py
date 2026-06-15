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

def run(cmd, timeout=600):
    print(f'RUN: {cmd}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        try: print(out)
        except: print(out.encode('ascii', errors='replace').decode())
    if err and 'obsolete' not in err:
        try: print(f'STDERR: {err}')
        except: pass
    print()
    return out

# Backend
backend_files = [
    'blockchain-project/app/Http/Controllers/Admin/UserController.php',
]

# Admin frontend
admin_files = [
    'admin-frontend/src/pages/KYC/Pending.tsx',
    'admin-frontend/src/api/user.ts',
]

for rel in backend_files + admin_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

# Clear cache
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear')
print('=== Backend deployed ===\n')

# Build admin frontend
print('Building admin-frontend...')
build_cmd = (
    'docker run --rm '
    f'-v {REMOTE_BASE}/admin-frontend:/app '
    '-w /app -e VITE_API_BASE_URL=/admin-api '
    'node:22 sh -c '
    '"npm install --legacy-peer-deps 2>/dev/null && '
    'npm install vite@6 --save-dev --legacy-peer-deps 2>/dev/null && '
    'npm run build"'
)
run(build_cmd)
run(f'rm -rf /opt/admin/* && cp -r {REMOTE_BASE}/admin-frontend/dist/* /opt/admin/')
print('=== Admin frontend deployed ===\n')

sftp.close()
ssh.close()
print('All done!')
