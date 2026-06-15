import paramiko, os, sys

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
    if err and 'warning' not in err.lower() and 'obsolete' not in err.lower():
        try: print(f'STDERR: {err}')
        except: pass
    print()
    return out

# Web frontend files
web_files = [
    'web-frontend/src/app/(main)/merchant/deposit/page.tsx',
    'web-frontend/src/app/(main)/asset/usdt-address/page.tsx',
    'web-frontend/src/app/(main)/wallet/withdraw/page.tsx',
    'web-frontend/src/app/(main)/withdraw/page.tsx',
    'web-frontend/src/app/(main)/assets/withdraw/page.tsx',
    'web-frontend/src/app/(main)/merchant/apply/page.tsx',
]

# Admin frontend files
admin_files = [
    'admin-frontend/src/pages/ProfitShare/Config.tsx',
    'admin-frontend/src/pages/Withdraw/List.tsx',
]

for rel in web_files + admin_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

# Rebuild web frontend
print('\nRebuilding web-frontend...')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend')
print('=== Web frontend deployed ===\n')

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
