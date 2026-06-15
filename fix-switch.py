import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

cmd = "cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e 'UPDATE otc_merchants SET global_switch_status=1 WHERE id=12'"
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', 'replace'))
print(stderr.read().decode('utf-8', 'replace'))

# Verify
cmd2 = "cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e 'SELECT id,user_id,status,global_switch_status FROM otc_merchants WHERE id=12'"
stdin, stdout, stderr = ssh.exec_command(cmd2, timeout=30)
print(stdout.read().decode('utf-8', 'replace'))

ssh.close()
print('Done!')
