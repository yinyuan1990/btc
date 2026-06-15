import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out)
    if err and 'obsolete' not in err and 'Warning' not in err:
        print(f'STDERR: {err[:2000]}')
    print()
    return out

# 1) Check order status
print('=== 1. Order status ===')
run("""cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -p'Zj@2024db' blockchain -e "SELECT id, order_no, status, locked_at, timeout_at, cancelled_at, NOW() as server_now FROM escrow_orders WHERE order_no='OTC202604211647272672';" """)

# 2) Check order config
print('=== 2. Order config (auto_cancel_timeout) ===')
run("""cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -p'Zj@2024db' blockchain -e "SELECT * FROM system_configs WHERE \`key\`='order';" """)

# 3) Check if cron/scheduler is running
print('=== 3. Check cron / scheduler process ===')
run("cd /www/otc/ZNHyue && docker compose exec -T php ps aux | grep -E 'schedule|cron|artisan' | head -20")

# 4) Try running the command manually to see output
print('=== 4. Run escrow:handle-timeout manually ===')
run("cd /www/otc/ZNHyue && docker compose exec -T php php artisan escrow:handle-timeout 2>&1")

# 5) Check Laravel logs for timeout errors
print('=== 5. Recent logs about timeout ===')
run("cd /www/otc/ZNHyue && docker compose exec -T php tail -50 /var/www/html/storage/logs/laravel.log 2>/dev/null | grep -i -A3 'timeout\\|cancel\\|handle-timeout' | tail -30")

ssh.close()
