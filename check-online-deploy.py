import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

logs = [
    ('/tmp/build-online.log', 'BACKEND'),
    ('/tmp/build-web-online.log', 'WEB'),
    ('/tmp/build-admin-online.log', 'ADMIN'),
]

for path, name in logs:
    _, stdout, _ = ssh.exec_command(f'tail -3 {path} 2>/dev/null || echo "NOT_STARTED"')
    out = stdout.read().decode('utf-8', errors='replace').strip()
    print(f'[{name}] {out}')

ssh.close()
