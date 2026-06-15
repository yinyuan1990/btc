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

print("=== Upload listing page (OKX rate integration) ===")
upload("web-frontend/src/app/(main)/merchant/listing/page.tsx",
       f"{REMOTE}/web-frontend/src/app/(main)/merchant/listing/page.tsx")

print("\n=== Upload admin RateConfig.tsx ===")
upload("admin-frontend/src/pages/Config/RateConfig.tsx",
       f"{REMOTE}/admin-frontend/src/pages/Config/RateConfig.tsx")

print("\n=== Rebuild web-frontend ===")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v')
print(safe[-400:])

print("\n=== Rebuild admin-frontend ===")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v')
print(safe[-300:])

sftp.close()
ssh.close()
print("\n=== Done! ===")
