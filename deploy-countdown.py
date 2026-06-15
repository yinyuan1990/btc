import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = '/Users/chengyuan/btc/ZNHyue'
REMOTE = '/www/otc/ZNHyue'

def run(cmd, timeout=120):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-2000:])
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[-500:]}')
    print()

web_files = [
    'web-frontend/src/app/(main)/order/[id]/page.tsx',
]

admin_files = [
    'admin-frontend/src/pages/Config/Order.tsx',
]

print('=== Upload web-frontend ===')
for fpath in web_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

print('\n=== Upload admin-frontend ===')
for fpath in admin_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

print('\n=== Rebuild web-frontend ===')
run(f'cd {REMOTE} && docker compose up -d --build web-frontend', timeout=300)

print('\n=== Rebuild admin-frontend ===')
run(f'cd {REMOTE} && docker compose up -d --build admin-frontend', timeout=300)

sftp.close()
ssh.close()
print('\nDone!')
