import paramiko, json

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"{sql}\""
    return ssh.exec_command(cmd, timeout=30)[1].read().decode('utf-8', 'replace')

# Check all latest orders
print("=== ALL LATEST ORDERS ===")
print(run("SELECT id, order_no, order_type, merchant_id, member_id, source, status, created_at FROM escrow_orders ORDER BY id DESC LIMIT 10"))

# Check latest listings
print("=== LATEST LISTINGS ===")
print(run("SELECT id, merchant_id, type, status, price, created_at FROM merchant_listings ORDER BY id DESC LIMIT 10"))

# Check match_order_id mapping
print("=== ORDER match_order_id ===")
print(run("SELECT id, order_no, order_type, match_order_id, merchant_id FROM escrow_orders ORDER BY id DESC LIMIT 10"))

# Check what the detail API actually returns - simulate by checking the order controller logic
# The detail endpoint uses its own isMerchant logic, separate from EscrowOrderResource
print("=== Verify merchant 12 user_id ===")
print(run("SELECT id, user_id FROM otc_merchants WHERE id=12"))

ssh.close()
