import paramiko
import os
import sys
import stat

HOST = "111.170.34.80"
PORT = 22
USER = "root"
PASS = "ojt574zk"
LOCAL_BASE = r"D:\soft\end\ZNHyue"
REMOTE_BASE = "/www/otc/ZNHyue"

def upload_files(file_list):
    transport = paramiko.Transport((HOST, PORT))
    transport.connect(username=USER, password=PASS)
    sftp = paramiko.SFTPClient.from_transport(transport)

    for local_rel in file_list:
        local_path = os.path.join(LOCAL_BASE, local_rel.replace("/", os.sep))
        remote_path = REMOTE_BASE + "/" + local_rel.replace("\\", "/")

        if not os.path.exists(local_path):
            print(f"[SKIP] {local_rel} (local not found)")
            continue

        remote_dir = os.path.dirname(remote_path).replace("\\", "/")
        _mkdir_p(sftp, remote_dir)

        sftp.put(local_path, remote_path)
        print(f"[OK] {local_rel} -> {remote_path}")

    sftp.close()
    transport.close()
    print(f"\nDone. {len(file_list)} file(s) synced.")

def _mkdir_p(sftp, remote_dir):
    dirs_to_create = []
    d = remote_dir
    while d and d != "/":
        try:
            sftp.stat(d)
            break
        except FileNotFoundError:
            dirs_to_create.append(d)
            d = os.path.dirname(d).replace("\\", "/")
    for d in reversed(dirs_to_create):
        try:
            sftp.mkdir(d)
        except:
            pass

def ssh_exec(cmd, timeout=300):
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, PORT, USER, PASS, timeout=15)
    stdin, stdout, stderr = client.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode("utf-8", errors="replace")
    err = stderr.read().decode("utf-8", errors="replace")
    client.close()
    if out.strip():
        print(out.encode('utf-8', errors='replace').decode('utf-8', errors='replace'))
    if err.strip():
        print("[STDERR]", err.encode('utf-8', errors='replace').decode('utf-8', errors='replace'))

if __name__ == "__main__":
    if len(sys.argv) < 2:
        print("Usage:")
        print("  python sync-to-server.py upload file1 file2 ...")
        print("  python sync-to-server.py exec \"command\"")
        print("  python sync-to-server.py deploy file1 file2 ... (upload + restart php)")
        sys.exit(1)

    action = sys.argv[1]

    if action == "upload":
        upload_files(sys.argv[2:])

    elif action == "exec":
        cmd = sys.argv[2] if len(sys.argv) > 2 else "echo ok"
        ssh_exec(cmd)

    elif action == "deploy":
        files = sys.argv[2:]
        if files:
            upload_files(files)
        print("\n--- Restarting PHP container ---")
        ssh_exec("cd /www/otc/ZNHyue && docker compose restart php && sleep 3 && docker compose exec php php artisan config:cache && echo 'DEPLOY OK'")

    else:
        print(f"Unknown action: {action}")
