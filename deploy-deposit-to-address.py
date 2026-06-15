import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()
base = r'd:\soft\end\ZNHyue'
remote = '/www/otc/ZNHyue'
files = [
    'blockchain-project/app/Http/Controllers/Api/Escrow/DepositController.php',
    'blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php',
    'web-frontend/src/app/(main)/merchant/deposit/page.tsx',
]
for rel in files:
    loc = os.path.join(base, *rel.split('/'))
    sftp.put(loc, f'{remote}/{rel}')
    print('Uploaded', rel.split('/')[-1])
sftp.close()
stdin, stdout, stderr = ssh.exec_command(
    f'cd {remote} && docker compose build web-frontend 2>&1 | tail -8',
    timeout=300,
)
sys.stdout.buffer.write(stdout.read())
sys.stdout.buffer.write(stderr.read())
stdin, stdout, stderr = ssh.exec_command(f'cd {remote} && docker compose up -d web-frontend 2>&1')
sys.stdout.buffer.write(stdout.read())
ssh.close()
print('Done')
