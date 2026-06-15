import paramiko, os, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r"d:\soft\end\ZNHyue"
REMOTE = "/www/otc/ZNHyue"

print("Upload listing page.tsx...")
sftp.put(
    os.path.join(LOCAL, "web-frontend", "src", "app", "(main)", "merchant", "listing", "page.tsx"),
    f"{REMOTE}/web-frontend/src/app/(main)/merchant/listing/page.tsx"
)

print("Rebuild web-frontend...")
stdin, stdout, stderr = ssh.exec_command(
    f"cd {REMOTE} && docker compose build web-frontend && docker compose up -d web-frontend 2>&1",
    timeout=600
)
out = stdout.read().decode('utf-8', errors='replace').strip()
safe = out.replace('\u2713', 'v')
sys.stdout.buffer.write((safe[-400:] + "\n").encode('utf-8', errors='replace'))

sftp.close()
ssh.close()
print("Done!")
