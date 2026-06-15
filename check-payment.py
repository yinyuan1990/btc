import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"{sql}\""
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    return stdout.read().decode('utf-8', 'replace')

# Check merchant 12 (user 54) payment info
print("=== user_payments for user 54 ===")
print(run("SELECT * FROM user_payments WHERE user_id=54"))

print("=== user_payment_methods for user 54 ===")
print(run("SELECT * FROM user_payment_methods WHERE user_id=54"))

# Also check how order matching works - where seller info comes from
print("=== SELL order 103 raw ===")
print(run("SELECT id,order_no,order_type,seller_name,seller_account,seller_bank,merchant_id FROM escrow_orders WHERE id=103"))

# Check BUY order - what merchant payment info should be used
print("=== user_payments for user 47 ===")
print(run("SELECT * FROM user_payments WHERE user_id=47"))

ssh.close()
