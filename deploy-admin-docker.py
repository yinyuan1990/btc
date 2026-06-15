import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[-2000:])
    except:
        print(out[-2000:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        try: print(f'ERR: {err[-800:]}')
        except: pass
    print()

# 1. Upload all modified admin frontend files
admin_files = [
    'admin-frontend/src/pages/KYC/Pending.tsx',
    'admin-frontend/src/api/user.ts',
]
for rel in admin_files:
    local = os.path.join(r'd:\soft\end\ZNHyue', rel)
    remote = f'/www/otc/ZNHyue/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

# 2. Verify source on server
print('\n=== Verify source ===')
run("grep 'Card title' /www/otc/ZNHyue/admin-frontend/src/pages/KYC/Pending.tsx")
run("grep 'statusFilter\\|Tabs' /www/otc/ZNHyue/admin-frontend/src/pages/KYC/Pending.tsx | head -5")

# 3. Docker compose build admin-frontend
print('\n=== Docker compose build admin-frontend ===')
run('cd /www/otc/ZNHyue && docker compose build admin-frontend', timeout=600)

# 4. Docker compose up -d admin-frontend
print('\n=== Docker compose up -d admin-frontend ===')
run('cd /www/otc/ZNHyue && docker compose up -d admin-frontend', timeout=60)

# 5. Wait a moment and verify
import time
time.sleep(3)

# Check new container
run("docker exec otc-admin ls -la /usr/share/nginx/html/assets/")
run("curl -s http://127.0.0.1:3001/ | grep 'index-'")

sftp.close()
ssh.close()
print('\nDone!')
