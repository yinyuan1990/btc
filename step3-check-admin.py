import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

stdin, stdout, stderr = ssh.exec_command('tail -20 /tmp/build-admin.log 2>/dev/null; echo "---"; docker ps --format "table {{.Names}}\\t{{.Status}}"', timeout=15)
out = stdout.read().decode('utf-8', errors='replace')
print(out.encode('ascii', errors='replace').decode())

ssh.close()
