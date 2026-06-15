import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=600):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out:
            print(out[:5000].encode('ascii', errors='replace').decode())
    except:
        print('[output contains special chars, skipped]')
    try:
        if err:
            print(f'STDERR: {err[:2000].encode("ascii", errors="replace").decode()}')
    except:
        pass
    print()
    return out

REMOTE_BASE = '/www/otc/ZNHyue'

print('=== Restarting web-frontend ===')
run(f'cd {REMOTE_BASE} && docker compose up -d web-frontend', timeout=120)

print('=== Verify container status ===')
run("docker ps --format 'table {{.Names}}\t{{.Status}}' | grep -E 'otc-web'")

print('=== Check if build was successful ===')
run(f"docker compose -f {REMOTE_BASE}/docker-compose.yml images web-frontend")

ssh.close()
print('\nDone!')
