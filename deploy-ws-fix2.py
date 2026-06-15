import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:150]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out:
            for line in out.split('\n')[:40]:
                print(line.encode('ascii', errors='replace').decode())
    except:
        print('[output]')
    print()
    return out

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

print('=== Upload files ===')
sftp.put(os.path.join(LOCAL_BASE, 'web-frontend', 'src', 'lib', 'echo.ts'), f'{REMOTE_BASE}/web-frontend/src/lib/echo.ts')
sftp.put(os.path.join(LOCAL_BASE, 'web-frontend', 'src', 'hooks', 'use-notification-websocket.ts'), f'{REMOTE_BASE}/web-frontend/src/hooks/use-notification-websocket.ts')
print('Done')

print('\n=== Build ===')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend', timeout=600)

print('\n=== Restart ===')
run(f'cd {REMOTE_BASE} && docker compose up -d web-frontend', timeout=60)

print('\n=== Verify ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-")

sftp.close()
ssh.close()
print('\nDone!')
