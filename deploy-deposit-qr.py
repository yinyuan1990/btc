import paramiko, sys

server = "111.170.34.80"
port = 22
username = "root"
password = "ojt574zk"

files = [
    (r"d:\soft\end\ZNHyue\admin-frontend\src\pages\ForexPlatform\List.tsx",
     "/www/otc/ZNHyue/admin-frontend/src/pages/ForexPlatform/List.tsx"),
]

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(server, port=port, username=username, password=password)

sftp = ssh.open_sftp()
for local, remote in files:
    sftp.put(local, remote)
    print(f"Uploaded {local} -> {remote}")
sftp.close()

print("\n=== Building admin-frontend ===")
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose build --no-cache admin-frontend && docker compose up -d --force-recreate admin-frontend",
    timeout=300
)
sys.stdout.buffer.write(stdout.read())
sys.stdout.buffer.write(stderr.read())

ssh.close()
print("\n=== Done ===")
