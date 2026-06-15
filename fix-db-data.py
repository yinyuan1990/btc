import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

REMOTE = "/www/otc/ZNHyue/blockchain-project"

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if err:
        lines = [l for l in err.split('\n') if 'level=warning' not in l and 'insecure' not in l]
        if lines:
            print("STDERR:", '\n'.join(lines))
    return out

# 1. Show before
print("=== BEFORE conversion ===")
sql = "SELECT id, price, min_amount, max_amount, available_amount FROM merchant_listings"
result = run(f'cd {REMOTE} && docker compose exec -T mysql mysql -u root -proot blockchain -e "{sql}" 2>&1')
print(result)

# 2. Convert: divide min_amount and max_amount by price
print("\n=== Converting min_amount/max_amount from CNY to USDT ===")
sql_convert = "UPDATE merchant_listings SET min_amount = ROUND(min_amount / price, 2), max_amount = ROUND(max_amount / price, 2) WHERE price > 0"
result = run(f'cd {REMOTE} && docker compose exec -T mysql mysql -u root -proot blockchain -e "{sql_convert}" 2>&1')
print(result if result else "OK")

# 3. Show after
print("\n=== AFTER conversion ===")
result = run(f'cd {REMOTE} && docker compose exec -T mysql mysql -u root -proot blockchain -e "SELECT id, price, min_amount, max_amount, available_amount FROM merchant_listings" 2>&1')
print(result)

# 4. Check and update order config
print("\n=== Current order config ===")
result = run(f"""cd {REMOTE} && docker compose exec -T mysql mysql -u root -proot blockchain -e "SELECT * FROM system_configs WHERE `key` = 'order'" 2>&1""")
print(result)

# 5. Clear cache
print("\n=== Clear cache ===")
result = run(f'cd {REMOTE} && docker compose exec -T php php artisan cache:clear 2>&1')
print(result)

ssh.close()
print("\nDone!")
