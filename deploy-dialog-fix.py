import paramiko

server = "111.170.34.80"
port = 22
username = "root"
password = "ojt574zk"

files = [
    # Web-frontend: Textarea, Dialog, globals.css
    (r"d:\soft\end\ZNHyue\web-frontend\src\components\ui\textarea.tsx",
     "/www/otc/ZNHyue/web-frontend/src/components/ui/textarea.tsx"),
    (r"d:\soft\end\ZNHyue\web-frontend\src\components\ui\dialog.tsx",
     "/www/otc/ZNHyue/web-frontend/src/components/ui/dialog.tsx"),
    (r"d:\soft\end\ZNHyue\web-frontend\src\app\globals.css",
     "/www/otc/ZNHyue/web-frontend/src/app/globals.css"),
    # Admin-frontend: index.css (modal fixes)
    (r"d:\soft\end\ZNHyue\admin-frontend\src\index.css",
     "/www/otc/ZNHyue/admin-frontend/src/index.css"),
]

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(server, port=port, username=username, password=password)

sftp = ssh.open_sftp()
for local, remote in files:
    sftp.put(local, remote)
    print(f"Uploaded {local} -> {remote}")
sftp.close()

# Rebuild web-frontend
print("\n=== Building web-frontend ===")
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose build --no-cache web-frontend && docker compose up -d --force-recreate web-frontend",
    timeout=300
)
print(stdout.read().decode())
print(stderr.read().decode())

# Rebuild admin-frontend
print("\n=== Building admin-frontend ===")
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose build --no-cache admin-frontend && docker compose up -d --force-recreate admin-frontend",
    timeout=300
)
print(stdout.read().decode())
print(stderr.read().decode())

ssh.close()
print("\n=== Done ===")
