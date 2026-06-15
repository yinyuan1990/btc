import paramiko, os, sys, time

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

# Touch a file to invalidate Docker cache for COPY layer
print('Invalidating Docker cache...')
ssh.exec_command(f'touch {REMOTE}/web-frontend/.dockertrigger', timeout=10)[1].read()

print('Building web-frontend...')
cmd = f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
out = stdout.read().decode('utf-8', 'replace')
err = stderr.read().decode('utf-8', 'replace')
print(out)
print(err)

print('Done!')
sftp.close()
ssh.close()
