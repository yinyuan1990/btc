import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    for line in out.split('\n'):
        if 'obsolete' not in line:
            print(line.encode('ascii', errors='replace').decode())
    print()

print('=== web-frontend .env.local ===')
run('cat /www/otc/ZNHyue/web-frontend/.env.local')

print('=== echo-server config ===')
run('cat /www/otc/ZNHyue/docker/echo-server/laravel-echo-server.json')

print('=== Redis database config prefix ===')
run('cd /www/otc/ZNHyue && docker compose exec -T php grep -A5 "prefix" /var/www/html/config/database.php 2>/dev/null | head -10')

print('=== Test: can echo server see the broadcast? Enable devMode temporarily ===')
# Check if there are connected clients
run('cd /www/otc/ZNHyue && curl -s http://localhost:6001/apps/escrow-app/status 2>/dev/null || echo "status endpoint not available"')

ssh.close()
