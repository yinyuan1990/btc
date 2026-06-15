import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    out = stdout.read().decode('utf-8', errors='replace')
    err = stderr.read().decode('utf-8', errors='replace')
    sys.stdout.buffer.write((out + err + "\n").encode('utf-8', errors='replace'))
    return out

# Check what the backend routes look like
# The admin frontend sends: /admin-api/admin/forex-platform/1/reconciliation
# The Laravel routes are:   /admin/admin/forex-platform/{id}/reconciliation (via admin_api.php prefix)
# Let's check routes
print("=== Check Laravel admin routes ===")
run("cd /www/otc/ZNHyue/blockchain-project && docker compose exec -T php php artisan route:list --path=forex-platform 2>/dev/null | head -10")

# Check admin_api.php route prefix
print("=== Check route prefix ===")
run("head -20 /www/otc/ZNHyue/blockchain-project/routes/admin_api.php")

# Check RouteServiceProvider or api prefix
print("=== Check route service provider ===")
run("grep -A5 'admin_api\\|admin-api' /www/otc/ZNHyue/blockchain-project/app/Providers/RouteServiceProvider.php 2>/dev/null || grep -r 'admin_api\\|admin-api' /www/otc/ZNHyue/blockchain-project/app/Providers/ 2>/dev/null | head -10")

ssh.close()
