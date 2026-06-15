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
]

for rel in backend_files + admin_files:
    sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')
    print(f'Upload: {rel}')

print('Clearing Laravel cache...')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
ssh.exec_command(cmd, timeout=30)[1].read()
print('  Done')

print('Building admin-frontend...')
cmd = f'cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend'
ssh.exec_command(cmd, timeout=600)[1].read()
print('  Done')

print('All done!')
sftp.close()
ssh.close()
