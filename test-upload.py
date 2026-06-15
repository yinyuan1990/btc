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

# 1. Verify storage symlink is correct
run("docker exec otc-php ls -la /var/www/html/public/storage")
run("docker exec otc-php ls /var/www/html/public/storage/ | head -5")

# 2. Create a test image and upload
run("""docker exec otc-php bash -c '
# Create a minimal valid JPEG
printf "\\xFF\\xD8\\xFF\\xE0\\x00\\x10JFIF\\x00\\x01\\x01\\x00\\x00\\x01\\x00\\x01\\x00\\x00\\xFF\\xD9" > /tmp/test.jpg
echo "Test image created: $(ls -la /tmp/test.jpg)"
'""")

# 3. Test upload via curl (need auth token, use public endpoint first)
run("""curl -s -X POST 'http://127.0.0.1:8000/api/uploadImage' -F 'image=@/tmp/test.jpg' 2>/dev/null""")

# 4. Check APP_URL in .env
run("docker exec otc-php grep 'APP_URL' /var/www/html/.env | head -3")

# 5. Check filesystem config
run("docker exec otc-php grep -A5 'public.*driver.*local' /var/www/html/config/filesystems.php | head -10")

# 6. Check if kyc directory exists and is writable
run("docker exec otc-php ls -la /var/www/html/storage/app/public/kyc 2>/dev/null || echo 'KYC dir does not exist yet'")

# 7. Verify URL accessibility  
run("curl -sI 'http://127.0.0.1:8000/storage/chat/' 2>/dev/null | head -5")
run("curl -sI 'http://127.0.0.1:8000/storage/images/' 2>/dev/null | head -5")

# 8. Check recent PHP errors
run("docker exec otc-php tail -20 /var/www/html/storage/logs/laravel.log 2>/dev/null | grep -i 'upload\\|image\\|kyc\\|fail\\|error' | tail -5")

ssh.close()
print('Done!')
