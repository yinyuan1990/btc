import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:2000])
    except:
        print(out[:2000].encode('ascii', errors='replace').decode())
    print()

# Get a specific file in kyc dir
run("docker exec otc-php ls /var/www/html/storage/app/public/kyc/ | head -3")

# Check nginx can see same files
run("docker exec otc-nginx ls /var/www/html/storage/app/public/kyc/ 2>/dev/null | head -3")

# Test a specific file
run("docker exec otc-php ls /var/www/html/storage/app/public/kyc/ | head -1")

# Curl a specific file
run("curl -sI 'http://127.0.0.1:8000/storage/kyc/0OU9u3PUeG6N3CQysGxbhzkvVxmmYkgl9o1l0zLM.png' 2>/dev/null | head -10")

# Try chat directory too
run("docker exec otc-php ls /var/www/html/storage/app/public/chat/ | head -3")
run("curl -sI 'http://127.0.0.1:8000/storage/chat/' 2>/dev/null | head -5")

# Also test from external
run("curl -sI 'http://111.170.34.80:8000/storage/kyc/0OU9u3PUeG6N3CQysGxbhzkvVxmmYkgl9o1l0zLM.png' 2>/dev/null | head -10")

ssh.close()
print('Done!')
