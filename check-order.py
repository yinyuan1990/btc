import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

DB = 'blockchain'

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot {DB} -e \"{sql}\""
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    return stdout.read().decode('utf-8', 'replace')

# Merchant info
print("=== MERCHANT 12 ===")
print(run("SELECT id,user_id,real_name,deposit_amount,general_agent_id,status FROM otc_merchants WHERE id=12"))

# General agent info (merchant 8)
print("=== GENERAL AGENT (MERCHANT 8) ===")
print(run("SELECT id,user_id,real_name,deposit_amount,general_agent_id,status FROM otc_merchants WHERE id=8"))

# User 54 (merchant 12's user) and user 47 (merchant 8's user)
print("=== USERS ===")
print(run("SELECT user_id,username,phone FROM users WHERE user_id IN (47,54)"))

# Member assets for relevant users
print("=== MEMBER ASSETS ===")
print(run("SELECT * FROM member_assets WHERE user_id IN (47,54)"))

# Merchant deposit balances
print("=== MERCHANT DEPOSITS ===")
print(run("SELECT id,user_id,deposit_amount FROM otc_merchants WHERE id IN (8,12)"))

# Check forex order details
print("=== FOREX ORDER ===")
print(run("SELECT * FROM escrow_orders WHERE id=102"))

# Asset logs for user 47, 54 around that time
print("=== ASSET LOGS user 47 ===")
print(run("SELECT * FROM asset_logs WHERE user_id=47 AND created_at >= '2026-04-22 16:16:00' AND created_at <= '2026-04-22 16:17:00'"))

print("=== ASSET LOGS user 54 ===")
print(run("SELECT * FROM asset_logs WHERE user_id=54 AND created_at >= '2026-04-22 16:16:00' AND created_at <= '2026-04-22 16:17:00'"))

# Check what profit share config looks like
print("=== PROFIT SHARE CONFIG ===")
print(run("SELECT * FROM profit_share_configs"))

# Merchant rate config for merchant 12
print("=== MERCHANT RATE CONFIG ===")
print(run("SELECT * FROM merchant_rate_configs WHERE merchant_id IN (8,12)"))

ssh.close()
