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

if (!Schema::hasTable('ga_commission_summary')) {
    Schema::create('ga_commission_summary', function ($table) {
        $table->bigIncrements('id');
        $table->unsignedBigInteger('merchant_id');
        $table->unsignedBigInteger('user_id');
        $table->decimal('total_earned', 20, 6)->default(0);
        $table->decimal('total_paid', 20, 6)->default(0);
        $table->decimal('unpaid', 20, 6)->default(0);
        $table->timestamps();
        $table->unique('merchant_id');
        $table->index('user_id');
    });
    echo "Created ga_commission_summary\\n";
} else {
    echo "ga_commission_summary exists\\n";
}

if (!Schema::hasTable('ga_commission_logs')) {
    Schema::create('ga_commission_logs', function ($table) {
        $table->bigIncrements('id');
        $table->unsignedBigInteger('merchant_id');
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('order_id')->nullable();
        $table->string('order_no', 50)->nullable();
        $table->decimal('amount', 20, 6);
        $table->string('type', 20)->default('earn');
        $table->string('remark', 500)->nullable();
        $table->timestamps();
        $table->index(['merchant_id', 'type']);
        $table->index('order_id');
    });
    echo "Created ga_commission_logs\\n";
} else {
    echo "ga_commission_logs exists\\n";
}
"""

REMOTE = '/www/otc/ZNHyue'
with sftp.open(f'{REMOTE}/blockchain-project/create_ga_tables.php', 'w') as f:
    f.write(php_script)

cmd = f'cd {REMOTE} && docker compose exec -T php php /var/www/html/create_ga_tables.php'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', errors='replace'))
err = stderr.read().decode('utf-8', errors='replace')
if err:
    print('ERR:', err[-500:])

sftp.remove(f'{REMOTE}/blockchain-project/create_ga_tables.php')
sftp.close()
ssh.close()
print('Done!')
