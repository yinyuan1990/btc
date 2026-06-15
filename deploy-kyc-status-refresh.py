import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=300):
    print(f'>>> {cmd[:150]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:3000])
    except:
        print(out[:3000].encode('ascii', errors='replace').decode())
    if err:
        try:
            print(f'STDERR: {err[:1000]}')
        except:
            pass
    print()

base_local = r'd:\soft\end\ZNHyue'
base_remote = '/www/otc/ZNHyue'

print('=== Upload KYC page ===')
sftp.put(
    os.path.join(base_local, 'web-frontend', 'src', 'app', '(main)', 'kyc', 'page.tsx'),
    f'{base_remote}/web-frontend/src/app/(main)/kyc/page.tsx'
)
print('Uploaded.')

print('\n=== Rebuild web-frontend ===')
run(f"cd {base_remote} && docker compose build web-frontend")
run(f"cd {base_remote} && docker compose up -d web-frontend")

print('=== Verify ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-web")

sftp.close()
ssh.close()
print('Done!')
