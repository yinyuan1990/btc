import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=60):
    print(f'>>> {cmd}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out.encode('ascii', errors='replace').decode())
    if err:
        print(f'STDERR: {err[:500].encode("ascii", errors="replace").decode()}')
    print()

run('cd /www/otc/ZNHyue && docker compose up -d --force-recreate web-frontend')
run('docker ps --format "table {{.Names}}\\t{{.Status}}"')
ssh.close()
print('Done')
