import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    return stdout.read().decode('utf-8', 'replace') + stderr.read().decode('utf-8', 'replace')

print("=== Container status ===")
print(run("cd /www/otc/ZNHyue && docker compose ps otc-web 2>&1"))

print("=== BUILD_ID ===")
print(run("docker exec otc-web cat /app/.next/BUILD_ID 2>&1"))

print("=== Order list page chunk files ===")
print(run("docker exec otc-web ls /app/.next/static/chunks/app/\\(main\\)/order/ 2>&1"))

print("=== Bundle isMerchant logic ===")
files = run("docker exec otc-web ls /app/.next/static/chunks/app/\\(main\\)/order/ 2>&1").strip().split('\n')
for f in files:
    f = f.strip()
    if f.startswith('page-') and f.endswith('.js'):
        content = run(f"docker exec otc-web cat '/app/.next/static/chunks/app/(main)/order/{f}'")
        import re
        for m in re.finditer(r'.{{0,60}}isMerchant.{{0,60}}', content):
            print(f"[{f}] {m.group()}")
        break

ssh.close()
