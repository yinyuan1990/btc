import paramiko
import os

server = "111.170.34.80"
port = 22
username = "root"
password = "ojt574zk"

local_file = r"d:\soft\end\ZNHyue\web-frontend\src\app\(main)\c2c\page.tsx"
remote_file = "/www/otc/ZNHyue/web-frontend/src/app/(main)/c2c/page.tsx"

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(server, port=port, username=username, password=password)

sftp = ssh.open_sftp()
sftp.put(local_file, remote_file)
sftp.close()
print(f"Uploaded {local_file} -> {remote_file}")

# Rebuild frontend
stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose build --no-cache web-frontend && docker compose up -d web-frontend",
    timeout=300
)
print("Building frontend...")
print(stdout.read().decode())
print(stderr.read().decode())

ssh.close()
print("Done")
