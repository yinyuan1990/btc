import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

backend_files = [
    'blockchain-project/app/Http/Controllers/Api/Admin/OrderManageController.php',
]

admin_files = [
    'admin-frontend/src/pages/Order/List.tsx',
    'admin-frontend/src/pages/Order/Detail.tsx',
]

print('=== Backend ===')
for f in backend_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'  Upload: {f}')

print('\n=== Admin Frontend ===')
for f in admin_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'  Upload: {f}')

print('\n=== Clear cache ===')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan config:clear'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', 'replace'))

print('\n=== Build admin ===')
cmd = f'cd {REMOTE} && docker compose build admin-frontend && docker compose up -d --force-recreate admin-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=300)
out = stdout.read().decode('utf-8', 'replace')
err = stderr.read().decode('utf-8', 'replace')
print(out.encode('ascii', 'replace').decode('ascii'))
if err:
    print(err.encode('ascii', 'replace').decode('ascii'))

print('\nDone!')
sftp.close()
ssh.close()
