import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmd = 'ls -la /etc/nginx/sites-enabled/ && echo "---" && ls -la /etc/nginx/conf.d/ && echo "---" && cat /etc/nginx/conf.d/admin1004.conf'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
raw = stdout.read()
with open('d:/soft/end/ZNHyue/nginx_output.txt', 'wb') as f:
    f.write(raw)
err = stderr.read()
with open('d:/soft/end/ZNHyue/nginx_err.txt', 'wb') as f:
    f.write(err)
print("Written to files")
ssh.close()
