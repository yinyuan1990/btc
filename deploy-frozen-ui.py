import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

files = [
    'web-frontend/src/types/index.ts',
    'web-frontend/src/components/layout/main-layout.tsx',
    'web-frontend/src/app/(main)/profile/page.tsx',
]

for f in files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'Upload: {f}')

print('Building web-frontend...')
cmd = f'cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
out = stdout.read().decode('utf-8', 'replace')
err = stderr.read().decode('utf-8', 'replace')
sys.stdout.buffer.write(out.encode('utf-8', 'replace'))
sys.stdout.buffer.write(err.encode('utf-8', 'replace'))

print('\nDone!')
sftp.close()
ssh.close()
