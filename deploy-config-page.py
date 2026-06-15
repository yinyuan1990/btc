import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r"d:\soft\end\ZNHyue"
REMOTE = "/www/otc/ZNHyue"

# 1. Upload backend fix
print("Upload ConfigController.php...")
sftp.put(
    os.path.join(LOCAL, "blockchain-project", "app", "Http", "Controllers", "Admin", "ConfigController.php"),
    f"{REMOTE}/blockchain-project/app/Http/Controllers/Admin/ConfigController.php"
)

# 2. Upload all admin frontend config pages
for f in ["Order.tsx", "Fee.tsx", "Deposit.tsx", "Rate.tsx"]:
    print(f"Upload Config/{f}...")
    sftp.put(
        os.path.join(LOCAL, "admin-frontend", "src", "pages", "Config", f),
        f"{REMOTE}/admin-frontend/src/pages/Config/{f}"
    )

# 3. Clear backend cache
print("Clear backend cache...")
stdin, stdout, stderr = ssh.exec_command(
    "docker exec otc-php php artisan cache:clear 2>&1",
    timeout=30
)
out = stdout.read().decode('utf-8', errors='replace').strip()
sys.stdout.buffer.write(f"Cache: {out}\n".encode('utf-8'))

# 4. Rebuild admin frontend container
print("Rebuild admin-frontend container...")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v').replace('\u2714', 'v')
sys.stdout.buffer.write((safe[-600:] + "\n").encode('utf-8', errors='replace'))

import time; time.sleep(3)

# 5. Verify backend fix
print("Verify backend ConfigController fix...")
stdin, stdout, stderr = ssh.exec_command(
    """docker exec otc-php bash -c 'cat > /tmp/test_cfg2.php << '"'"'SCRIPT'"'"'
<?php
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class);
$kernel->bootstrap();
$controller = new \\App\\Http\\Controllers\\Admin\\ConfigController();
$response = $controller->get("order");
echo $response->getContent();
SCRIPT
php /tmp/test_cfg2.php'""",
    timeout=30
)
out = stdout.read().decode('utf-8', errors='replace').strip()
sys.stdout.buffer.write(f"API Response: {out}\n".encode('utf-8'))

sftp.close()
ssh.close()
print("Done!")
