import paramiko, time, os

SERVER = '43.163.117.235'
PORT = 22
USER = 'root'
PASS = 'U9a2\\as7T;1sD'
REMOTE_BASE = '/www/otc'
LOCAL_BASE = '/Users/chengyuan/btc/ZNHyue'

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(SERVER, port=PORT, username=USER, password=PASS, timeout=20)
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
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

def upload(local_rel):
    local_path = os.path.join(LOCAL_BASE, local_rel)
    remote_path = f'{REMOTE_BASE}/{local_rel}'
    remote_dir = os.path.dirname(remote_path)
    try:
        sftp.stat(remote_dir)
    except FileNotFoundError:
        parts = remote_dir.split('/')
        for i in range(2, len(parts) + 1):
            try:
                sftp.mkdir('/'.join(parts[:i]))
            except:
                pass
    print(f"  UPLOAD {local_rel}")
    sftp.put(local_path, remote_path)

# ============================================================
# Admin frontend - upload changed files + docker rebuild
# ============================================================
print("=" * 60)
print("STEP 1: Upload admin frontend source files")
print("=" * 60)

admin_files = [
    'admin-frontend/src/pages/Config/SmsConfig.tsx',
    'admin-frontend/src/components/Layout/AdminLayout.tsx',
]

for f in admin_files:
    upload(f)

print("\n" + "=" * 60)
print("STEP 2: Docker rebuild admin-frontend")
print("=" * 60)

run(f'cd {REMOTE_BASE} && docker compose build admin-frontend && docker compose up -d admin-frontend')

# ============================================================
# Web frontend - upload changed files + docker rebuild
# ============================================================
print("\n" + "=" * 60)
print("STEP 3: Upload web frontend source files")
print("=" * 60)

web_files = [
    'web-frontend/src/app/(main)/security/page.tsx',
    'web-frontend/src/app/(main)/wallet/withdraw/page.tsx',
    'web-frontend/src/app/login/page.tsx',
    'web-frontend/src/components/bind-email-dialog.tsx',
]

for f in web_files:
    upload(f)

print("\n" + "=" * 60)
print("STEP 4: Docker rebuild web-frontend")
print("=" * 60)

run(f'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend')

# ============================================================
# Verify
# ============================================================
print("\n" + "=" * 60)
print("STEP 5: Verify containers are running")
print("=" * 60)

time.sleep(5)
run(f'cd {REMOTE_BASE} && docker compose ps')

sftp.close()
ssh.close()
print("\n\nDone!")
