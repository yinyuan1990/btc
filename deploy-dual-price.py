import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

backend_files = [
    'blockchain-project/database/migrations/2026_04_22_210000_add_listing_price_to_escrow_orders.php',
    'blockchain-project/app/Models/Escrow/EscrowOrder.php',
    'blockchain-project/app/Http/Controllers/Api/ForexApiController.php',
    'blockchain-project/app/Http/Controllers/Api/Escrow/OrderController.php',
    'blockchain-project/app/Http/Controllers/Api/Admin/OrderManageController.php',
]

admin_files = [
    'admin-frontend/src/pages/Order/Detail.tsx',
]

web_files = [
    'web-frontend/src/app/(main)/order/[id]/page.tsx',
]

for rel in backend_files + admin_files + web_files:
    sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')
    print(f'Upload: {rel}')

# Run migration
print('Running migration...')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan migrate --force'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=60)
print(stdout.read().decode('utf-8', 'replace'))
print(stderr.read().decode('utf-8', 'replace'))

# Clear cache
print('Clearing Laravel cache...')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
ssh.exec_command(cmd, timeout=30)[1].read()
print('  Done')

# Rebuild admin
print('Building admin-frontend...')
cmd = f'cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend'
ssh.exec_command(cmd, timeout=600)[1].read()
print('  Done')

# Rebuild web
print('Building web-frontend...')
cmd = f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend'
ssh.exec_command(cmd, timeout=600)[1].read()
print('  Done')

print('All done!')
sftp.close()
ssh.close()
