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

php_files = [
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
    'blockchain-project/app/Models/Escrow/AssetLog.php',
]

print('=== Upload ===')
for f in php_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'  {f}')

print('\n=== Clear cache ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')

sftp.close()
ssh.close()
print('Done!')
