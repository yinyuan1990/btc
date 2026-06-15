import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r"d:\soft\end\ZNHyue"
REMOTE = "/www/otc/ZNHyue"

# 1. Backend
print("Upload backend...")
sftp.put(
    os.path.join(LOCAL, "blockchain-project", "app", "Http", "Controllers", "Api", "Admin", "ForexPlatformController.php"),
    f"{REMOTE}/blockchain-project/app/Http/Controllers/Api/Admin/ForexPlatformController.php"
)

# 2. Admin frontend
print("Upload admin frontend...")
sftp.put(
    os.path.join(LOCAL, "admin-frontend", "src", "pages", "ForexPlatform", "Reconciliation.tsx"),
    f"{REMOTE}/admin-frontend/src/pages/ForexPlatform/Reconciliation.tsx"
)

# 3. Clear backend cache
print("Clear cache...")
stdin, stdout, stderr = ssh.exec_command(
    f'cd {REMOTE}/blockchain-project && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear',
    timeout=30
)
print(stdout.read().decode('utf-8', errors='replace'))

# 4. Build admin frontend
print("Build admin frontend...")
build_cmd = (
    'docker run --rm '
    f'-v {REMOTE}/admin-frontend:/app '
    '-w /app -e VITE_API_BASE_URL=/admin-api '
    'node:22 '
    'sh -c "npm install --legacy-peer-deps 2>/dev/null && '
    'npm install vite@6 --save-dev --legacy-peer-deps 2>/dev/null && '
    'npm run build 2>&1 | tail -5"'
)
stdin, stdout, stderr = ssh.exec_command(build_cmd, timeout=300)
out = stdout.read().decode('utf-8', errors='replace')
print(out)

# 5. Copy dist to nginx
print("Copy to /opt/admin/...")
stdin, stdout, stderr = ssh.exec_command(
    f'rm -rf /opt/admin/* && cp -r {REMOTE}/admin-frontend/dist/* /opt/admin/',
    timeout=15
)
stdout.read()

print("\nDone!")
sftp.close()
ssh.close()
