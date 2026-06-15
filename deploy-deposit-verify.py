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
    sys.stdout.buffer.write(f"{safe[-600:]}\n".encode('utf-8', errors='replace'))
    return out

# 1. Add DB columns
run("""docker exec otc-php bash -c 'php -r "
\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\");
\\$pdo->exec(\\\"ALTER TABLE deposit_records ADD COLUMN chain_verified TINYINT DEFAULT NULL AFTER contract_tx_hash\\\");
\\$pdo->exec(\\\"ALTER TABLE deposit_records ADD COLUMN chain_verify_result TEXT DEFAULT NULL AFTER chain_verified\\\");
echo \\\"COLUMNS_ADDED\\\";
"' """, "Add DB columns")

# 2. Upload backend files
files = [
    ("blockchain-project/app/Services/Blockchain/TronContractServiceV2.php",),
    ("blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php",),
    ("blockchain-project/app/Http/Controllers/Api/Escrow/DepositController.php",),
    ("blockchain-project/app/Http/Controllers/Api/Admin/DepositAuditController.php",),
    ("blockchain-project/app/Models/DepositRecord.php",),
    ("blockchain-project/routes/escrow_api.php",),
    ("blockchain-project/routes/admin_api.php",),
]
for (f,) in files:
    local = os.path.join(LOCAL, f.replace("/", os.sep))
    remote = f"{REMOTE}/{f}"
    print(f"Upload {f.split('/')[-1]}...")
    sftp.put(local, remote)

# 3. Upload admin frontend
print("Upload DepositRecords.tsx...")
sftp.put(
    os.path.join(LOCAL, "admin-frontend", "src", "pages", "DepositAudit", "DepositRecords.tsx"),
    f"{REMOTE}/admin-frontend/src/pages/DepositAudit/DepositRecords.tsx"
)
print("Upload depositAudit.ts...")
sftp.put(
    os.path.join(LOCAL, "admin-frontend", "src", "api", "depositAudit.ts"),
    f"{REMOTE}/admin-frontend/src/api/depositAudit.ts"
)

# 4. Upload web-frontend
print("Upload merchant deposit page...")
local_dep = os.path.join(LOCAL, "web-frontend", "src", "app", "(main)", "merchant", "deposit", "page.tsx")
sftp.put(local_dep, f"{REMOTE}/web-frontend/src/app/(main)/merchant/deposit/page.tsx")

print("Upload deposit-audit.ts API...")
sftp.put(
    os.path.join(LOCAL, "web-frontend", "src", "lib", "api", "deposit-audit.ts"),
    f"{REMOTE}/web-frontend/src/lib/api/deposit-audit.ts"
)

# 5. Clear cache
run("docker exec otc-php php artisan cache:clear && docker exec otc-php php artisan route:clear", "Clear cache")

# 6. Rebuild admin frontend
run(f"cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend 2>&1", "Rebuild admin-frontend")

# 7. Rebuild web-frontend
run(f"cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend 2>&1", "Rebuild web-frontend")

sftp.close()
ssh.close()
print("\nDone!")
