import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[-2000:])
    except:
        print(out[-2000:].encode('ascii', errors='replace').decode())
    print()

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

# Upload
rel = 'web-frontend/src/app/(main)/merchant/deposit/page.tsx'
print(f'Upload: {rel}')
sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')

# Rebuild web-frontend
print('\n=== Rebuilding web-frontend ===')
run(f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend', timeout=600)

sftp.close()
ssh.close()
print('Done!')
