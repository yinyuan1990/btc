import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    for line in out.split('\n'):
        if 'obsolete' not in line:
            print(line.encode('ascii', errors='replace').decode())
    print()
    return out

# 1) Check echo server logs
print('=== Echo server logs ===')
run('docker logs otc-echo --tail 20 2>&1')

# 2) Check queue worker logs
print('=== Queue worker logs (last 20 lines) ===')
run('cd /www/otc/ZNHyue && docker compose exec -T php tail -20 /var/www/html/storage/logs/queue.log 2>&1')

# 3) Check laravel log for broadcast errors
print('=== Laravel log: broadcast/event errors ===')
run('cd /www/otc/ZNHyue && docker compose exec -T php grep -i "broadcast\\|OrderStatusChanged\\|BalanceChanged\\|broadcastOrderStatus" /var/www/html/storage/logs/laravel.log 2>/dev/null | tail -20')

# 4) Test broadcast manually via tinker
print('=== Manual broadcast test ===')
run("""cd /www/otc/ZNHyue && docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\\\\Contracts\\\\Console\\\\Kernel')->bootstrap();
try {
    broadcast(new \\App\\Events\\OrderStatusChanged(47, [
        'order_id' => 999,
        'order_no' => 'TEST-BROADCAST',
        'status' => 1,
        'status_text' => '测试推送',
        'usdt_amount' => '100',
        'cny_amount' => '700',
        'order_type' => 1,
        'action' => 'locked',
        'timestamp' => date('c'),
    ]));
    echo 'Broadcast dispatched OK';
} catch (\\Exception \$e) {
    echo 'ERROR: ' . \$e->getMessage();
}
" 2>&1""")

# 5) Check echo server after broadcast
import time
time.sleep(3)
print('=== Echo server logs after broadcast ===')
run('docker logs otc-echo --tail 10 2>&1')

# 6) Check BROADCAST_DRIVER
print('=== BROADCAST_DRIVER ===')
run('cd /www/otc/ZNHyue && docker compose exec -T php grep BROADCAST /var/www/html/.env 2>/dev/null')
run('cd /www/otc/ZNHyue && grep BROADCAST .env.docker 2>/dev/null')

ssh.close()
