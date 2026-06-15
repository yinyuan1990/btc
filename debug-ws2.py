import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    print(f'>>> {cmd[:120]}')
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

print('=== 1. Test echo-server from inside ===')
run('curl -s "http://localhost:6001/socket.io/?EIO=3&transport=polling" 2>&1 | head -c 200')

print('=== 2. Check firewall for 6001 ===')
run('iptables -L -n 2>/dev/null | grep 6001 || echo "no iptables rule for 6001"')
run('ufw status 2>/dev/null || echo "ufw not available"')

print('=== 3. Check echo-server container config ===')
run('docker exec otc-echo cat /app/laravel-echo-server.json')

print('=== 4. Check echo-server version and logs ===')
run('docker logs otc-echo --tail 30 2>&1')

print('=== 5. Test socket.io handshake ===')
run('curl -v "http://111.170.34.80:6001/socket.io/?EIO=3&transport=polling" 2>&1 | head -20')

print('=== 6. Check .env.local in built frontend ===')
run('docker exec otc-web sh -c "cat /app/.env.local 2>/dev/null || echo no .env.local"')

print('=== 7. Check frontend access URL ===')
run('curl -s -o /dev/null -w "%{http_code}" http://localhost:3002 2>&1')

print('=== 8. Check which chunks load echo.ts ===')
run('docker exec otc-web sh -c "grep -l \'socket.io\' /app/.next/static/chunks/*.js 2>/dev/null | head -5"')

print('=== 9. Verify frontend page loads correctly ===')
run('curl -s http://localhost:3002 2>&1 | head -5')

ssh.close()
print('\nDone')
