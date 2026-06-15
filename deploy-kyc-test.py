import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=300):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[-2000:])
    except:
        print(out[-2000:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        try: print(f'ERR: {err[-500:]}')
        except: pass
    print()

# 0. Check what's currently on server
print('=== BEFORE: server source ===')
run("grep 'Card title\\|statusFilter\\|Tabs' /www/otc/ZNHyue/admin-frontend/src/pages/KYC/Pending.tsx | head -5")

# 1. Upload the updated file
print('=== Uploading ===')
local = os.path.join(r'd:\soft\end\ZNHyue', 'admin-frontend/src/pages/KYC/Pending.tsx')
remote = '/www/otc/ZNHyue/admin-frontend/src/pages/KYC/Pending.tsx'
sftp.put(local, remote)
print(f'Uploaded Pending.tsx')

# Verify upload
run("grep 'Card title\\|statusFilter\\|Tabs' /www/otc/ZNHyue/admin-frontend/src/pages/KYC/Pending.tsx | head -5")

# 2. Build
print('=== Building ===')
build_cmd = (
    'docker run --rm '
    '-v /www/otc/ZNHyue/admin-frontend:/app '
    '-w /app '
    '-e VITE_API_BASE_URL=/admin-api '
    'node:22 '
    'sh -c "npm install --legacy-peer-deps 2>/dev/null && '
    'npm install vite@6 --save-dev --legacy-peer-deps 2>/dev/null && '
    'npm run build"'
)
run(build_cmd, timeout=300)

# 3. Deploy to nginx
run('rm -rf /opt/admin/* && cp -r /www/otc/ZNHyue/admin-frontend/dist/* /opt/admin/')

# 4. Verify built output
run('ls -la /opt/admin/')
run('ls -la /opt/admin/assets/')

# Check the built JS contains our test string
run("grep -c 'KYC' /opt/admin/assets/*.js")

# Check the HTML hash reference
run("cat /opt/admin/index.html")

sftp.close()
ssh.close()
print('\nDone!')
