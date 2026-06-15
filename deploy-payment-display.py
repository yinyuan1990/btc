import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=120):
    print(f">>> {cmd}")
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode()
    err = stderr.read().decode()
    if out: print(out[:2000])
    if err: print(f"STDERR: {err[:1000]}")
    return out

def upload(local, remote):
    print(f"UPLOAD: {local} -> {remote}")
    sftp.put(local, remote)

LOCAL = r"d:\soft\end\ZNHyue"
REMOTE = "/www/otc/ZNHyue"

# 1. Backend: OrderController.php
upload(
    os.path.join(LOCAL, "blockchain-project", "app", "Http", "Controllers", "Api", "Escrow", "OrderController.php"),
    f"{REMOTE}/blockchain-project/app/Http/Controllers/Api/Escrow/OrderController.php"
)

# 2. Web frontend: order detail page
upload(
    os.path.join(LOCAL, "web-frontend", "src", "app", "(main)", "order", "[id]", "page.tsx"),
    f"{REMOTE}/web-frontend/src/app/(main)/order/[id]/page.tsx"
)

# 3. Clear backend cache
print("\n=== Clear backend cache ===")
run("cd /www/otc/ZNHyue/blockchain-project && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear")

# 4. Rebuild web-frontend (Next.js needs docker rebuild)
print("\n=== Rebuild web-frontend ===")
run("cd /www/otc/ZNHyue && docker compose build web-frontend && docker compose up -d web-frontend", timeout=600)

print("\nDeploy done!")
sftp.close()
ssh.close()
