import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmds = [
    # Query with backtick-escaped key column
    r"""docker exec otc-php bash -c 'php -r "\$pdo=new PDO(\"mysql:host=mysql;dbname=blockchain\",\"root\",\"root\"); \$s=\$pdo->query(\"SELECT * FROM system_configs WHERE \x60key\x60=\x27order\x27\"); var_dump(\$s->fetchAll(PDO::FETCH_ASSOC));"'""",
    # Test what Laravel actually does - create a test PHP script
    r"""docker exec otc-php bash -c 'cat > /tmp/test_config.php << '"'"'SCRIPT'"'"'
<?php
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

try {
    $config = \App\Models\SystemConfig::where("key", "order")->first();
    if ($config) {
        echo "FOUND: " . $config->value . PHP_EOL;
    } else {
        echo "NOT_FOUND" . PHP_EOL;
    }
} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
}

// Also test the ConfigController get logic
try {
    $controller = new \App\Http\Controllers\Admin\ConfigController();
    $response = $controller->get("order");
    echo "CONTROLLER: " . $response->getContent() . PHP_EOL;
} catch (\Exception $e) {
    echo "CTRL_ERROR: " . $e->getMessage() . PHP_EOL;
}
SCRIPT
php /tmp/test_config.php'""",
]

for cmd in cmds:
    label = cmd[:100].encode('ascii', errors='replace').decode()
    sys.stdout.buffer.write(f"\n=== {label} ===\n".encode('utf-8'))
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    safe = (out + "\n" + err).replace('\u23ce', '').replace('\u2713', 'v')[-2000:]
    sys.stdout.buffer.write(f"{safe}\n".encode('utf-8'))

ssh.close()
sys.stdout.buffer.write(b"\nDone!\n")
