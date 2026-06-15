import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    print(f'CMD: {cmd}')
    if out: print(out)
    if err and 'warning' not in err.lower(): print(f'ERR: {err}')
    print()

run('docker ps --format "table {{.Names}}\t{{.Status}}" | grep otc-web')
run('docker exec otc-php grep "configService" /var/www/html/app/Http/Controllers/Api/Escrow/MerchantApplyController.php | head -3')
run('curl -s http://127.0.0.1:8000/api/escrow/merchant/apply/requirements 2>/dev/null')

ssh.close()
