import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=600):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[:5000].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[:2000].encode("ascii", errors="replace").decode()}')
    print()
    return out

print('=== Check rate_configs columns ===')
run('cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -u root -proot blockchain -e "DESCRIBE rate_configs;"', timeout=15)

print('=== Force rebuild admin-frontend (no cache) ===')
run('cd /www/otc/ZNHyue && docker compose build --no-cache admin-frontend', timeout=600)

print('=== Restarting admin-frontend ===')
run('cd /www/otc/ZNHyue && docker compose up -d admin-frontend', timeout=60)

print('=== Container status ===')
run('docker ps --format "table {{.Names}}\\t{{.Status}}"', timeout=15)

ssh.close()
print('Done!')
