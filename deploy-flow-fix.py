import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

def run(cmd, timeout=30):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-1000:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[-500:].encode("ascii", errors="replace").decode()}')
    print()

# PHP
print('=== Upload PHP ===')
sftp.put(os.path.join(LOCAL, 'blockchain-project/app/Http/Controllers/Api/Escrow/AssetController.php'),
         f'{REMOTE}/blockchain-project/app/Http/Controllers/Api/Escrow/AssetController.php')
print('  AssetController.php')

# Web frontend
print('\n=== Upload web-frontend ===')
sftp.put(os.path.join(LOCAL, 'web-frontend/src/app/(main)/asset/history/page.tsx'),
         f'{REMOTE}/web-frontend/src/app/(main)/asset/history/page.tsx')
print('  history/page.tsx')

# Clear cache
print('\n=== Clear cache ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')

# Build web in background
print('\n=== Build web-frontend in background ===')
cmd = f'cd {REMOTE} && docker compose build --no-cache web-frontend > /tmp/build-web.log 2>&1 && docker compose up -d --force-recreate web-frontend >> /tmp/build-web.log 2>&1 && echo "BUILD_OK" >> /tmp/build-web.log'
ssh.exec_command(f'nohup bash -c \'{cmd}\' &')
print('Build started.')

sftp.close()
ssh.close()
print('Done!')
