import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
stdin,stdout,stderr = ssh.exec_command('docker ps --format "table {{.Names}}\t{{.Status}}"', timeout=15)
print(stdout.read().decode('utf-8',errors='replace'))
ssh.close()
