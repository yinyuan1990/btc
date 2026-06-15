import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=60):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out:
            print(out[:5000].encode('ascii', errors='replace').decode())
    except:
        print('[output]')
    try:
        if err and 'Warning' not in err and 'obsolete' not in err:
            print(err[:2000].encode('ascii', errors='replace').decode())
    except:
        pass
    print()
    return out

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

print('=== Upload fix ===')
sftp.put(
    os.path.join(LOCAL_BASE, 'blockchain-project', 'app', 'Services', 'Escrow', 'MerchantDepositAuditService.php'),
    f'{REMOTE_BASE}/blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php'
)
print('Uploaded.')

print('\n=== Clear cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear')

print('\n=== Verify fix ===')
run("docker exec otc-php grep 'calculateRefundFee' /var/www/html/app/Services/Escrow/MerchantDepositAuditService.php")

print('\n=== Check deposit config (refund_fee) ===')
run('''docker exec otc-php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$kernel = \$app->make('Illuminate\\Contracts\\Console\\Kernel');
\$kernel->bootstrap();
\$svc = app('App\\Services\\ConfigService');
\$cfg = \$svc->getDepositConfig();
echo 'refund_fee = ' . \$cfg['refund_fee'] . '%' . PHP_EOL;
\$r = \$svc->calculateRefundFee('20');
echo 'amount=20: fee=' . \$r['fee'] . ', actual=' . \$r['actual_amount'] . PHP_EOL;
"''')

print('\n=== Check existing withdrawal record id=1 ===')
run('docker exec otc-mysql mysql -u root -proot blockchain -e "SELECT id, amount, gas_fee, actual_amount, status FROM withdrawal_records WHERE id=1\\G"')

sftp.close()
ssh.close()
print('\nDone!')
