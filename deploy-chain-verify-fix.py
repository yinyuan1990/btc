#!/usr/bin/env python3
"""Deploy TronContractServiceV2 chain verification fix + blockchain config"""
import paramiko, os

SERVER = '111.170.34.80'
USER = 'root'
PASSWORD = 'ojt574zk'
LOCAL_BASE = r'd:\soft\end\ZNHyue'
REMOTE_BASE = '/www/otc/ZNHyue'

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(SERVER, port=22, username=USER, password=PASSWORD)
sftp = ssh.open_sftp()

def run(cmd, timeout=120):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[:3000])
    if err:
        print(f'STDERR: {err[:1000]}')
    print()
    return out

def upload(local, remote):
    print(f'Upload: {os.path.basename(local)} -> {remote}')
    sftp.put(local, remote)

backend_files = [
    'blockchain-project/app/Services/Blockchain/TronContractServiceV2.php',
    'blockchain-project/config/blockchain.php',
]

print('=== Uploading backend files ===')
for rel in backend_files:
    upload(
        os.path.join(LOCAL_BASE, rel),
        f'{REMOTE_BASE}/{rel}'
    )

print('\n=== Clearing Laravel cache ===')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear')
run(f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear')

print('\n=== Verify uploaded files ===')
run("docker exec otc-php head -5 /var/www/html/app/Services/Blockchain/TronContractServiceV2.php")
run("docker exec otc-php grep -c 'contractHexForLogMatchFromBase58' /var/www/html/app/Services/Blockchain/TronContractServiceV2.php")
run("docker exec otc-php grep -c 'normalizeLogContractAddressField' /var/www/html/app/Services/Blockchain/TronContractServiceV2.php")

print('\n=== Check .env chain config ===')
run("docker exec otc-php grep -E 'TRON_API_URL|TRON_USDT|TRON_PLATFORM' /var/www/html/.env")

print('\n=== Container status ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep otc-php")

sftp.close()
ssh.close()
print('\nDone!')
