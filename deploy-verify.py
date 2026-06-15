#!/usr/bin/env python3
import paramiko, sys
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmds = [
    ('Docker containers', 'cd /www/otc/ZNHyue && docker compose ps --format "table {{.Name}}\t{{.Status}}\t{{.Ports}}"'),
    ('Host nginx ports', 'ss -tlnp | grep nginx'),
    ('Admin served from', 'ls -la /opt/admin/index.html'),
    ('Web-frontend check', 'cd /www/otc/ZNHyue && docker compose exec -T web-frontend ls /app/.next/BUILD_ID 2>/dev/null || echo "no .next"'),
    ('PHP volume mount', 'cd /www/otc/ZNHyue && docker compose exec -T php ls /var/www/html/app/Services/Escrow/MerchantService.php 2>/dev/null'),
]

for label, cmd in cmds:
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    sys.stdout.buffer.write(f"\n=== {label} ===\n{out}\n".encode('utf-8'))
    if err and 'obsolete' not in err:
        sys.stdout.buffer.write(f"  ERR: {err[:200]}\n".encode('utf-8'))

ssh.close()
