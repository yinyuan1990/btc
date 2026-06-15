import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, label=""):
    if label:
        sys.stdout.buffer.write(f"\n=== {label} ===\n".encode('utf-8'))
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    safe = (out + "\n" + err).replace('\u2713', 'v')[-2000:]
    sys.stdout.buffer.write(f"{safe}\n".encode('utf-8', errors='replace'))
    return out

# 1. Check web frontend build path
run("docker exec otc-web find / -name '*.js' -path '*listing*' 2>/dev/null | head -5", "Find listing JS")
run("docker exec otc-web find / -name '*.js' -path '*_next*' 2>/dev/null | head -10", "Find _next JS")
run("docker exec otc-web ls -la /app/ 2>/dev/null || docker exec otc-web ls -la /usr/share/nginx/html/ 2>/dev/null", "Check web root")

# 2. Check if 500 is in any compiled file
run("docker exec otc-web sh -c 'grep -rl \"500-50000\" /app/ 2>/dev/null || grep -rl \"500-50000\" /usr/share/nginx/html/ 2>/dev/null || echo NO_MATCH'", "Search 500-50000 in build")
run("docker exec otc-web sh -c 'grep -rl \"num>=500\" /app/ 2>/dev/null || grep -rl \">=500\" /usr/share/nginx/html/ 2>/dev/null || echo NO_500_MATCH'", "Search >=500 in build")

ssh.close()
sys.stdout.buffer.write(b"\nDone!\n")
