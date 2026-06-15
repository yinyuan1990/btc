import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

cmds = [
    "cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"ALTER TABLE escrow_orders ADD COLUMN payment_proof VARCHAR(500) NULL DEFAULT NULL COMMENT '付款凭证图片URL' AFTER pay_type;\" 2>&1",
    "cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -uroot -proot blockchain -e \"SHOW COLUMNS FROM escrow_orders LIKE 'payment_proof';\" 2>&1",
]

for cmd in cmds:
    print(f'>>> {cmd[:150]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out: print(out)
    if err: print(f'ERR: {err}')
    print()

ssh.close()
