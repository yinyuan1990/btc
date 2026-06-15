import paramiko, time, os

SERVER = '43.163.117.235'
REMOTE_BASE = '/www/otc'
LOCAL_BASE = '/Users/chengyuan/btc/ZNHyue'

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect(SERVER, port=22, username='root', password='U9a2\\as7T;1sD', timeout=20)
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f"\n$ {cmd}", flush=True)
    transport = ssh.get_transport()
    chan = transport.open_session()
    chan.settimeout(timeout)
    chan.set_combine_stderr(True)
    chan.exec_command(cmd)
    while True:
        if chan.recv_ready():
            data = chan.recv(4096).decode(errors='replace')
            print(data, end='', flush=True)
        if chan.exit_status_ready() and not chan.recv_ready():
            break
        time.sleep(0.3)
    rc = chan.recv_exit_status()
    print(f"\n[exit: {rc}]")
    return rc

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

print("=" * 60)
print("Upload web frontend files")
print("=" * 60)

web_files = [
    'web-frontend/src/components/layout/main-layout.tsx',
    'web-frontend/src/app/(main)/profile/page.tsx',
]

for f in web_files:
    upload(f)

print("\n" + "=" * 60)
print("Docker rebuild web-frontend")
print("=" * 60)

run(f'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend')

time.sleep(5)
run(f'cd {REMOTE_BASE} && docker compose ps web-frontend')

sftp.close()
ssh.close()
print("\nDone!")
