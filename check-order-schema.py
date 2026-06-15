import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"{sql}\""
    return ssh.exec_command(cmd, timeout=30)[1].read().decode('utf-8', 'replace')

print("=== escrow_orders columns ===")
print(run("DESCRIBE escrow_orders"))

print("=== sample order 108 ===")
print(run("SELECT id, match_order_id, order_type, price, usdt_amount, cny_amount FROM escrow_orders WHERE id=108"))

ssh.close()
