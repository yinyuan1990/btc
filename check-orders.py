import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmd = r"""cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e "
SELECT id, order_no, order_type, status, source,
       usdt_amount, cny_amount, fee, actual_amount,
       chain_tx_hash,
       forex_order_id, forex_platform_id,
       created_at, locked_at, paid_at, completed_at, cancelled_at
FROM escrow_orders
WHERE order_no IN ('OTC202604201337219327','OTC202604201347195669')
\G
"
"""

stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
out = stdout.read().decode('utf-8', errors='replace')
err = stderr.read().decode('utf-8', errors='replace')
print(out)
if 'ERROR' in err: print(f"STDERR: {err[:500]}")

# Also check the hy.txt log for these orders
cmd2 = 'grep -E "OTC202604201337219327|OTC202604201347195669" /www/otc/ZNHyue/blockchain-project/hy.txt 2>/dev/null || grep -E "OTC202604201337219327|OTC202604201347195669" /var/www/html/hy.txt 2>/dev/null'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=15)
log = stdout2.read().decode('utf-8', errors='replace')
if log:
    print("\n=== HY LOG ===")
    print(log[:3000])

ssh.close()
