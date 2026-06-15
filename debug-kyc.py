import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:4000])
    except:
        print(out[:4000].encode('ascii', errors='replace').decode())
    print()

# 1. Full UploadController
run("docker exec otc-php cat /var/www/html/app/Http/Controllers/Api/Escrow/UploadController.php")

# 2. Full KycController submit method
run("docker exec otc-php cat /var/www/html/app/Http/Controllers/Api/Escrow/KycController.php")

# 3. Check escrow route middleware (auth?)
run("docker exec otc-php sed -n '30,50p' /var/www/html/routes/escrow_api.php")

ssh.close()
print('Done!')
