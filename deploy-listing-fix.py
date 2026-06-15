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

# 1. Backend: MerchantController
print('=== Upload Backend ===')
sftp.put(
    os.path.join(base_local, 'blockchain-project', 'app', 'Http', 'Controllers', 'Api', 'Escrow', 'MerchantController.php'),
    f'{base_remote}/blockchain-project/app/Http/Controllers/Api/Escrow/MerchantController.php'
)
print('MerchantController uploaded (volume mount, takes effect immediately)')

# 2. Frontend: listing page
print('\n=== Upload Frontend ===')
sftp.put(
    os.path.join(base_local, 'web-frontend', 'src', 'app', '(main)', 'merchant', 'listing', 'page.tsx'),
    f'{base_remote}/web-frontend/src/app/(main)/merchant/listing/page.tsx'
)
print('Listing page uploaded')

# 3. Rebuild web-frontend
print('\n=== Rebuild web-frontend ===')
run(f"cd {base_remote} && docker compose build web-frontend")
run(f"cd {base_remote} && docker compose up -d web-frontend")

# 4. Verify
print('=== Verify ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-web")

sftp.close()
ssh.close()
print('Done!')
