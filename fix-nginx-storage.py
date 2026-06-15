import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:3000])
    except:
        print(out[:3000].encode('ascii', errors='replace').decode())
    print()

# 1. Check nginx container volume mounts
run("docker inspect otc-nginx --format='{{json .Mounts}}'")

# 2. Check if nginx can see public/storage
run("docker exec otc-nginx ls -la /var/www/html/public/storage 2>/dev/null || echo 'NOT FOUND'")
run("docker exec otc-nginx ls /var/www/html/public/ 2>/dev/null | head -10")

# 3. Check nginx default.conf in otc-nginx
run("docker exec otc-nginx cat /etc/nginx/conf.d/default.conf")

# 4. Check the host path for public/storage
run("ls -la /www/otc/ZNHyue/blockchain-project/public/storage 2>/dev/null || echo 'HOST: NOT FOUND'")

ssh.close()
print('Done!')
