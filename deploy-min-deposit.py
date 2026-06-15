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
    if out: print(out)
    if err: print(f'STDERR: {err}')
    print()
    return out

# === 1. Backend file ===
backend_files = [
    'blockchain-project/app/Http/Controllers/Api/Escrow/MerchantApplyController.php',
]

for rel in backend_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear')
print('=== Backend deployed ===\n')

# === 2. Web frontend files ===
web_files = [
    'web-frontend/src/app/(main)/merchant/apply/page.tsx',
]

for rel in web_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('Rebuilding web-frontend (this takes a few minutes)...')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend')
print('=== Web frontend deployed ===\n')

sftp.close()
ssh.close()
print('All done!')
