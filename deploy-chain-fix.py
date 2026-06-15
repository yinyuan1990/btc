import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r"d:\soft\end\ZNHyue"
REMOTE = "/www/otc/ZNHyue"

# 1. Fix existing BSC records in DB
print("Fix existing BSC records in DB...")
fix_sql = """docker exec otc-php bash -c 'php -r "\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\"); \\$s1=\\$pdo->exec(\\\"UPDATE deposit_records SET chain=\\x27TRC20\\x27 WHERE chain=\\x27BSC\\x27\\\"); \\$s2=\\$pdo->exec(\\\"UPDATE withdrawal_records SET chain=\\x27TRC20\\x27 WHERE chain=\\x27BSC\\x27\\\"); echo \\\"deposits_updated: \\$s1, withdrawals_updated: \\$s2\\\";"'"""
stdin, stdout, stderr = ssh.exec_command(fix_sql, timeout=30)
out = stdout.read().decode('utf-8', errors='replace').strip()
sys.stdout.buffer.write(f"DB fix: {out}\n".encode('utf-8'))

# 2. Upload backend fix
print("Upload MerchantDepositAuditService.php...")
sftp.put(
    os.path.join(LOCAL, "blockchain-project", "app", "Services", "Escrow", "MerchantDepositAuditService.php"),
    f"{REMOTE}/blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php"
)

# 3. Upload admin frontend fix
print("Upload DepositRecords.tsx...")
sftp.put(
    os.path.join(LOCAL, "admin-frontend", "src", "pages", "DepositAudit", "DepositRecords.tsx"),
    f"{REMOTE}/admin-frontend/src/pages/DepositAudit/DepositRecords.tsx"
)

# 4. Upload web-frontend fix
print("Upload merchant deposit page.tsx...")
sftp.put(
    os.path.join(LOCAL, "web-frontend", "src", "app", "(main)", "merchant", "deposit", "page.tsx"),
    f"{REMOTE}/web-frontend/src/app/(main)/merchant/deposit/page.tsx"
)

# 5. Clear backend cache
print("Clear backend cache...")
stdin, stdout, stderr = ssh.exec_command("docker exec otc-php php artisan cache:clear 2>&1", timeout=30)
out = stdout.read().decode('utf-8', errors='replace').strip()
sys.stdout.buffer.write(f"Cache: {out}\n".encode('utf-8'))

# 6. Rebuild admin frontend
print("Rebuild admin-frontend...")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v').replace('\u2714', 'v')
sys.stdout.buffer.write((safe[-500:] + "\n").encode('utf-8', errors='replace'))

# 7. Rebuild web-frontend
print("Rebuild web-frontend...")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v').replace('\u2714', 'v')
sys.stdout.buffer.write((safe[-500:] + "\n").encode('utf-8', errors='replace'))

sftp.close()
ssh.close()
print("Done!")
