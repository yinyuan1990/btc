import paramiko, time
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('43.163.117.235', port=22, username='root', password='U9a2\\as7T;1sD', timeout=20)

def run(cmd, timeout=60):
    print(f"\n$ {cmd}", flush=True)
    transport = ssh.get_transport()
    chan = transport.open_session()
    chan.settimeout(timeout)
    chan.set_combine_stderr(True)
    chan.exec_command(cmd)
    while True:
        if chan.recv_ready():
            data = chan.recv(4096).decode(errors='replace')
            print(data, end='', flush=True)
        if chan.exit_status_ready() and not chan.recv_ready():
            break
        time.sleep(0.3)
    rc = chan.recv_exit_status()
    print(f"\n[exit: {rc}]")
    return rc

# 1. Verify .env has new values
run("grep 'MAIL_' /www/otc/blockchain-project/.env")

# 2. Check if there's a cached config file
run("docker exec otc-php bash -c 'ls -la /var/www/html/bootstrap/cache/config.php 2>/dev/null; cat /var/www/html/bootstrap/cache/config.php 2>/dev/null | grep -i mail | head -20'")

# 3. Clear all caches
run("docker exec otc-php bash -c 'cd /var/www/html && php artisan config:clear && php artisan cache:clear && php artisan route:clear'")

# 4. Check the actual .env inside the container
run("docker exec otc-php bash -c 'grep MAIL_ /var/www/html/.env'")

# 5. Restart PHP container to flush all in-memory config
run("cd /www/otc && docker compose restart php 2>&1")
time.sleep(3)

# 6. Verify config is loaded correctly
run("docker exec otc-php bash -c 'cd /var/www/html && php artisan tinker --execute=\"echo config(\\\"mail.username\\\");\"'")

ssh.close()
print("\nDone")
