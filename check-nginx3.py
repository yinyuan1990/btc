import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmd = 'cat /etc/nginx/sites-enabled/admin1004.conf 2>/dev/null'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
out = stdout.read().decode('utf-8', errors='replace')
print(out.encode('utf-8', errors='replace').decode('utf-8', errors='replace'))
ssh.close()
