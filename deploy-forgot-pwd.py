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

backend_files = [
    'blockchain-project/app/Http/Controllers/Api/V1/LoginController.php',
    'blockchain-project/routes/yx_api.php',
]

web_files = [
    'web-frontend/src/app/login/page.tsx',
]

for rel in backend_files + web_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')
print('=== Backend deployed ===\n')

print('Rebuilding web-frontend...')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend')
print('=== Web frontend deployed ===\n')

sftp.close()
ssh.close()
print('All done!')
