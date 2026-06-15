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
    if out:
        print(out[:5000])
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[:2000]}')
    print()
    return out

LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

web_files = [
    'web-frontend/src/app/(main)/merchant/deposit/page.tsx',
]

print('=== Uploading web-frontend files ===')
for rel in web_files:
    local = os.path.join(LOCAL_BASE, rel)
    remote = f'{REMOTE_BASE}/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

print('\n=== Rebuilding web-frontend (docker compose build) ===')
run(f'cd {REMOTE_BASE} && docker compose build web-frontend', timeout=600)

print('\n=== Restarting web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d web-frontend', timeout=60)

print('\n=== Verify container status ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep -E 'otc-web'")

sftp.close()
ssh.close()
print('\nDone!')
