import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

cmd = '''cd /www/otc/ZNHyue && docker compose exec -T php php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make("Illuminate\\\\Contracts\\\\Console\\\\Kernel")->bootstrap();
$rows = \\App\\Models\\RateConfig::orderBy("id","desc")->take(5)->get();
echo json_encode($rows, JSON_PRETTY_PRINT);
'
'''
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=20)
out = stdout.read().decode('utf-8', 'replace')
err = stderr.read().decode('utf-8', 'replace')
print(out)
if err.strip():
    print('ERR:', err[-1000:])
ssh.close()
