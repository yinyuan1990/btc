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

# 1. Upload backend
for f in [
    "blockchain-project/app/Services/Escrow/MerchantDepositAuditService.php",
    "blockchain-project/app/Http/Controllers/Api/Admin/DepositAuditController.php",
]:
    print(f"Upload {f.split('/')[-1]}...")
    sftp.put(os.path.join(LOCAL, f.replace("/", os.sep)), f"{REMOTE}/{f}")

# 2. Upload admin frontend
for f in [
    "admin-frontend/src/pages/DepositAudit/DepositRecords.tsx",
    "admin-frontend/src/api/depositAudit.ts",
]:
    print(f"Upload {f.split('/')[-1]}...")
    sftp.put(os.path.join(LOCAL, f.replace("/", os.sep)), f"{REMOTE}/{f}")

# 3. Clear cache + rebuild
run("docker exec otc-php php artisan cache:clear", "Clear cache")
run(f"cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend 2>&1", "Rebuild admin")

sftp.close()
ssh.close()
print("\nDone!")
