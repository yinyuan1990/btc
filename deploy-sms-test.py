import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=30):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[-1500:])
    except:
        print(out[-1500:].encode('ascii', errors='replace').decode())
    print()

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

# 1. Upload modified functions.php
rel = 'blockchain-project/app/Common/functions.php'
print(f'Upload: {rel}')
sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')

# 2. Check server .env for SMS_TEST_MODE
print('=== Check server .env ===')
run("docker exec otc-php grep 'SMS_TEST_MODE' /var/www/html/.env || echo 'NOT FOUND'")

# 3. Add SMS_TEST_MODE=true if not present
run("docker exec otc-php sh -c \"grep -q 'SMS_TEST_MODE' /var/www/html/.env || echo 'SMS_TEST_MODE=true' >> /var/www/html/.env\"")
run("docker exec otc-php grep 'SMS_TEST_MODE' /var/www/html/.env")

# Also add to host .env
run("grep -q 'SMS_TEST_MODE' /www/otc/ZNHyue/blockchain-project/.env || echo 'SMS_TEST_MODE=true' >> /www/otc/ZNHyue/blockchain-project/.env")

# 4. Clear config cache
run("cd /www/otc/ZNHyue && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear")

# 5. Verify
run("docker exec otc-php php -r \"require '/var/www/html/vendor/autoload.php'; echo 'test';\" 2>&1 | head -3")
run("docker exec otc-php grep 'sms_test_mode' /var/www/html/app/Common/functions.php | head -3")

sftp.close()
ssh.close()
print('Done!')
