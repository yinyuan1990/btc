import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r"d:\soft\end\ZNHyue"
REMOTE = "/www/otc/ZNHyue"

def run(cmd, label=""):
    if label:
        sys.stdout.buffer.write(f"\n=== {label} ===\n".encode('utf-8'))
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    safe = (out + "\n" + err).replace('\u2713', 'v').replace('\u2714', 'v')
    sys.stdout.buffer.write(f"{safe[-500:]}\n".encode('utf-8', errors='replace'))
    return out

# 1. Upload backend ConfigService fix
print("Upload ConfigService.php...")
sftp.put(
    os.path.join(LOCAL, "blockchain-project", "app", "Services", "ConfigService.php"),
    f"{REMOTE}/blockchain-project/app/Services/ConfigService.php"
)

# 2. Upload web-frontend listing page
print("Upload listing page.tsx...")
sftp.put(
    os.path.join(LOCAL, "web-frontend", "src", "app", "(main)", "merchant", "listing", "page.tsx"),
    f"{REMOTE}/web-frontend/src/app/(main)/merchant/listing/page.tsx"
)

# 3. Clear all caches
run("docker exec otc-php php artisan cache:clear && docker exec otc-php php artisan route:clear", "Clear cache")

# 4. Verify ConfigService returns correct min_amount
run("""docker exec otc-php bash -c 'cat > /tmp/test_cfg3.php << '"'"'SCRIPT'"'"'
<?php
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class);
$kernel->bootstrap();
$cfg = app(\\App\\Services\\ConfigService::class)->getOrderConfig();
echo "min_amount=" . $cfg["min_amount"] . " max_amount=" . $cfg["max_amount"];
SCRIPT
php /tmp/test_cfg3.php'""", "Verify ConfigService")

# 5. Rebuild web-frontend
run(f"cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend 2>&1", "Rebuild web-frontend")

sftp.close()
ssh.close()
print("\nDone!")
