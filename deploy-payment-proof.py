import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = '/Users/chengyuan/btc/ZNHyue'
REMOTE = '/www/otc/ZNHyue'

def run(cmd, timeout=120):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-2000:])
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[-500:]}')
    print()

# PHP files
php_files = [
    'blockchain-project/app/Models/Escrow/EscrowOrder.php',
    'blockchain-project/app/Http/Controllers/Api/Escrow/OrderController.php',
    'blockchain-project/database/migrations/2026_04_25_120000_add_payment_proof_to_escrow_orders.php',
]

print('=== Upload PHP files ===')
for fpath in php_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

# Web frontend files
web_files = [
    'web-frontend/src/hooks/api/order.ts',
    'web-frontend/src/app/(main)/order/[id]/page.tsx',
]

print('\n=== Upload web-frontend files ===')
for fpath in web_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

# Admin frontend files
admin_files = [
    'admin-frontend/src/pages/Order/Detail.tsx',
]

print('\n=== Upload admin-frontend files ===')
for fpath in admin_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

# Run migration
print('\n=== Run migration ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan migrate --force')

# Clear cache
print('\n=== Clear cache ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')

# Rebuild web-frontend & admin-frontend
print('\n=== Rebuild web-frontend ===')
run(f'cd {REMOTE} && docker compose up -d --build web-frontend', timeout=300)

print('\n=== Rebuild admin-frontend ===')
run(f'cd {REMOTE} && docker compose up -d --build admin-frontend', timeout=300)

sftp.close()
ssh.close()
print('\nDone!')
