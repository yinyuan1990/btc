import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[-1500:])
    except:
        print(out[-1500:].encode('ascii', errors='replace').decode())
    print()

sftp.put(
    os.path.join(r'd:\soft\end\ZNHyue', 'admin-frontend/src/pages/KYC/Pending.tsx'),
    '/www/otc/ZNHyue/admin-frontend/src/pages/KYC/Pending.tsx'
)
print('Uploaded Pending.tsx')

run('cd /www/otc/ZNHyue && docker compose build admin-frontend', timeout=600)
run('cd /www/otc/ZNHyue && docker compose up -d admin-frontend', timeout=60)

import time; time.sleep(3)
run("curl -s http://127.0.0.1:3001/ | grep 'index-'")

sftp.close()
ssh.close()
print('Done!')
