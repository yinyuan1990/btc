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

php_files = [
    'blockchain-project/app/Http/Controllers/Api/Admin/MerchantManageController.php',
    'blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php',
    'blockchain-project/app/Http/Controllers/Api/Admin/ForexPlatformController.php',
    'blockchain-project/app/Services/Blockchain/BlockchainServiceInterface.php',
    'blockchain-project/app/Services/Blockchain/TronContractServiceV2.php',
    'blockchain-project/app/Services/Blockchain/TronContractService.php',
]

admin_files = [
    'admin-frontend/src/pages/Contract/TrxGuide.tsx',
]

print('=== Upload PHP files ===')
for fpath in php_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

print('\n=== Clear Laravel cache ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear')

print('=== Upload admin-frontend files ===')
for fpath in admin_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

print('\n=== Rebuild admin-frontend ===')
run(f'cd {REMOTE} && docker compose up -d --build admin-frontend', timeout=300)

sftp.close()
ssh.close()
print('\nDone!')
