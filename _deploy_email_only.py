import paramiko, time, subprocess, os

SERVER = '43.163.117.235'
PORT = 22
USER = 'root'
PASS = 'U9a2\\as7T;1sD'
PROJECT_DIR = '/www/otc'

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(SERVER, port=PORT, username=USER, password=PASS, timeout=20)

def run(cmd, timeout=120):
    print(f"\n$ {cmd}", flush=True)
    transport = ssh.get_transport()
    chan = transport.open_session()
    chan.settimeout(timeout)
    chan.set_combine_stderr(True)
    chan.exec_command(cmd)
    out = ''
    while True:
        if chan.recv_ready():
            data = chan.recv(4096).decode(errors='replace')
            print(data, end='', flush=True)
            out += data
        if chan.exit_status_ready() and not chan.recv_ready():
            break
        time.sleep(0.3)
    rc = chan.recv_exit_status()
    print(f"\n[exit: {rc}]")
    return rc, out

def upload_dir(local_dir, remote_dir):
    sftp = ssh.open_sftp()
    for root, dirs, files in os.walk(local_dir):
        for f in files:
            local_path = os.path.join(root, f)
            rel = os.path.relpath(local_path, local_dir)
            remote_path = remote_dir + '/' + rel
            remote_parent = os.path.dirname(remote_path)
            try:
                sftp.stat(remote_parent)
            except FileNotFoundError:
                parts = remote_parent.split('/')
                for i in range(2, len(parts) + 1):
                    try:
                        sftp.mkdir('/'.join(parts[:i]))
                    except:
                        pass
            print(f"  UPLOAD {rel}")
            sftp.put(local_path, remote_path)
    sftp.close()

def upload_file(local_path, remote_path):
    sftp = ssh.open_sftp()
    print(f"  UPLOAD {local_path} -> {remote_path}")
    sftp.put(local_path, remote_path)
    sftp.close()

LOCAL_BASE = '/Users/chengyuan/btc/ZNHyue'

print("=" * 60)
print("STEP 1: Upload backend changes")
print("=" * 60)

backend_files = [
    ('blockchain-project/app/Common/functions.php', f'{PROJECT_DIR}/blockchain-project/app/Common/functions.php'),
    ('blockchain-project/app/Http/Controllers/Api/V1/UserSecurityController.php', f'{PROJECT_DIR}/blockchain-project/app/Http/Controllers/Api/V1/UserSecurityController.php'),
    ('blockchain-project/app/Http/Controllers/Appapi/V1/UserSecurityController.php', f'{PROJECT_DIR}/blockchain-project/app/Http/Controllers/Appapi/V1/UserSecurityController.php'),
    ('blockchain-project/app/Http/Controllers/Api/Escrow/CryptoDepositWithdrawController.php', f'{PROJECT_DIR}/blockchain-project/app/Http/Controllers/Api/Escrow/CryptoDepositWithdrawController.php'),
    ('blockchain-project/app/Http/Controllers/Admin/ConfigController.php', f'{PROJECT_DIR}/blockchain-project/app/Http/Controllers/Admin/ConfigController.php'),
    ('blockchain-project/routes/admin_api.php', f'{PROJECT_DIR}/blockchain-project/routes/admin_api.php'),
]

for local_rel, remote in backend_files:
    upload_file(f'{LOCAL_BASE}/{local_rel}', remote)

print("\n" + "=" * 60)
print("STEP 2: Clear PHP caches and restart")
print("=" * 60)

run(f"docker exec otc-php bash -c 'cd /var/www/html && php artisan config:clear && php artisan cache:clear && php artisan route:clear'")
run(f"cd {PROJECT_DIR} && docker compose restart php 2>&1")
time.sleep(3)

print("\n" + "=" * 60)
print("STEP 3: Build and deploy admin frontend")
print("=" * 60)

print("Building admin frontend locally...")
result = subprocess.run(
    ['npm', 'run', 'build'],
    cwd=f'{LOCAL_BASE}/admin-frontend',
    capture_output=True, text=True, timeout=120
)
print(result.stdout[-500:] if result.stdout else '')
if result.returncode != 0:
    print("BUILD ERROR:", result.stderr[-500:])
else:
    print("Admin frontend built successfully")
    upload_dir(f'{LOCAL_BASE}/admin-frontend/dist', f'{PROJECT_DIR}/admin-frontend/dist')

print("\n" + "=" * 60)
print("STEP 4: Build and deploy web frontend")
print("=" * 60)

print("Building web frontend locally...")
result = subprocess.run(
    ['npm', 'run', 'build'],
    cwd=f'{LOCAL_BASE}/web-frontend',
    capture_output=True, text=True, timeout=180
)
print(result.stdout[-500:] if result.stdout else '')
if result.returncode != 0:
    print("BUILD ERROR:", result.stderr[-1000:])
else:
    print("Web frontend built successfully")
    run(f"docker exec otc-web-frontend sh -c 'rm -rf /app/.next/static/* 2>/dev/null; true'")

    sftp = ssh.open_sftp()
    next_dir = f'{LOCAL_BASE}/web-frontend/.next'
    for root, dirs, files in os.walk(next_dir):
        for f in files:
            local_path = os.path.join(root, f)
            rel = os.path.relpath(local_path, f'{LOCAL_BASE}/web-frontend')
            remote_path = f'{PROJECT_DIR}/web-frontend/{rel}'
            remote_parent = os.path.dirname(remote_path)
            try:
                sftp.stat(remote_parent)
            except FileNotFoundError:
                parts = remote_parent.split('/')
                for i in range(2, len(parts) + 1):
                    try:
                        sftp.mkdir('/'.join(parts[:i]))
                    except:
                        pass
            sftp.put(local_path, remote_path)
    sftp.close()
    print("Web frontend .next uploaded")

    run(f"cd {PROJECT_DIR} && docker compose restart web-frontend 2>&1")
    time.sleep(5)

print("\n" + "=" * 60)
print("STEP 5: Restart nginx")
print("=" * 60)
run(f"cd {PROJECT_DIR} && docker compose restart nginx 2>&1")

print("\n" + "=" * 60)
print("STEP 6: Verify backend routes")
print("=" * 60)
run(f"docker exec otc-php bash -c 'cd /var/www/html && php artisan route:list 2>/dev/null | grep order-notify'")
run(f"docker exec otc-php bash -c 'cd /var/www/html && php artisan route:list 2>/dev/null | grep toggle-test'")

ssh.close()
print("\n\nDeployment complete!")
