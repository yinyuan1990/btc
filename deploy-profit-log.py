import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')
sftp = ssh.open_sftp()

LOCAL = r'd:\soft\end\ZNHyue'
REMOTE = '/www/otc/ZNHyue'

def run(cmd, timeout=30):
    print(f'>>> {cmd[:200]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    if out:
        print(out[-1500:].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        print(f'STDERR: {err[-500:].encode("ascii", errors="replace").decode()}')
    print()

php_files = [
    'blockchain-project/app/Models/Escrow/OrderProfitLog.php',
    'blockchain-project/app/Services/Escrow/EscrowOrderService.php',
    'blockchain-project/app/Http/Controllers/Api/Admin/OrderManageController.php',
    'blockchain-project/routes/admin_api.php',
]

print('=== Upload PHP files ===')
for f in php_files:
    sftp.put(os.path.join(LOCAL, f), f'{REMOTE}/{f}')
    print(f'  {f}')

print('\n=== Create order_profit_logs table ===')
create_sql = """CREATE TABLE IF NOT EXISTS order_profit_logs (
  id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id int(10) UNSIGNED NOT NULL COMMENT '订单ID',
  order_no varchar(50) NOT NULL COMMENT '订单号',
  order_type varchar(10) NOT NULL COMMENT 'BUY/SELL',
  total_profit decimal(20,6) NOT NULL DEFAULT 0 COMMENT '总利润(U)',
  merchant_id int(10) UNSIGNED DEFAULT NULL COMMENT '承兑商ID',
  merchant_user_id int(10) UNSIGNED DEFAULT NULL COMMENT '承兑商用户ID',
  merchant_rate decimal(5,2) DEFAULT NULL COMMENT '承兑商比例%',
  merchant_profit decimal(20,6) DEFAULT 0 COMMENT '承兑商利润',
  general_agent_id int(10) UNSIGNED DEFAULT NULL COMMENT '总代理承兑商ID',
  general_agent_user_id int(10) UNSIGNED DEFAULT NULL COMMENT '总代理用户ID',
  general_agent_rate decimal(5,2) DEFAULT NULL COMMENT '总代理比例%',
  general_agent_profit decimal(20,6) DEFAULT 0 COMMENT '总代理利润',
  general_agent_to varchar(100) DEFAULT NULL COMMENT '总代理利润去向',
  agent_id int(10) UNSIGNED DEFAULT NULL COMMENT '上级代理承兑商ID',
  agent_user_id int(10) UNSIGNED DEFAULT NULL COMMENT '上级代理用户ID',
  agent_rate decimal(5,2) DEFAULT NULL COMMENT '上级代理比例%',
  agent_profit decimal(20,6) DEFAULT 0 COMMENT '上级代理利润',
  agent_to varchar(100) DEFAULT NULL COMMENT '上级代理利润去向',
  platform_rate decimal(5,2) DEFAULT NULL COMMENT '平台比例%',
  platform_profit decimal(20,6) DEFAULT 0 COMMENT '平台利润',
  remark text DEFAULT NULL COMMENT '分配说明',
  created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_order_id (order_id),
  KEY idx_order_no (order_no),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单利润分配记录';"""

run(f'''docker exec otc-mysql mysql -uroot -proot blockchain -e "{create_sql}"''', timeout=15)

print('=== Clear cache ===')
run(f'cd {REMOTE} && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear')

print('\nDone! Backend updated, no frontend rebuild needed.')

sftp.close()
ssh.close()
