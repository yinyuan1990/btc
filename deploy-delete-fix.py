import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

base_local = r'd:\soft\end\ZNHyue'
base_remote = '/www/otc/ZNHyue'

sftp.put(
    os.path.join(base_local, 'blockchain-project', 'app', 'Http', 'Controllers', 'Api', 'Escrow', 'MerchantController.php'),
    f'{base_remote}/blockchain-project/app/Http/Controllers/Api/Escrow/MerchantController.php'
)
print('MerchantController uploaded')

# Verify
stdin, stdout, stderr = ssh.exec_command("docker exec otc-php grep -A3 'activeCount' /var/www/html/app/Http/Controllers/Api/Escrow/MerchantController.php | head -5")
print(stdout.read().decode('utf-8', errors='replace'))

sftp.close()
ssh.close()
print('Done!')
