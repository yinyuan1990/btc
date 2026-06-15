import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = '/Users/chengyuan/btc/ZNHyue'
REMOTE = '/www/otc/ZNHyue'

def run(cmd, timeout=120):
    print('>>> ' + cmd[:200])
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-2000:])
    if err and 'Warning' not in err and 'obsolete' not in err:
        print('STDERR: ' + err[-500:])
    print()

admin_files = [
    'admin-frontend/src/pages/CustomerService/index.tsx',
    'admin-frontend/src/lib/notification-sound.ts',
]

web_files = [
    'web-frontend/src/components/chat/customer-service-chat.tsx',
    'web-frontend/src/components/chat/customer-service-button.tsx',
]

print('=== Upload admin-frontend files ===')
for fpath in admin_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

print('\n=== Upload web-frontend files ===')
for fpath in web_files:
    sftp.put(os.path.join(LOCAL, fpath), REMOTE + '/' + fpath)
    print('  Up: ' + fpath)

print('\n=== Rebuild admin-frontend ===')
run('cd ' + REMOTE + ' && docker compose up -d --build admin-frontend', timeout=300)

print('\n=== Rebuild web-frontend ===')
run('cd ' + REMOTE + ' && docker compose up -d --build web-frontend', timeout=300)

sftp.close()
ssh.close()
print('\nDone!')
