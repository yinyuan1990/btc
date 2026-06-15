import paramiko, sys
sys.stdout.reconfigure(encoding='utf-8', errors='replace')
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

php_script = """<?php
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make('Illuminate\\Contracts\\Console\\Kernel')->bootstrap();

$updated = DB::update("
    UPDATE asset_logs al
    JOIN escrow_orders eo ON al.order_id = eo.id
    SET al.created_at = eo.created_at, al.updated_at = eo.created_at
    WHERE al.created_at IS NULL AND al.order_id IS NOT NULL
");
echo "Updated from orders: $updated\\n";

$updated2 = DB::update("
    UPDATE asset_logs SET created_at = NOW(), updated_at = NOW()
    WHERE created_at IS NULL
");
echo "Updated remaining: $updated2\\n";

$nullCount = DB::table('asset_logs')->whereNull('created_at')->count();
echo "Still null: $nullCount\\n";

$sample = DB::table('asset_logs')->select('id','order_id','created_at')->orderByDesc('id')->limit(5)->get();
echo json_encode($sample) . "\\n";
"""

with sftp.open('/www/otc/ZNHyue/blockchain-project/backfill_time.php', 'w') as f:
    f.write(php_script)
print('Uploaded script')

cmd = 'cd /www/otc/ZNHyue && docker compose exec -T php php /var/www/html/backfill_time.php'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', errors='replace'))
err = stderr.read().decode('utf-8', errors='replace')
if err:
    print('ERR:', err[-500:])

sftp.remove('/www/otc/ZNHyue/blockchain-project/backfill_time.php')
print('Cleaned up')
sftp.close()
ssh.close()
