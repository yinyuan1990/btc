#!/usr/bin/env python3
import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

sftp = ssh.open_sftp()
sftp.put(
    r'd:\soft\end\ZNHyue\blockchain-project\app\Http\Controllers\Api\Admin\ForexPlatformController.php',
    '/www/otc/ZNHyue/blockchain-project/app/Http/Controllers/Api/Admin/ForexPlatformController.php'
)
sftp.put(
    r'd:\soft\end\ZNHyue\admin-frontend\src\pages\ForexPlatform\Reconciliation.tsx',
    '/www/otc/ZNHyue/admin-frontend/src/pages/ForexPlatform/Reconciliation.tsx'
)
print('Files uploaded')
sftp.close()

# Clear PHP cache
cmd = 'cd /www/otc/ZNHyue && docker compose exec -T php php artisan config:clear 2>&1'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
print(stdout.read().decode('utf-8', errors='replace'))

# Build admin-frontend using node:20
print('Building admin-frontend with node:20...')
cmd2 = 'cd /www/otc/ZNHyue && docker run --rm -v /www/otc/ZNHyue/admin-frontend:/app -w /app node:20-alpine sh -c "npm install --legacy-peer-deps 2>&1 && npm run build 2>&1"'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=300)
raw = stdout2.read().decode('utf-8', errors='replace')
tail = raw[-800:] if len(raw) > 800 else raw
sys.stdout.buffer.write(tail.encode('utf-8', errors='replace'))
sys.stdout.buffer.write(b'\n')

# Copy dist
cmd3 = 'cp -rf /www/otc/ZNHyue/admin-frontend/dist/* /opt/admin/ 2>&1 && echo "OK: Copied to /opt/admin"'
stdin3, stdout3, stderr3 = ssh.exec_command(cmd3, timeout=10)
print(stdout3.read().decode('utf-8', errors='replace'))

ssh.close()
print('Done!')
