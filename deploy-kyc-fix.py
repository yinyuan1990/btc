import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=300):
    print(f'>>> {cmd}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        try: print(out[-1500:])
        except: print(out[-1500:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        try: print(f'ERR: {err[-500:]}')
        except: pass
    print()

# 1. Upload updated KYC Pending page
files = [
    'admin-frontend/src/pages/KYC/Pending.tsx',
    'admin-frontend/src/api/user.ts',
]
for rel in files:
    local = os.path.join(r'd:\soft\end\ZNHyue', rel)
    remote = f'/www/otc/ZNHyue/{rel}'
    print(f'Upload: {rel}')
    sftp.put(local, remote)

# 2. Build admin frontend in Docker
print('\n=== Building admin frontend ===')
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

# 3. Copy build output to nginx dir
run('rm -rf /opt/admin/* && cp -r /www/otc/ZNHyue/admin-frontend/dist/* /opt/admin/')

# 4. Verify
run('ls -la /opt/admin/assets/')
run("grep -c 'pending-kyc' /opt/admin/assets/*.js")

sftp.close()
ssh.close()
print('\nDone!')
