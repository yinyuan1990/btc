import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

# Check docker nginx config
cmd = 'cd /www/otc/ZNHyue && docker compose exec -T nginx cat /etc/nginx/conf.d/default.conf'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
out = stdout.read().decode('utf-8', errors='replace')
print("Docker Nginx config:")
print(out)

# Also check the host nginx config for the admin frontend
cmd2 = 'cat /etc/nginx/conf.d/admin1004.conf 2>/dev/null; cat /etc/nginx/sites-enabled/admin1004.conf 2>/dev/null'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=15)
out2 = stdout2.read().decode('utf-8', errors='replace')
print("\nAdmin 1004 config:")
print(out2)

ssh.close()
