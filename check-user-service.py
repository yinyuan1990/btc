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

# Check primaryAuth and topAuth in UserService
run("docker exec otc-php grep -n 'function primaryAuth\\|function topAuth' /var/www/html/app/Services/UserService.php")
run("docker exec otc-php sed -n '/function primaryAuth/,/^    }/p' /var/www/html/app/Services/UserService.php | head -40")
run("docker exec otc-php sed -n '/function topAuth/,/^    }/p' /var/www/html/app/Services/UserService.php | head -40")

# Check for any KYC-related errors in log from today
run("docker exec otc-php grep 'KYC.*fail\\|KYC.*error\\|kyc.*fail\\|kyc.*error\\|verifyField\\|idCard' /var/www/html/storage/logs/laravel.log | tail -10")

ssh.close()
print('Done!')
