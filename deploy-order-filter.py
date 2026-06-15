import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:160]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    result = out or err or '[no output]'
    for line in result.split('\n')[-15:]:
        try:
            print(line.encode('ascii', errors='replace').decode())
        except:
            print('[line]')
    print()

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

print('=== 1. Upload backend ===')
sftp.put(os.path.join(LOCAL, 'blockchain-project', 'app', 'Http', 'Controllers', 'Api', 'Escrow', 'OrderController.php'),
         f'{REMOTE}/blockchain-project/app/Http/Controllers/Api/Escrow/OrderController.php')
print('Backend uploaded')

print('\n=== 2. Upload frontend ===')
sftp.put(os.path.join(LOCAL, 'web-frontend', 'src', 'app', '(main)', 'merchant', 'orders', 'page.tsx'),
         f'{REMOTE}/web-frontend/src/app/(main)/merchant/orders/page.tsx')
sftp.put(os.path.join(LOCAL, 'web-frontend', 'src', 'app', '(main)', 'order', 'page.tsx'),
         f'{REMOTE}/web-frontend/src/app/(main)/order/page.tsx')
print('Frontend uploaded')

print('\n=== 3. Clear backend cache ===')
run(f'cd {REMOTE} && docker exec otc-php php /var/www/html/artisan config:clear && docker exec otc-php php /var/www/html/artisan route:clear')

print('\n=== 4. Build frontend ===')
run(f'cd {REMOTE} && docker compose build web-frontend', timeout=600)

print('\n=== 5. Restart ===')
run(f'cd {REMOTE} && docker compose up -d web-frontend')

print('\n=== 6. Verify ===')
import time
time.sleep(3)
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-")

sftp.close()
ssh.close()
print('\nDone!')
