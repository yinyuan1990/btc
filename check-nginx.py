import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

# Check nginx config for timeout settings
cmd = 'cat /etc/nginx/nginx.conf 2>/dev/null; echo "---SITES---"; ls /etc/nginx/sites-enabled/ 2>/dev/null; ls /etc/nginx/conf.d/ 2>/dev/null; echo "---DOCKER-NGINX---"; cd /www/otc/ZNHyue && cat docker-compose.yml | grep -A20 nginx 2>/dev/null'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
out = stdout.read().decode('utf-8', errors='replace')
print(out[-3000:] if len(out) > 3000 else out)
ssh.close()
