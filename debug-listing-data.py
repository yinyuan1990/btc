import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, label=""):
    if label:
        sys.stdout.buffer.write(f"\n=== {label} ===\n".encode('utf-8'))
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    safe = (out + "\n" + err).replace('\u2713', 'v')[-2000:]
    sys.stdout.buffer.write(f"{safe}\n".encode('utf-8', errors='replace'))
    return out

# 1. Check if listing page has 500 in compiled JS
run("docker exec otc-web sh -c \"grep -l '500' /usr/share/nginx/html/_next/static/chunks/*.js 2>/dev/null | head -3\"", "Check 500 in web JS")
run("docker exec otc-web sh -c \"grep -c '500-50000' /usr/share/nginx/html/_next/static/chunks/*.js 2>/dev/null | grep -v ':0$'\"", "Check 500-50000 pattern")

# 2. Check source file on server
run("grep -n '500' /www/otc/ZNHyue/web-frontend/src/app/\\(main\\)/merchant/listing/page.tsx | head -10", "Check source listing page")

# 3. DB: deposit_records
run("""docker exec otc-php bash -c 'php -r "
\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\");
\\$rows=\\$pdo->query(\\\"SELECT id,user_id,chain,tx_hash,amount,status,chain_verified,confirmed_at FROM deposit_records ORDER BY id\\\")->fetchAll(PDO::FETCH_ASSOC);
foreach(\\$rows as \\$r){echo \\$r[\\\"id\\\"].\\\" | u\\\".\\$r[\\\"user_id\\\"].\\\" | \\\".\\$r[\\\"amount\\\"].\\\" | \\\".\\$r[\\\"status\\\"].\\\" | tx:\\\".substr(\\$r[\\\"tx_hash\\\"]?:\\\"NULL\\\",0,16).\\\" | v:\\\".\\$r[\\\"chain_verified\\\"].PHP_EOL;}
"' """, "Deposit records")

# 4. DB: merchants
run("""docker exec otc-php bash -c 'php -r "
\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\");
\\$rows=\\$pdo->query(\\\"SELECT id,user_id,deposit_amount,wallet_address FROM otc_merchants ORDER BY id\\\")->fetchAll(PDO::FETCH_ASSOC);
foreach(\\$rows as \\$r){echo \\$r[\\\"id\\\"].\\\" | u\\\".\\$r[\\\"user_id\\\"].\\\" | dep:\\\".\\$r[\\\"deposit_amount\\\"].\\\" | \\\".\\$r[\\\"wallet_address\\\"].PHP_EOL;}
"' """, "Merchants")

# 5. DB: escrow_orders (all)
run("""docker exec otc-php bash -c 'php -r "
\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\");
\\$rows=\\$pdo->query(\\\"SELECT id,order_no,type,status,usdt_amount,cny_amount,source,forex_platform_id FROM escrow_orders ORDER BY id\\\")->fetchAll(PDO::FETCH_ASSOC);
foreach(\\$rows as \\$r){echo \\$r[\\\"id\\\"].\\\" | \\\".\\$r[\\\"order_no\\\"].\\\" | t\\\".\\$r[\\\"type\\\"].\\\" | s\\\".\\$r[\\\"status\\\"].\\\" | \\\".\\$r[\\\"usdt_amount\\\"].\\\"U | src:\\\".\\$r[\\\"source\\\"].\\\" | fx:\\\".\\$r[\\\"forex_platform_id\\\"].PHP_EOL;}
"' """, "Escrow orders")

# 6. DB: forex_platforms
run("""docker exec otc-php bash -c 'php -r "
\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\");
\\$rows=\\$pdo->query(\\\"SELECT id,name,pool_balance,total_deposited FROM forex_platforms ORDER BY id\\\")->fetchAll(PDO::FETCH_ASSOC);
foreach(\\$rows as \\$r){echo \\$r[\\\"id\\\"].\\\" | \\\".\\$r[\\\"name\\\"].\\\" | pool:\\\".\\$r[\\\"pool_balance\\\"].\\\" | total_dep:\\\".\\$r[\\\"total_deposited\\\"].PHP_EOL;}
"' """, "Forex platforms")

ssh.close()
sys.stdout.buffer.write(b"\nDone!\n")
