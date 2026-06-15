import paramiko, os, sys
sys.stdout.reconfigure(encoding='utf-8', errors='replace')

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

REMOTE = '/www/otc/ZNHyue'
LOCAL = r'd:\soft\end\ZNHyue'

backend_files = [
    'blockchain-project/app/Models/Escrow/GaCommissionSummary.php',
    'blockchain-project/app/Models/Escrow/GaCommissionLog.php',
    'blockchain-project/app/Http/Controllers/Api/Admin/GaCommissionController.php',
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
    'blockchain-project/routes/admin_api.php',
    'blockchain-project/database/migrations/2026_04_23_010000_create_ga_commission_tables.php',
]

admin_files = [
    'admin-frontend/src/pages/Finance/GaCommission.tsx',
    'admin-frontend/src/App.tsx',
    'admin-frontend/src/components/Layout/AdminLayout.tsx',
]

for rel in backend_files + admin_files:
    local_path = os.path.join(LOCAL, rel)
    remote_path = f'{REMOTE}/{rel}'
    try:
        sftp.stat(os.path.dirname(remote_path))
    except FileNotFoundError:
        pass
    sftp.put(local_path, remote_path)
    print(f'Upload: {rel}')

# Create DB tables
print('\nCreating database tables...')
php_script = """<?php
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make('Illuminate\\Contracts\\Console\\Kernel')->bootstrap();

if (!Schema::hasTable('ga_commission_summary')) {
    Schema::create('ga_commission_summary', function ($table) {
        $table->id();
        $table->unsignedBigInteger('merchant_id')->comment('总代理承兑商ID');
        $table->unsignedBigInteger('user_id')->comment('总代理用户ID');
        $table->decimal('total_earned', 20, 6)->default(0);
        $table->decimal('total_paid', 20, 6)->default(0);
        $table->decimal('unpaid', 20, 6)->default(0);
        $table->timestamps();
        $table->unique('merchant_id');
        $table->index('user_id');
    });
    echo "Created ga_commission_summary\\n";
} else {
    echo "ga_commission_summary already exists\\n";
}

if (!Schema::hasTable('ga_commission_logs')) {
    Schema::create('ga_commission_logs', function ($table) {
        $table->id();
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
    echo "ga_commission_logs already exists\\n";
}
"""
with sftp.open(f'{REMOTE}/blockchain-project/create_ga_tables.php', 'w') as f:
    f.write(php_script)
cmd = f'cd {REMOTE} && docker compose exec -T php php /var/www/html/create_ga_tables.php'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', errors='replace'))
err = stderr.read().decode('utf-8', errors='replace')
if 'error' in err.lower() or 'fatal' in err.lower():
    print('ERR:', err[-500:])
sftp.remove(f'{REMOTE}/blockchain-project/create_ga_tables.php')

# Clear cache
print('Clearing Laravel cache...')
cmd = f'cd {REMOTE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
stdout.read()
print('  Done')

# Build admin frontend
print('Building admin-frontend...')
cmd = f'cd {REMOTE} && docker compose build admin-frontend && docker compose up -d admin-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
out = stdout.read().decode('utf-8', errors='replace')
err = stderr.read().decode('utf-8', errors='replace')
print(err[-500:] if len(err) > 500 else err)
print('All done!')

sftp.close()
ssh.close()
