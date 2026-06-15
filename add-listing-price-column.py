import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"{sql}\""
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', 'replace')
    err = stderr.read().decode('utf-8', 'replace')
    return out + err

print("Adding columns...")
print(run("ALTER TABLE escrow_orders ADD COLUMN match_listing_id BIGINT UNSIGNED NULL AFTER merchant_id"))
print(run("ALTER TABLE escrow_orders ADD COLUMN listing_price DECIMAL(18,4) NULL AFTER price"))

print("Verifying...")
print(run("DESCRIBE escrow_orders match_listing_id"))
print(run("DESCRIBE escrow_orders listing_price"))

ssh.close()
print("Done!")
