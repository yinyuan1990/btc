import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=600):
    print(f">>> {cmd[:80]}...")
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace')
    err = stderr.read().decode('utf-8', errors='replace')
    # avoid gbk encode errors
    safe = (out + err).replace('\u2713', 'v').replace('\u2714', 'v')
    sys.stdout.buffer.write((safe[:2000] + "\n").encode('utf-8', errors='replace'))
    return out

# Rebuild otc-admin container (includes npm install + build inside Dockerfile)
print("=== Rebuild otc-admin container ===")
run("cd /www/otc/ZNHyue && docker compose build admin-frontend 2>&1", timeout=600)

print("=== Restart otc-admin ===")
run("cd /www/otc/ZNHyue && docker compose up -d admin-frontend 2>&1")

import time; time.sleep(3)

print("=== Verify ===")
run("curl -s http://127.0.0.1:3001/ | grep -o 'assets/[^\"]*\\.js'")

ssh.close()
print("Done!")
