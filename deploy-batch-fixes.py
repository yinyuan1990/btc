import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r"d:\soft\end\ZNHyue"
REMOTE = "/www/otc/ZNHyue"

def upload(local_rel, remote_path):
    local_path = os.path.join(LOCAL, local_rel.replace("/", os.sep))
    print(f"  {local_rel}")
    sftp.put(local_path, remote_path)

# Backend files
print("=== Uploading backend files ===")
backend_files = [
    ("blockchain-project/app/Services/Escrow/EscrowOrderService.php",
     f"{REMOTE}/blockchain-project/app/Services/Escrow/EscrowOrderService.php"),
    ("blockchain-project/app/Services/ConfigService.php",
     f"{REMOTE}/blockchain-project/app/Services/ConfigService.php"),
]
for local_rel, remote_path in backend_files:
    upload(local_rel, remote_path)

# Web frontend files
print("\n=== Uploading web-frontend files ===")
web_files = [
    "web-frontend/src/lib/utils.ts",
    "web-frontend/src/components/ui/toast.tsx",
    "web-frontend/src/components/chat/customer-service-button.tsx",
    "web-frontend/src/hooks/api/merchant.ts",
    "web-frontend/src/app/(main)/order/page.tsx",
    "web-frontend/src/app/(main)/order/[id]/page.tsx",
    "web-frontend/src/app/(main)/merchant/orders/page.tsx",
    "web-frontend/src/app/(main)/merchant/listing/page.tsx",
    "web-frontend/src/app/(main)/merchant/apply/page.tsx",
    "web-frontend/src/app/(main)/merchant/apply/status/page.tsx",
    "web-frontend/src/app/(main)/merchant/deposit/page.tsx",
    "web-frontend/src/app/(main)/promotion/page.tsx",
    "web-frontend/src/app/(main)/wallet/deposit/page.tsx",
]
for f in web_files:
    upload(f, f"{REMOTE}/{f}")

# Clear backend cache
print("\n=== Clear backend cache ===")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE}/blockchain-project && docker compose exec -T php php artisan cache:clear 2>&1"
)
print(stdout.read().decode('utf-8', errors='replace').strip()[-200:])

# Update min_deposit in DB
print("\n=== Update deposit config min_deposit to 1000 ===")
cmd = """cd /www/otc/ZNHyue/blockchain-project && docker compose exec -T mysql mysql -u root -proot blockchain <<'EOSQL'
UPDATE system_configs SET value = JSON_SET(value, '$.min_deposit', 1000) WHERE `key` = 'deposit';
SELECT `key`, value FROM system_configs WHERE `key` = 'deposit';
EOSQL
"""
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', errors='replace').strip()[-300:])

# Clear cache again
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE}/blockchain-project && docker compose exec -T php php artisan cache:clear 2>&1"
)
print(stdout.read().decode('utf-8', errors='replace').strip()[-200:])

# Rebuild web-frontend
print("\n=== Rebuild web-frontend ===")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v')
print(safe[-400:])

sftp.close()
ssh.close()
print("\n=== All done! ===")
