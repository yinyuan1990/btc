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
    safe = (out + "\n" + err).replace('\u2713', 'v')[-3000:]
    sys.stdout.buffer.write(f"{safe}\n".encode('utf-8', errors='replace'))
    return out

# 1. Get escrow_orders columns
run("""docker exec otc-php bash -c 'php -r "
\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\");
\\$cols=\\$pdo->query(\\\"SHOW COLUMNS FROM escrow_orders\\\")->fetchAll(PDO::FETCH_ASSOC);
foreach(\\$cols as \\$c){echo \\$c[\\\"Field\\\"].\\\" \\\";} echo PHP_EOL;
"' """, "Escrow order columns")

# 2. Get all orders
run("""docker exec otc-php bash -c 'php -r "
\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\");
\\$rows=\\$pdo->query(\\\"SELECT * FROM escrow_orders ORDER BY id\\\")->fetchAll(PDO::FETCH_ASSOC);
foreach(\\$rows as \\$r){
  echo \\$r[\\\"id\\\"].\\\" | \\\".\\$r[\\\"order_no\\\"].\\\" | type:\\\".\\$r[\\\"order_type\\\"].\\\" | st:\\\".\\$r[\\\"status\\\"].\\\" | \\\".\\$r[\\\"usdt_amount\\\"].\\\"U | m:\\\".\\$r[\\\"merchant_id\\\"].\\\" | src:\\\".\\$r[\\\"order_source\\\"].\\\" | fx:\\\".\\$r[\\\"forex_platform_id\\\"].PHP_EOL;
}
"' """, "All orders")

# 3. Check merchant_listings
run("""docker exec otc-php bash -c 'php -r "
\\$pdo=new PDO(\\\"mysql:host=mysql;dbname=blockchain\\\",\\\"root\\\",\\\"root\\\");
\\$rows=\\$pdo->query(\\\"SELECT * FROM merchant_listings ORDER BY id\\\")->fetchAll(PDO::FETCH_ASSOC);
foreach(\\$rows as \\$r){
  echo \\$r[\\\"id\\\"].\\\" | m:\\\".\\$r[\\\"merchant_id\\\"].\\\" | type:\\\".\\$r[\\\"type\\\"].\\\" | st:\\\".\\$r[\\\"status\\\"].\\\" | avail:\\\".\\$r[\\\"available_amount\\\"].PHP_EOL;
}
"' """, "Merchant listings")

# 4. Check web-frontend docker build is fresh
run("docker exec otc-web ls -la /usr/share/nginx/html/_next/static/chunks/ | tail -5", "Web build files")
run("docker inspect otc-web --format='{{.Created}}'", "Web container created time")

ssh.close()
sys.stdout.buffer.write(b"\nDone!\n")
