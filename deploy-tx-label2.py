import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

# Check if dist exists and copy
stdin, stdout, stderr = ssh.exec_command('ls /www/otc/ZNHyue/admin-frontend/dist/index.html && echo "BUILD OK"', timeout=10)
out = stdout.read().decode('utf-8', errors='replace')
print(out)

if 'BUILD OK' in out:
    stdin, stdout, stderr = ssh.exec_command('rm -rf /opt/admin/* && cp -r /www/otc/ZNHyue/admin-frontend/dist/* /opt/admin/ && echo "COPY OK"', timeout=15)
    print(stdout.read().decode('utf-8', errors='replace'))
else:
    print("Build may have failed, checking...")
    stdin, stdout, stderr = ssh.exec_command('ls -la /www/otc/ZNHyue/admin-frontend/dist/', timeout=10)
    print(stdout.read().decode('utf-8', errors='replace'))

ssh.close()
