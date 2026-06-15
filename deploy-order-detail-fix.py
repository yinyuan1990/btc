import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out:
            print(out[:5000].encode('ascii', errors='replace').decode())
    except:
        print('[output]')
    try:
        if err and 'Warning' not in err and 'obsolete' not in err:
            print(err[:2000].encode('ascii', errors='replace').decode())
    except:
        pass
    print()
    return out

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

print('=== Upload order detail page ===')
sftp.put(
    os.path.join(LOCAL_BASE, 'web-frontend', 'src', 'app', '(main)', 'order', '[id]', 'page.tsx'),
    f'{REMOTE_BASE}/web-frontend/src/app/(main)/order/[id]/page.tsx'
)
print('Uploaded.')

print('\n=== Build web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend', timeout=600)

print('\n=== Restart web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d web-frontend', timeout=60)

print('\n=== Verify ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-web")

sftp.close()
ssh.close()
print('\nDone!')
