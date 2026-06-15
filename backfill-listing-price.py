import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

def run(sql):
    cmd = f"cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"{sql}\""
    return ssh.exec_command(cmd, timeout=30)[1].read().decode('utf-8', 'replace')

# Backfill: for existing forex orders, find the listing by merchant_id and set listing_price
print("Backfilling existing orders...")
print(run("""
UPDATE escrow_orders eo
JOIN (
    SELECT DISTINCT merchant_id, price
    FROM merchant_listings
) ml ON eo.merchant_id = ml.merchant_id
SET eo.listing_price = ml.price
WHERE eo.source = 'forex' AND eo.listing_price IS NULL
"""))

print("Verify backfill:")
print(run("SELECT id, order_no, price, listing_price, usdt_amount, cny_amount FROM escrow_orders WHERE source='forex' ORDER BY id DESC LIMIT 10"))

ssh.close()
print("Done!")
