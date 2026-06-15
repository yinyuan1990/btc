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

# 1. Backend files (volume mount, immediate effect)
print('=== Upload Backend ===')
for f in [
    ('blockchain-project/app/Http/Controllers/Api/Escrow/MerchantController.php',
     'blockchain-project/app/Http/Controllers/Api/Escrow/MerchantController.php'),
    ('blockchain-project/routes/escrow_api.php',
     'blockchain-project/routes/escrow_api.php'),
]:
    local = os.path.join(base_local, f[0].replace('/', os.sep))
    remote = f'{base_remote}/{f[1]}'
    sftp.put(local, remote)
    print(f'  Uploaded: {os.path.basename(local)}')

# Verify route exists on server
run("docker exec otc-php grep 'merchant.*info\\|getInfo' /var/www/html/routes/escrow_api.php")

# 2. Frontend files
print('\n=== Upload Frontend ===')
for f in [
    ('web-frontend/src/app/(main)/merchant/listing/page.tsx',
     'web-frontend/src/app/(main)/merchant/listing/page.tsx'),
    ('web-frontend/src/hooks/api/merchant.ts',
     'web-frontend/src/hooks/api/merchant.ts'),
]:
    local = os.path.join(base_local, f[0].replace('/', os.sep))
    remote = f'{base_remote}/{f[1]}'
    sftp.put(local, remote)
    print(f'  Uploaded: {os.path.basename(local)}')

# 3. Rebuild web-frontend
print('\n=== Rebuild web-frontend ===')
run(f"cd {base_remote} && docker compose build web-frontend")
run(f"cd {base_remote} && docker compose up -d web-frontend")

# 4. Quick API test
print('=== Quick API test ===')
run("docker exec otc-php grep -c 'getInfo' /var/www/html/app/Http/Controllers/Api/Escrow/MerchantController.php")
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-web")

sftp.close()
ssh.close()
print('Done!')
