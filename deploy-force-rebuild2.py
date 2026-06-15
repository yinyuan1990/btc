import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

files = [
    'web-frontend/next.config.js',
    'web-frontend/src/types/index.ts',
    'web-frontend/src/app/(main)/order/page.tsx',
    'web-frontend/src/app/(main)/order/[id]/page.tsx',
]
for rel in files:
    sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')
    print(f'Upload: {rel}')

# Check build results
print('Checking container status...')
stdin, stdout, stderr = ssh.exec_command(f'cd {REMOTE} && docker compose ps otc-web', timeout=15)
sys.stdout.buffer.write(stdout.read())

# Check the BUILD_ID to verify new build
print('\nChecking BUILD_ID...')
stdin, stdout, stderr = ssh.exec_command('docker exec otc-web cat /app/.next/BUILD_ID', timeout=15)
sys.stdout.buffer.write(stdout.read())

# Check the actual client bundle
print('\nChecking client bundle content...')
cmd = "docker exec otc-web grep -r 'isMerchant' /app/.next/static/chunks/app/\\(main\\)/order/page-*.js"
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
result = stdout.read().decode('utf-8', 'replace')
print(result[:500])

sftp.close()
ssh.close()
print('\nDone!')
