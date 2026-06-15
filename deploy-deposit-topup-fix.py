import paramiko

server = "111.170.34.80"
port = 22
username = "root"
password = "ojt574zk"

files = [
    # Migration
    (r"d:\soft\end\ZNHyue\blockchain-project\database\migrations\2026_04_19_210001_add_contract_tx_hash_to_deposit_records.php",
     "/www/otc/ZNHyue/blockchain-project/database/migrations/2026_04_19_210001_add_contract_tx_hash_to_deposit_records.php"),
    # Model
    (r"d:\soft\end\ZNHyue\blockchain-project\app\Models\DepositRecord.php",
     "/www/otc/ZNHyue/blockchain-project/app/Models/DepositRecord.php"),
    # Service (contract deposit on top-up approval)
    (r"d:\soft\end\ZNHyue\blockchain-project\app\Services\Escrow\MerchantDepositAuditService.php",
     "/www/otc/ZNHyue/blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php"),
]

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(server, port=port, username=username, password=password)

sftp = ssh.open_sftp()
for local, remote in files:
    sftp.put(local, remote)
    print(f"Uploaded {local} -> {remote}")
sftp.close()

# Run migration
print("\n=== Running migration ===")
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose exec -T php php artisan migrate --path=database/migrations/2026_04_19_210001_add_contract_tx_hash_to_deposit_records.php --force",
    timeout=30
)
print(stdout.read().decode())
print(stderr.read().decode())

# Clear cache
print("\n=== Clearing PHP cache ===")
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose exec -T php php artisan config:cache",
    timeout=30
)
print(stdout.read().decode())
print(stderr.read().decode())

ssh.close()
print("\n=== Done ===")
