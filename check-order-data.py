import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"{sql}\""
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    return stdout.read().decode('utf-8', 'replace')

# Get a buy order (type=1) and a sell order (type=2)
print("=== BUY ORDER (type=1) - raw fields ===")
print(run("SELECT id,order_no,order_type,source,seller_name,seller_account,seller_bank,seller_qr_code,member_pay_info,pay_type FROM escrow_orders WHERE order_type=1 ORDER BY id DESC LIMIT 3"))

print("=== SELL ORDER (type=2) - raw fields ===")
print(run("SELECT id,order_no,order_type,source,seller_name,seller_account,seller_bank,seller_qr_code,member_pay_info,pay_type FROM escrow_orders WHERE order_type=2 ORDER BY id DESC LIMIT 3"))

ssh.close()
