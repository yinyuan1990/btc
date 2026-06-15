import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

print('Starting build + restart in background on server...')
cmd = 'cd /www/otc/ZNHyue && docker compose build --no-cache web-frontend > /tmp/build-web.log 2>&1 && docker compose up -d --force-recreate web-frontend >> /tmp/build-web.log 2>&1 && echo "BUILD_OK" >> /tmp/build-web.log'
stdin, stdout, stderr = ssh.exec_command(f'nohup bash -c \'{cmd}\' &')
print('Build kicked off in background. Run step3-check.py to monitor.')
ssh.close()
