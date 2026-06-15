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

print('=== Upload backend fix ===')
sftp.put(
    os.path.join(LOCAL_BASE, 'blockchain-project', 'app', 'Services', 'Escrow', 'MerchantDepositAuditService.php'),
    f'{REMOTE_BASE}/blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php'
)
print('Uploaded MerchantDepositAuditService.php')

print('\n=== Clear cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear')

print('\n=== Verify ===')
run("docker exec otc-php grep -c 'executeWithdrawalTransfer' /var/www/html/app/Services/Escrow/MerchantDepositAuditService.php")
run("docker exec otc-php grep -c 'transferUsdt' /var/www/html/app/Services/Escrow/MerchantDepositAuditService.php")

sftp.close()
ssh.close()
print('\nDone!')
