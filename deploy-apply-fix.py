import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

print('=== Upload ===')
sftp.put(r'd:\soft\end\ZNHyue\blockchain-project\app\Http\Controllers\Api\Escrow\MerchantApplyController.php',
         '/www/otc/ZNHyue/blockchain-project/app/Http/Controllers/Api/Escrow/MerchantApplyController.php')
print('  MerchantApplyController.php')

def run(cmd, timeout=30):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    print(stdout.read().decode('utf-8', errors='replace').strip())

print('\n=== Clear cache ===')
run('cd /www/otc/ZNHyue && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')

sftp.close()
ssh.close()
print('\nDone!')
