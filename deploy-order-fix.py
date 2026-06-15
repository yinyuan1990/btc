import paramiko

server = "111.170.34.80"
port = 22
username = "root"
password = "ojt574zk"

files = [
    (r"d:\soft\end\ZNHyue\web-frontend\src\hooks\api\order.ts",
     "/www/otc/ZNHyue/web-frontend/src/hooks/api/order.ts"),
]

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(server, port=port, username=username, password=password)

sftp = ssh.open_sftp()
for local, remote in files:
    sftp.put(local, remote)
    print(f"Uploaded {local} -> {remote}")
sftp.close()

stdin, stdout, stderr = ssh.exec_command(
    "cd /www/otc/ZNHyue && docker compose build --no-cache web-frontend && docker compose up -d web-frontend",
    timeout=300
)
print("Building frontend...")
print(stdout.read().decode())
print(stderr.read().decode())

ssh.close()
print("Done")
