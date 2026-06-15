import paramiko
ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:150]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    result = out or err or '[no output]'
    for line in result.split('\n')[-40:]:
        try:
            print(line.encode('ascii', errors='replace').decode())
        except:
            print('[line]')
    print()
    return out

print('=== 1. Release route ===')
run('docker exec otc-php php /var/www/html/artisan route:list 2>/dev/null | grep release')

print('=== 2. Order 97 details ===')
run("""docker exec otc-php php /var/www/html/artisan tinker --execute="\\$o = App\\Models\\Escrow\\EscrowOrder::find(97); echo json_encode(['status'=>\\$o->status,'member_id'=>\\$o->member_id,'merchant_id'=>\\$o->merchant_id,'order_type'=>\\$o->order_type,'merchant_user_id'=>optional(\\$o->merchant)->user_id]);" """)

print('=== 3. Release method in controller ===')
run('docker exec otc-php grep -n -A 50 "function release" /var/www/html/app/Http/Controllers/Api/EscrowOrderController.php')

print('=== 4. User 47 merchant check ===')
run("""docker exec otc-php php /var/www/html/artisan tinker --execute="\\$m = App\\Models\\Escrow\\OtcMerchant::where('user_id',47)->first(); echo json_encode(['id'=>\\$m->id ?? null, 'user_id'=>\\$m->user_id ?? null, 'status'=>\\$m->status ?? null]);" """)

ssh.close()
print('Done')
