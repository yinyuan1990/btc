import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=300):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out: print(out[:2500])
    if err: print(f'STDERR: {err[:800]}')
    print()

base = r'd:\soft\end\ZNHyue'
remote = '/www/otc/ZNHyue'
sftp.put(
    os.path.join(base, 'web-frontend', 'src', 'app', '(main)', 'merchant', 'listing', 'page.tsx'),
    f'{remote}/web-frontend/src/app/(main)/merchant/listing/page.tsx'
)
print('Uploaded listing page')

run(f"cd {remote} && docker compose build web-frontend")
run(f"cd {remote} && docker compose up -d web-frontend")

sftp.close()
ssh.close()
print('Done!')
