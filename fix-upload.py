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

# 1. Check uploadImage function
run("docker exec otc-php sed -n '/function uploadImage/,/^    }/p' /var/www/html/app/Http/Controllers/Api/V1/CommonController.php")

# 2. Fix storage symlink
run("docker exec otc-php rm -rf /var/www/html/public/storage")
run("docker exec otc-php ln -s /var/www/html/storage/app/public /var/www/html/public/storage")
run("docker exec otc-php ls -la /var/www/html/public/storage")

# 3. Check permissions
run("docker exec otc-php chmod -R 775 /var/www/html/storage/app/public")
run("docker exec otc-php chown -R www-data:www-data /var/www/html/storage/app/public")

# 4. KYC submit - check all routes
run("docker exec otc-php grep -n 'auth\\|kyc\\|identity\\|certification\\|realname' /var/www/html/routes/yx_api.php | head -20")

# 5. Verify symlink works
run("docker exec otc-php ls /var/www/html/public/storage/ | head -5")

ssh.close()
print('Done!')
