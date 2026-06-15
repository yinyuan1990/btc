import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=600):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out:
            for line in out.split('\n'):
                if 'obsolete' not in line:
                    print(line.encode('ascii', errors='replace').decode())
    except:
        print('[output]')
    try:
        if err and 'Warning' not in err and 'obsolete' not in err:
            print(err[:2000].encode('ascii', errors='replace').decode())
    except:
        pass
    print()
    return out

print('=== 1. Rebuild PHP container (includes scheduler in supervisor) ===')
run('cd /www/otc/ZNHyue && docker compose build php', timeout=600)

print('=== 2. Restart PHP container ===')
run('cd /www/otc/ZNHyue && docker compose up -d php', timeout=120)

print('=== 3. Wait for container to be ready ===')
import time
time.sleep(10)

print('=== 4. Verify supervisor config in container ===')
run('cd /www/otc/ZNHyue && docker compose exec -T php cat /etc/supervisor/conf.d/app.conf')

print('=== 5. Check running processes ===')
run('cd /www/otc/ZNHyue && docker compose exec -T php ls /proc/*/cmdline 2>/dev/null | wc -l')
run('cd /www/otc/ZNHyue && docker compose exec -T php find /proc -maxdepth 2 -name cmdline -exec sh -c \'echo "---"; cat {} | tr "\\0" " "; echo\' \\; 2>/dev/null | grep -E "artisan|schedule|supervisor|php-fpm" | head -20')

print('=== 6. Check scheduler log ===')
run('cd /www/otc/ZNHyue && docker compose exec -T php cat /var/www/html/storage/logs/scheduler.log 2>&1 | tail -10')

print('=== 7. Verify containers ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-")

ssh.close()
print('\nDone!')
