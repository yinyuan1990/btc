import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    print(out or err or '[no output]')
    print()

print('=== User model ===')
run('docker exec otc-php head -60 /var/www/html/app/Models/User.php')

print('=== Users table structure ===')
run('docker exec otc-php sh -c \'echo "DESCRIBE users;" | mysql -u root -proot blockchain 2>/dev/null | head -20\'')

print('=== auth.api middleware ===')
run('docker exec otc-php grep -rn "auth.api" /var/www/html/app/Http/Kernel.php 2>/dev/null')
run('docker exec otc-php grep -rn "auth.api" /var/www/html/app/Http/Middleware/ 2>/dev/null | head -5')

ssh.close()
