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
    result = out or err
    if result:
        for line in result.split('\n')[-30:]:
            try:
                print(line.encode('ascii', errors='replace').decode())
            except:
                print('[line]')
    else:
        print('[no output]')
    print()
    return out

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

print('=== 1. Upload frontend fixes ===')
sftp.put(os.path.join(LOCAL, 'web-frontend', 'src', 'types', 'index.ts'),
         f'{REMOTE}/web-frontend/src/types/index.ts')
sftp.put(os.path.join(LOCAL, 'web-frontend', 'src', 'components', 'layout', 'top-bar.tsx'),
         f'{REMOTE}/web-frontend/src/components/layout/top-bar.tsx')
sftp.put(os.path.join(LOCAL, 'web-frontend', 'src', 'lib', 'echo.ts'),
         f'{REMOTE}/web-frontend/src/lib/echo.ts')
sftp.put(os.path.join(LOCAL, 'web-frontend', 'src', 'hooks', 'use-notification-websocket.ts'),
         f'{REMOTE}/web-frontend/src/hooks/use-notification-websocket.ts')
print('Frontend files uploaded')

print('\n=== 2. Upload echo-server config ===')
sftp.put(os.path.join(LOCAL, 'docker', 'echo-server', 'laravel-echo-server.json'),
         f'{REMOTE}/docker/echo-server/laravel-echo-server.json')
print('Echo-server config uploaded')

print('\n=== 3. Upload backend CSRF fix ===')
sftp.put(os.path.join(LOCAL, 'blockchain-project', 'app', 'Http', 'Middleware', 'VerifyCsrfToken.php'),
         f'{REMOTE}/blockchain-project/app/Http/Middleware/VerifyCsrfToken.php')
print('Backend CSRF fix uploaded')

print('\n=== 4. Clear backend cache ===')
run(f'cd {REMOTE} && docker exec otc-php php /var/www/html/artisan config:clear && docker exec otc-php php /var/www/html/artisan cache:clear && docker exec otc-php php /var/www/html/artisan route:clear')

print('\n=== 5. Rebuild echo-server ===')
run(f'cd {REMOTE} && docker compose build echo-server', timeout=120)

print('\n=== 6. Restart echo-server ===')
run(f'cd {REMOTE} && docker compose up -d echo-server')

print('\n=== 7. Build web-frontend ===')
run(f'cd {REMOTE} && docker compose build web-frontend', timeout=600)

print('\n=== 8. Restart web-frontend ===')
run(f'cd {REMOTE} && docker compose up -d web-frontend')

print('\n=== 9. Verify ===')
import time
time.sleep(3)
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-")

print('\n=== 10. Verify echo-server config ===')
run('docker exec otc-echo cat /app/laravel-echo-server.json | head -5')

print('\n=== 11. Verify echo-server logs ===')
run('docker logs otc-echo --tail 15 2>&1')

sftp.close()
ssh.close()
print('\nAll Done!')
