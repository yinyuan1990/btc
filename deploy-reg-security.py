import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[-2000:])
    except:
        print(out[-2000:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        try: print(f'ERR: {err[-500:]}')
        except: pass
    print()

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

# === 1. Upload backend files ===
backend_files = [
    'blockchain-project/app/Http/Controllers/Api/V1/LoginController.php',
]
for rel in backend_files:
    print(f'Upload: {rel}')
    sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')

# === 2. Upload web frontend files ===
web_files = [
    'web-frontend/src/app/register/page.tsx',
    'web-frontend/src/lib/api/auth.ts',
    'web-frontend/src/app/(main)/security/page.tsx',
]
for rel in web_files:
    print(f'Upload: {rel}')
    sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')

# === 3. Clear Laravel cache ===
print('\n=== Clearing Laravel cache ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear')

# === 4. Rebuild web-frontend (Next.js needs Docker rebuild) ===
print('\n=== Rebuilding web-frontend ===')
run(f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend', timeout=600)

# === 5. Verify ===
print('\n=== Verify ===')
run("docker exec otc-php grep 'payword' /var/www/html/app/Http/Controllers/Api/V1/LoginController.php | head -3")
run("curl -s http://127.0.0.1:3002/ | grep 'index' | head -1")

sftp.close()
ssh.close()
print('\nDone!')
