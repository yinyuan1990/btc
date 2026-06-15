import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=120):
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
    return out

def upload(local, remote):
    print(f'Upload: {os.path.basename(local)} -> {remote}')
    sftp.put(local, remote)

base_local = r'd:\soft\end\ZNHyue'
base_remote = '/www/otc/ZNHyue'

# === 1. Backend: KycController fix ===
print('=== Deploying Backend Fix ===')
upload(
    os.path.join(base_local, 'blockchain-project', 'app', 'Http', 'Controllers', 'Api', 'Escrow', 'KycController.php'),
    f'{base_remote}/blockchain-project/app/Http/Controllers/Api/Escrow/KycController.php'
)

# Verify
run(f"docker exec otc-php cat /var/www/html/app/Http/Controllers/Api/Escrow/KycController.php | grep -n 'error(4001'")

# === 2. Frontend: KYC page fix ===
print('\n=== Deploying Frontend Fix ===')
upload(
    os.path.join(base_local, 'web-frontend', 'src', 'app', '(main)', 'kyc', 'page.tsx'),
    f'{base_remote}/web-frontend/src/app/(main)/kyc/page.tsx'
)

# Rebuild web-frontend docker
print('\n=== Rebuilding web-frontend (otc-web) ===')
run(f"cd {base_remote} && docker compose build web-frontend", timeout=300)
run(f"cd {base_remote} && docker compose up -d web-frontend", timeout=60)

# Verify containers
print('\n=== Verifying containers ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep -E 'otc-web|otc-php'")

sftp.close()
ssh.close()
print('\nDone!')
