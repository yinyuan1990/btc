import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'

files = [
    ('web-frontend/src/lib/api.ts', f'{REMOTE}/web-frontend/src/lib/api.ts'),
    ('web-frontend/src/hooks/api/use-auth.ts', f'{REMOTE}/web-frontend/src/hooks/api/use-auth.ts'),
    ('web-frontend/src/hooks/api/auth.ts', f'{REMOTE}/web-frontend/src/hooks/api/auth.ts'),
]

print('=== Upload ===')
for local, remote in files:
    sftp.put(f'd:\\soft\\end\\ZNHyue\\{local}', remote)
    print(f'  {local}')

print('\n=== Build web in background ===')
cmd = f"cd {REMOTE} && docker compose build --no-cache web-frontend > /tmp/build-web.log 2>&1 && docker compose up -d --force-recreate web-frontend >> /tmp/build-web.log 2>&1 && echo 'BUILD_OK' >> /tmp/build-web.log"
ssh.exec_command(f'nohup bash -c \'{cmd}\' &')
print('Build started.')

sftp.close()
ssh.close()
print('Done!')
