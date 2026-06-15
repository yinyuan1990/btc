import paramiko, sys
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmd = 'cat /etc/nginx/sites-enabled/admin1004.conf'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
raw = stdout.read()
sys.stdout.buffer.write(raw)
sys.stdout.buffer.write(b'\n')
ssh.close()
