import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmd = """cd /www/otc/ZNHyue/blockchain-project && docker compose exec -T mysql mysql -u root -proot blockchain <<'EOSQL'
-- Find user 15100000001
SELECT id, phone, username FROM users WHERE phone = '15100000001';

-- Find merchant for this user
SELECT m.id, m.user_id, m.deposit_amount, m.deposit_tx_hash, m.status 
FROM otc_merchants m 
JOIN users u ON m.user_id = u.id 
WHERE u.phone = '15100000001';

-- Find deposit records for this user
SELECT d.id, d.user_id, d.amount, d.chain, d.status, d.tx_hash, d.created_at
FROM deposit_records d
JOIN users u ON d.user_id = u.id
WHERE u.phone = '15100000001'
ORDER BY d.id DESC;

-- Check asset_logs table
SELECT COUNT(*) as total FROM asset_logs;
EOSQL
"""
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode('utf-8', errors='replace').strip())

ssh.close()
