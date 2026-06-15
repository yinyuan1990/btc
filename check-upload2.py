import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:3000])
    except:
        print(out[:3000].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err:
        try: print(f'ERR: {err[:300]}')
        except: pass
    print()

# Find CommonController
run("docker exec otc-php find /var/www/html/app -name 'CommonController*' -type f 2>/dev/null")

# Check the route namespace / API version
run("docker exec otc-php grep -n 'CommonController\\|namespace.*Controller' /var/www/html/routes/yx_api.php | head -5")

# Check the Dingo API route namespace configuration
run("docker exec otc-php grep 'namespace.*Controller\\|version.*v1' /var/www/html/routes/yx_api.php | head -5")

# Check storage link
run("docker exec otc-php ls -la /var/www/html/public/storage")

# KYC routes
run("docker exec otc-php grep 'submitKyc\\|applyKyc\\|kycAuth\\|user_auth\\|certification\\|realName\\|identity' /var/www/html/routes/yx_api.php")

# Check nginx access log for recent upload failures
run("docker exec otc-nginx tail -50 /var/log/nginx/access.log 2>/dev/null | grep -i 'upload\\|POST' | tail -10")

ssh.close()
