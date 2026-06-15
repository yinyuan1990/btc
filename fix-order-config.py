import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

REMOTE = "/www/otc/ZNHyue/blockchain-project"

# Use a heredoc to avoid escaping issues
cmd = """cd /www/otc/ZNHyue/blockchain-project && docker compose exec -T mysql mysql -u root -proot blockchain <<'EOSQL'
SELECT id, `key`, value FROM system_configs WHERE `key` = 'order';
EOSQL
"""
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
out = stdout.read().decode('utf-8', errors='replace').strip()
err = stderr.read().decode('utf-8', errors='replace').strip()
print("Current order config:")
print(out)
if 'ERROR' in err:
    print("ERR:", err)

# Update order config to USDT values
cmd2 = """cd /www/otc/ZNHyue/blockchain-project && docker compose exec -T php php artisan tinker --execute="
\\$c = \\App\\Models\\SystemConfig::where('key', 'order')->first();
if (\\$c) {
    \\$v = \\$c->value;
    echo 'Before: ' . json_encode(\\$v) . PHP_EOL;
    \\$v['min_amount'] = 10;
    \\$v['max_amount'] = 50000;
    \\$c->value = \\$v;
    \\$c->save();
    echo 'After: ' . json_encode(\\$c->fresh()->value) . PHP_EOL;
} else {
    echo 'No order config found' . PHP_EOL;
}
" 2>&1"""
stdin, stdout, stderr = ssh.exec_command(cmd2, timeout=30)
print("\nUpdate result:")
print(stdout.read().decode('utf-8', errors='replace').strip())

# Clear cache
cmd3 = f"cd {REMOTE} && docker compose exec -T php php artisan cache:clear 2>&1"
stdin, stdout, stderr = ssh.exec_command(cmd3, timeout=30)
print("\nCache:", stdout.read().decode('utf-8', errors='replace').strip())

ssh.close()
print("Done!")
