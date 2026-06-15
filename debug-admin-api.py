import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    out = stdout.read().decode('utf-8', errors='replace')
    return out

# Check ALL nginx configs to find which port serves admin
print("=== All nginx listen ports ===")
raw = run("grep -r 'listen' /etc/nginx/conf.d/ 2>/dev/null")
sys.stdout.buffer.write(raw.encode('utf-8', errors='replace'))

# Check docker compose ports
print("\n=== Docker ports ===")
raw2 = run("cd /www/otc/ZNHyue && docker compose ps --format 'table {{.Name}}\t{{.Ports}}' 2>/dev/null | grep -v warning")
sys.stdout.buffer.write(raw2.encode('utf-8', errors='replace'))

# Check if otc-admin (3001) serves the admin frontend
print("\n=== otc-admin container check ===")
raw3 = run("curl -sI http://127.0.0.1:3001/ | head -5")
sys.stdout.buffer.write(raw3.encode('utf-8', errors='replace'))

# Check if 3001 has reconciliation page
print("\n=== Check 3001 has tx_type_label in JS ===")
raw4 = run("curl -s http://127.0.0.1:3001/ | grep -o 'assets/[^\"]*\\.js'")
sys.stdout.buffer.write(("JS files on 3001: " + raw4).encode('utf-8', errors='replace'))

# Check what otc-admin serves
print("\n=== otc-admin Dockerfile / config ===")
raw5 = run("grep -A5 'admin' /www/otc/ZNHyue/docker-compose.yml | head -20")
sys.stdout.buffer.write(raw5.encode('utf-8', errors='replace'))

ssh.close()
