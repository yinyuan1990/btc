import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, label=""):
    if label:
        sys.stdout.buffer.write(f"\n=== {label} ===\n".encode('utf-8'))
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=60)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    safe = (out + "\n" + err).replace('\u2713', 'v')[-2000:]
    sys.stdout.buffer.write(f"{safe}\n".encode('utf-8', errors='replace'))
    return out

# Write PHP script to a file first, then execute
script = '''<?php
$pdo = new PDO("mysql:host=mysql;dbname=blockchain","root","root");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->beginTransaction();

try {
    // 1. 撤销无哈希的保证金充值记录
    $s1 = $pdo->prepare("UPDATE deposit_records SET status=? WHERE id=? AND status=?");
    $s1->execute(["failed", 1, "confirmed"]);
    echo "deposit #1 -> failed: " . $s1->rowCount() . "\\n";

    $s1->execute(["failed", 2, "confirmed"]);
    echo "deposit #2 -> failed: " . $s1->rowCount() . "\\n";

    // 2. 扣减对应承兑商的保证金
    $s2 = $pdo->prepare("UPDATE otc_merchants SET deposit_amount = GREATEST(deposit_amount - ?, 0) WHERE id=?");
    $s2->execute([10000.01, 8]);
    echo "merchant #8 adjusted: " . $s2->rowCount() . "\\n";

    $s2->execute([10000.0, 9]);
    echo "merchant #9 adjusted: " . $s2->rowCount() . "\\n";

    // 查看结果
    $r = $pdo->query("SELECT id, deposit_amount FROM otc_merchants WHERE id IN (7,8,9)");
    foreach($r as $row) echo "  merchant #{$row['id']}: deposit={$row['deposit_amount']}\\n";

    // 3. 取消所有外汇平台 待处理/锁定 订单
    $s3 = $pdo->prepare("UPDATE escrow_orders SET status=4, cancelled_at=NOW() WHERE forex_platform_id=1 AND status IN (1,2)");
    $s3->execute();
    echo "forex pending/locked cancelled: " . $s3->rowCount() . "\\n";

    // 4. 清零外汇平台池余额
    $pdo->exec("UPDATE forex_platforms SET pool_balance=0 WHERE id=1");
    echo "forex pool_balance -> 0\\n";

    // 5. 最终状态
    echo "\\n--- Final ---\\n";
    $deps = $pdo->query("SELECT id,user_id,amount,status FROM deposit_records");
    foreach($deps as $d) echo "deposit #{$d['id']}: u{$d['user_id']} {$d['amount']} {$d['status']}\\n";

    $fx = $pdo->query("SELECT status, COUNT(*) as c, ROUND(SUM(usdt_amount),2) as t FROM escrow_orders WHERE forex_platform_id=1 GROUP BY status");
    foreach($fx as $f) echo "forex orders st={$f['status']}: {$f['c']} orders, {$f['t']}U\\n";

    $fp = $pdo->query("SELECT pool_balance, total_deposited FROM forex_platforms WHERE id=1")->fetch();
    echo "forex pool: {$fp['pool_balance']}, total_dep: {$fp['total_deposited']}\\n";

    $pdo->commit();
    echo "\\n=== COMMITTED ===\\n";
} catch (Exception $e) {
    $pdo->rollBack();
    echo "ROLLBACK: " . $e->getMessage() . "\\n";
}
'''

# Upload the script via sftp then execute
sftp = ssh.open_sftp()
with sftp.open('/tmp/clean_data.php', 'w') as f:
    f.write(script)
sftp.close()

run("docker cp /tmp/clean_data.php otc-php:/tmp/clean_data.php && docker exec otc-php php /tmp/clean_data.php", "Clean data")
run("docker exec otc-php php artisan cache:clear", "Clear cache")

ssh.close()
sys.stdout.buffer.write(b"\nDone!\n")
