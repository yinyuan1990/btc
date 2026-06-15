import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        for line in out.split('\n')[-50:]:
            try:
                print(line.encode('ascii', errors='replace').decode())
            except:
                print('[line]')
    if err and not out:
        for line in err.split('\n')[-20:]:
            try:
                print('[err]', line.encode('ascii', errors='replace').decode())
            except:
                print('[err line]')

print('=== echo-server logs ===')
run('docker logs otc-echo --tail 50 2>&1')
print()
print('=== web frontend logs ===')
run('docker logs otc-web --tail 20 2>&1')
print()
print('=== echo-server config ===')
run('cat /www/otc/ZNHyue/echo-server/laravel-echo-server.json')
print()
print('=== check socket.io-client in built frontend ===')
run('docker exec otc-web sh -c "ls -la /app/node_modules/socket.io-client/package.json 2>/dev/null || echo NOT_FOUND"')
print()
print('=== check built echo.ts ===')
run('docker exec otc-web sh -c "grep -r socket.io /app/.next/static/chunks/ 2>/dev/null | head -5 || echo not found in chunks"')
print()
print('=== check 6001 port ===')
run('curl -s -o /dev/null -w "%{http_code}" http://localhost:6001/socket.io/?EIO=3 2>&1')
print()
print('=== netstat check 6001 ===')
run('netstat -tlnp 2>/dev/null | grep 6001 || ss -tlnp | grep 6001')
print()
print('=== nginx proxy for websocket ===')
run('docker exec otc-nginx cat /etc/nginx/conf.d/default.conf 2>/dev/null | head -80')

ssh.close()
print('\nDone')
