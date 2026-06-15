import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

print('=== Upload ===')
sftp.put(r'd:\soft\end\ZNHyue\web-frontend\src\lib\api.ts',
         '/www/otc/ZNHyue/web-frontend/src/lib/api.ts')
print('  api.ts')

print('\n=== Build web in background ===')
cmd = "cd /www/otc/ZNHyue && docker compose build --no-cache web-frontend > /tmp/build-web.log 2>&1 && docker compose up -d --force-recreate web-frontend >> /tmp/build-web.log 2>&1 && echo 'BUILD_OK' >> /tmp/build-web.log"
ssh.exec_command(f'nohup bash -c \'{cmd}\' &')
print('Build started.')

sftp.close()
ssh.close()
print('Done!')
