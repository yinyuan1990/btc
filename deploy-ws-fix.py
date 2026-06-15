import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out:
            for line in out.split('\n')[:50]:
                print(line.encode('ascii', errors='replace').decode())
    except:
        print('[output]')
    print()
    return out

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

# Upload fixed echo.ts
print('=== Upload echo.ts ===')
sftp.put(
    os.path.join(LOCAL_BASE, 'web-frontend', 'src', 'lib', 'echo.ts'),
    f'{REMOTE_BASE}/web-frontend/src/lib/echo.ts'
)
print('Done')

# Verify env is correct
print('\n=== Verify .env.local ===')
run(f'grep WEBSOCKET {REMOTE_BASE}/web-frontend/.env.local')

print('\n=== Build web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend', timeout=600)

print('\n=== Restart ===')
run(f'cd {REMOTE_BASE} && docker compose up -d web-frontend', timeout=60)

# Also enable echo-server devMode to confirm events flow
print('\n=== Enable echo devMode for debugging ===')
run(f'''cd {REMOTE_BASE} && sed -i 's/"devMode": false/"devMode": true/' docker/echo-server/laravel-echo-server.json && docker compose build echo-server && docker compose up -d echo-server''', timeout=120)

import time
time.sleep(5)

print('\n=== Verify containers ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-")

sftp.close()
ssh.close()
print('\nDone!')
