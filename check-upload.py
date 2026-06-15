import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:4000])
    except:
        print(out[:4000].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err:
        try: print(f'ERR: {err[:500]}')
        except: pass
    print()

# 1. Find CommonController@uploadImage
run("docker exec otc-php grep -n 'function uploadImage' /var/www/html/app/Http/Controllers/Api/CommonController.php")
run("docker exec otc-php sed -n '/function uploadImage/,/^    }/p' /var/www/html/app/Http/Controllers/Api/CommonController.php")

# 2. Check upload route - is it authenticated?
run("docker exec otc-php grep -B5 'uploadImage' /var/www/html/routes/yx_api.php")

# 3. Check storage symlink
run("docker exec otc-php ls -la /var/www/html/public/storage 2>/dev/null")

# 4. Check upload directory permissions
run("docker exec otc-php ls -la /var/www/html/storage/app/public/images/ 2>/dev/null | tail -5")
run("docker exec otc-php stat /var/www/html/storage/app/public/images/")

# 5. Check PHP tmp dir for uploads
run("docker exec otc-php php -r \"echo sys_get_temp_dir();\"")
run("docker exec otc-php ls -la /tmp/ 2>/dev/null | head -5")
run("docker exec otc-php df -h /tmp/")

# 6. Check nginx error log for 413 or upload errors
run("docker exec otc-nginx tail -30 /var/log/nginx/error.log 2>/dev/null | tail -15")

# 7. Check the host nginx error log (port 8000 proxy)
run("tail -30 /var/log/nginx/error.log 2>/dev/null | tail -15")

# 8. Check if there's any recent upload attempt in access log
run("docker exec otc-nginx tail -100 /var/log/nginx/access.log 2>/dev/null | grep -i 'upload\\|POST.*image' | tail -10")

# 9. Test upload directly with curl
run("""echo 'test' > /tmp/test.txt && curl -v -X POST http://127.0.0.1:8000/api/uploadImage -F 'image=@/tmp/test.txt' -H 'Authorization: Bearer test' 2>&1 | tail -20""")

# 10. KYC submit endpoint
run("docker exec otc-php grep -r 'kyc\\|auth.*submit\\|submitKyc\\|applyKyc\\|user_auth' /var/www/html/routes/yx_api.php | head -10")

ssh.close()
