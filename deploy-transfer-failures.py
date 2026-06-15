import paramiko

server = "111.170.34.80"
port = 22
username = "root"
password = "ojt574zk"

files = [
    # Migration
    (r"d:\soft\end\ZNHyue\blockchain-project\database\migrations\2026_04_19_200001_create_transfer_failures_table.php",
     "/www/otc/ZNHyue/blockchain-project/database/migrations/2026_04_19_200001_create_transfer_failures_table.php"),
    # Model
    (r"d:\soft\end\ZNHyue\blockchain-project\app\Models\TransferFailure.php",
     "/www/otc/ZNHyue/blockchain-project/app/Models/TransferFailure.php"),
    # Service (release + arbitration failure recording)
    (r"d:\soft\end\ZNHyue\blockchain-project\app\Services\Escrow\EscrowOrderService.php",
     "/www/otc/ZNHyue/blockchain-project/app/Services/Escrow/EscrowOrderService.php"),
    # Admin API controller
    (r"d:\soft\end\ZNHyue\blockchain-project\app\Http\Controllers\Admin\TransferFailureController.php",
     "/www/otc/ZNHyue/blockchain-project/app/Http/Controllers/Admin/TransferFailureController.php"),
    # Routes
    (r"d:\soft\end\ZNHyue\blockchain-project\routes\admin_api.php",
     "/www/otc/ZNHyue/blockchain-project/routes/admin_api.php"),
    # Frontend
    (r"d:\soft\end\ZNHyue\admin-frontend\src\pages\Order\TransferFailures.tsx",
     "/www/otc/ZNHyue/admin-frontend/src/pages/Order/TransferFailures.tsx"),
    (r"d:\soft\end\ZNHyue\admin-frontend\src\App.tsx",
     "/www/otc/ZNHyue/admin-frontend/src/App.tsx"),
    (r"d:\soft\end\ZNHyue\admin-frontend\src\components\Layout\AdminLayout.tsx",
     "/www/otc/ZNHyue/admin-frontend/src/components/Layout/AdminLayout.tsx"),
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
    "cd /www/otc/ZNHyue && docker compose exec -T php php artisan migrate --force",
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

# Rebuild admin-frontend
print("\n=== Building admin-frontend ===")
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose build --no-cache admin-frontend && docker compose up -d --force-recreate admin-frontend",
    timeout=300
)
print(stdout.read().decode())
print(stderr.read().decode())

ssh.close()
print("\n=== Done ===")
