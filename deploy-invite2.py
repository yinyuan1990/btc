import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-2000:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[-1000:].encode("ascii", errors="replace").decode()}')
    print()
    return out

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

print('=== Upload register page (Suspense fix) ===')
sftp.put(f'{LOCAL}/web-frontend/src/app/register/page.tsx', f'{REMOTE}/web-frontend/src/app/register/page.tsx')
print('Done')

print('\n=== Rebuild web-frontend ===')
run(f'cd {REMOTE} && docker compose build --no-cache web-frontend', timeout=600)

print('\n=== Restart web-frontend ===')
run(f'cd {REMOTE} && docker compose up -d web-frontend', timeout=60)

print('\n=== Status ===')
run('docker ps --format "table {{.Names}}\\t{{.Status}}"', timeout=15)

sftp.close()
ssh.close()
print('All done!')
