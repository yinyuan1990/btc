import paramiko, sys, json

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

# Directly call the PHP code to check if tx_type_label is in the API response
cmd = r"""cd /www/otc/ZNHyue && docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;

\$orders = EscrowOrder::whereIn('order_no', ['OTC202604201347195669','OTC202604201337219327'])
    ->get(['order_no','order_type','status','chain_tx_hash']);

foreach(\$orders as \$o) {
    \$isCancelled = \$o->status == 4;
    \$isCompleted = \$o->status == 5;
    if (\$o->chain_tx_hash) {
        if (\$isCancelled) { \$label = 'lock_refunded'; }
        elseif (\$isCompleted) { \$label = 'release'; }
        else { \$label = 'lock'; }
    } else { \$label = 'none'; }
    echo \$o->order_no . ' | status=' . \$o->status . ' | tx=' . substr(\$o->chain_tx_hash,0,16) . ' | label=' . \$label . PHP_EOL;
}
"
"""

stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
out = stdout.read().decode('utf-8', errors='replace')
err = stderr.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(("API check:\n" + out + "\n").encode('utf-8', errors='replace'))
if 'Error' in err or 'Fatal' in err:
    sys.stdout.buffer.write(("ERR: " + err[:500] + "\n").encode('utf-8', errors='replace'))

# Check the actual ForexPlatformController.php on server
cmd2 = "grep -n 'tx_type_label' /www/otc/ZNHyue/blockchain-project/app/Http/Controllers/Api/Admin/ForexPlatformController.php"
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=10)
out2 = stdout2.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(("\nBackend file check:\n" + out2 + "\n").encode('utf-8', errors='replace'))

# Check JS dist for tx_type_label
cmd3 = "grep -o 'tx_type_label\\|tx_type' /opt/admin/assets/*.js 2>/dev/null | head -5; echo '---'; grep -o 'tx_type_label\\|tx_type' /www/otc/ZNHyue/admin-frontend/dist/assets/*.js 2>/dev/null | head -5"
stdin3, stdout3, stderr3 = ssh.exec_command(cmd3, timeout=10)
out3 = stdout3.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(("\nJS check (opt/admin + dist):\n" + out3 + "\n").encode('utf-8', errors='replace'))

# Check the NEW container's JS
cmd4 = "docker exec otc-admin sh -c \"grep -o 'tx_type_label' /usr/share/nginx/html/assets/*.js 2>/dev/null | head -3 || echo 'NOT FOUND in container'\""
stdin4, stdout4, stderr4 = ssh.exec_command(cmd4, timeout=10)
out4 = stdout4.read().decode('utf-8', errors='replace')
sys.stdout.buffer.write(("\nContainer JS check:\n" + out4 + "\n").encode('utf-8', errors='replace'))

ssh.close()
