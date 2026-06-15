import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"{sql}\""
    return ssh.exec_command(cmd, timeout=30)[1].read().decode('utf-8', 'replace')

# Verify merchant 12 user_id mapping
print("=== Merchant 12 info ===")
print(run("SELECT id, user_id, real_name FROM otc_merchants WHERE id=12"))

# Verify user 54 (13535553555)
print("=== User 54 info ===")
print(run("SELECT id, username FROM users WHERE id=54"))

# Check the order_type values
print("=== Recent orders for merchant 12 ===")
print(run("SELECT id, order_no, order_type, source, status, CASE WHEN order_type=1 THEN 'customer_buys' ELSE 'customer_sells' END AS meaning FROM escrow_orders WHERE merchant_id=12 ORDER BY id DESC LIMIT 5"))

# Check MerchantListing type constants
print("=== Merchant 12 listing ===")
print(run("SELECT id, type, CASE WHEN type=1 THEN 'merchant_buys' ELSE 'merchant_sells' END AS meaning, price FROM merchant_listings WHERE merchant_id=12"))

ssh.close()
