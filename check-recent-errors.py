import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:3000])
    except:
        print(out[:3000].encode('ascii', errors='replace').decode())
    print()

# Check the last 200 lines of laravel.log for any KYC or upload related errors
run("docker exec otc-php grep -n 'upload\\|kyc\\|KYC\\|image\\|UploadController' /var/www/html/storage/logs/laravel.log | tail -20")

# Check the latest KYC uploaded files time
run("docker exec otc-php ls -lt /var/www/html/storage/app/public/kyc/ | head -5")

# Check if there were any recent 500 errors or timeouts
run("docker exec otc-php tail -30 /var/www/html/storage/logs/laravel.log | head -30")

ssh.close()
print('Done!')
