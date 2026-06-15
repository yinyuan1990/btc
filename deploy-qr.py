import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

def run(cmd, timeout=600):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-2000:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[-500:].encode("ascii", errors="replace").decode()}')
    print()

print('=== Upload invite page ===')
sftp.put(r'd:\soft\end\ZNHyue\web-frontend\src\app\(main)\invite\page.tsx',
         '/www/otc/ZNHyue/web-frontend/src/app/(main)/invite/page.tsx')
print('Done')

print('\n=== Build ===')
run('cd /www/otc/ZNHyue && docker compose build --no-cache web-frontend', timeout=600)

print('\n=== Restart ===')
run('cd /www/otc/ZNHyue && docker compose up -d --force-recreate web-frontend', timeout=60)

print('\n=== Status ===')
run('docker ps --format "table {{.Names}}\\t{{.Status}}"', timeout=15)

sftp.close()
ssh.close()
print('All done!')
