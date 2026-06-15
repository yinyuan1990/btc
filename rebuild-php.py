import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmd = "cd /www/otc/ZNHyue && docker compose build --no-cache php > /tmp/build-online.log 2>&1 && docker compose up -d --force-recreate php >> /tmp/build-online.log 2>&1 && echo 'BACKEND_OK' >> /tmp/build-online.log"
ssh.exec_command(f"nohup bash -c '{cmd}' &")
print('PHP backend build started.')

ssh.close()
