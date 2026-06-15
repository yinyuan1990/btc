import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

# Check container status first
print('=== Container status ===')
stdin, stdout, stderr = ssh.exec_command(f'cd {REMOTE} && docker compose ps', timeout=30)
print(stdout.read().decode('utf-8', 'replace'))

# Upload files
files = [
    'web-frontend/src/types/index.ts',
    'web-frontend/src/app/(main)/order/page.tsx',
    'web-frontend/src/app/(main)/order/[id]/page.tsx',
]
for rel in files:
    sftp.put(os.path.join(LOCAL, rel), f'{REMOTE}/{rel}')
    print(f'Upload: {rel}')

# Rebuild per deploy doc
print('Rebuilding web-frontend...')
cmd = f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
print(stdout.read().decode('utf-8', 'replace'))
print(stderr.read().decode('utf-8', 'replace'))

print('Done!')
sftp.close()
ssh.close()
