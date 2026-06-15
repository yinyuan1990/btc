import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()
base = r'd:\soft\end\ZNHyue'
remote = '/www/otc/ZNHyue'
for rel in [
    'web-frontend/src/lib/utils.ts',
    'web-frontend/src/app/(main)/merchant/deposit/page.tsx',
]:
    loc = os.path.join(base, *rel.split('/'))
    sftp.put(loc, f'{remote}/{rel}')
    print('Uploaded', rel)
sftp.close()

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=300)
    for stream in (stdout, stderr):
        b = stream.read()
        try:
            sys.stdout.write(b.decode('utf-8', errors='replace'))
        except Exception:
            pass

run(f'cd {remote} && docker compose build web-frontend 2>&1 | tail -25')
run(f'cd {remote} && docker compose up -d web-frontend 2>&1')
ssh.close()
print('Done')
