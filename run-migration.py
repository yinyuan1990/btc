import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmd = "cd /www/otc/ZNHyue && docker compose exec -T php php artisan migrate --force 2>&1; echo '---'; docker compose exec -T php php -r \"\\$pdo = new PDO('mysql:host=mysql;dbname=otc', 'root', 'root'); \\$r = \\$pdo->query('SHOW COLUMNS FROM escrow_orders LIKE \\\"payment_proof\\\"'); var_dump(\\$r->fetch());\""
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=60)
print(stdout.read().decode('utf-8', errors='replace'))
print(stderr.read().decode('utf-8', errors='replace'))

ssh.close()
