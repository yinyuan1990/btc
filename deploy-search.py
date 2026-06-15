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

print('=== Upload PHP ===')
sftp.put(os.path.join(LOCAL, 'blockchain-project/app/Http/Controllers/Api/Admin/MerchantManageController.php'),
         f'{REMOTE}/blockchain-project/app/Http/Controllers/Api/Admin/MerchantManageController.php')
print('  MerchantManageController.php')

print('\n=== Upload Admin Frontend ===')
sftp.put(os.path.join(LOCAL, 'admin-frontend/src/pages/Merchant/List.tsx'),
         f'{REMOTE}/admin-frontend/src/pages/Merchant/List.tsx')
print('  List.tsx')

print('\n=== Clear cache ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')

print('\n=== Build admin in background ===')
cmd = f'cd {REMOTE} && docker compose build --no-cache admin-frontend > /tmp/build-admin.log 2>&1 && docker compose up -d --force-recreate admin-frontend >> /tmp/build-admin.log 2>&1 && echo "BUILD_OK" >> /tmp/build-admin.log'
ssh.exec_command(f'nohup bash -c \'{cmd}\' &')
print('Build started in background.')

sftp.close()
ssh.close()
print('Done! Check with step3-check-admin.py')
