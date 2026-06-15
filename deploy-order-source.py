import paramiko

server = "111.170.34.80"
port = 22
username = "root"
password = "ojt574zk"

files = [
    (r"d:\soft\end\ZNHyue\blockchain-project\app\Http\Controllers\Api\Admin\OrderManageController.php",
     "/www/otc/ZNHyue/blockchain-project/app/Http/Controllers/Api/Admin/OrderManageController.php"),
    (r"d:\soft\end\ZNHyue\admin-frontend\src\pages\Order\List.tsx",
     "/www/otc/ZNHyue/admin-frontend/src/pages/Order/List.tsx"),
    (r"d:\soft\end\ZNHyue\admin-frontend\src\api\order.ts",
     "/www/otc/ZNHyue/admin-frontend/src/api/order.ts"),
]

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(server, port=port, username=username, password=password)

sftp = ssh.open_sftp()
for local, remote in files:
    sftp.put(local, remote)
    print(f"Uploaded {local} -> {remote}")
sftp.close()

print("\n=== Clearing PHP cache ===")
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose exec -T php php artisan config:cache",
    timeout=30
)
print(stdout.read().decode())
print(stderr.read().decode())

print("\n=== Building admin-frontend ===")
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose build --no-cache admin-frontend && docker compose up -d --force-recreate admin-frontend",
    timeout=300
)
print(stdout.read().decode())
print(stderr.read().decode())

ssh.close()
print("\n=== Done ===")
