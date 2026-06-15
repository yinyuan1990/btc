import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r"d:\soft\end\ZNHyue"
REMOTE = "/www/otc/ZNHyue"

files_to_upload = [
    ("blockchain-project/app/Services/ConfigService.php", f"{REMOTE}/blockchain-project/app/Services/ConfigService.php"),
    ("blockchain-project/app/Http/Controllers/Api/Escrow/MerchantController.php", f"{REMOTE}/blockchain-project/app/Http/Controllers/Api/Escrow/MerchantController.php"),
    ("blockchain-project/app/Services/Escrow/EscrowOrderService.php", f"{REMOTE}/blockchain-project/app/Services/Escrow/EscrowOrderService.php"),
    ("blockchain-project/app/Http/Controllers/Api/ForexApiController.php", f"{REMOTE}/blockchain-project/app/Http/Controllers/Api/ForexApiController.php"),
]

for local_rel, remote_path in files_to_upload:
    local_path = os.path.join(LOCAL, local_rel.replace("/", os.sep))
    print(f"Upload {local_rel}...")
    sftp.put(local_path, remote_path)

print("\nClear backend cache...")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE}/blockchain-project && docker compose exec -T php php artisan cache:clear 2>&1"
)
print(stdout.read().decode('utf-8', errors='replace').strip())

print("\nConvert existing DB data (min_amount/max_amount from CNY to USDT)...")
convert_sql = """
docker compose exec -T mysql mysql -u root -proot otc_escrow -e "
-- Show current listings before conversion
SELECT id, price, min_amount, max_amount FROM merchant_listings;

-- Convert: new_min = old_min / price, new_max = old_max / price (round to 2 decimal)
UPDATE merchant_listings SET
  min_amount = ROUND(min_amount / price, 2),
  max_amount = ROUND(max_amount / price, 2)
WHERE price > 0;

-- Update order config: set to USDT values (10 min, 50000 max)
UPDATE system_configs SET value = JSON_SET(value, '$.min_amount', 10, '$.max_amount', 50000)
WHERE \`key\` = 'order';

-- Show after conversion
SELECT id, price, min_amount, max_amount FROM merchant_listings;
SELECT \`key\`, value FROM system_configs WHERE \`key\` = 'order';
" 2>&1
"""
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE}/blockchain-project && {convert_sql}",
    timeout=30
)
out = stdout.read().decode('utf-8', errors='replace').strip()
print(out[-1500:])

print("\nClear cache again after DB update...")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE}/blockchain-project && docker compose exec -T php php artisan cache:clear 2>&1"
)
print(stdout.read().decode('utf-8', errors='replace').strip())

# Upload frontend files
print("\nUpload admin frontend Order.tsx...")
sftp.put(
    os.path.join(LOCAL, "admin-frontend", "src", "pages", "Config", "Order.tsx"),
    f"{REMOTE}/admin-frontend/src/pages/Config/Order.tsx"
)

print("Upload web frontend listing page...")
sftp.put(
    os.path.join(LOCAL, "web-frontend", "src", "app", "(main)", "merchant", "listing", "page.tsx"),
    f"{REMOTE}/web-frontend/src/app/(main)/merchant/listing/page.tsx"
)

print("\nRebuild admin-frontend...")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v')
print(safe[-300:])

print("\nRebuild web-frontend...")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v')
print(safe[-300:])

sftp.close()
ssh.close()
print("\nAll done!")
