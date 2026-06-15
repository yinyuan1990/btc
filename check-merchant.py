import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"{sql}\""
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    return stdout.read().decode('utf-8', 'replace')

print("=== OTC_MERCHANTS COLUMNS ===")
print(run("DESCRIBE otc_merchants"))

print("=== MERCHANT for user 54 ===")
print(run("SELECT * FROM otc_merchants WHERE user_id=54"))

print("=== MERCHANT ORDER SWITCH ===")
print(run("SELECT * FROM merchant_order_switch_logs WHERE merchant_id IN (SELECT id FROM otc_merchants WHERE user_id=54) ORDER BY id DESC LIMIT 5"))

ssh.close()
