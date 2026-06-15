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
    for line in result.split('\n')[-60:]:
        try:
            print(line.encode('ascii', errors='replace').decode())
        except:
            print('[line]')
    print()
    return out

print('=== 1. Order 97 from DB ===')
run('''docker exec otc-php sh -c 'php /var/www/html/artisan tinker <<TINKER
\\$o = App\\Models\\Escrow\\EscrowOrder::find(97);
echo "status: " . \\$o->status . "\\n";
echo "member_id: " . \\$o->member_id . "\\n";
echo "merchant_id: " . \\$o->merchant_id . "\\n";
echo "order_type: " . \\$o->order_type . "\\n";
\\$m = \\$o->merchant;
echo "merchant_user_id: " . (\\$m ? \\$m->user_id : "null") . "\\n";
TINKER' 2>/dev/null''')

print('=== 2. User 47 merchant ===')
run('''docker exec otc-php sh -c 'php /var/www/html/artisan tinker <<TINKER
\\$m = App\\Models\\Escrow\\OtcMerchant::where("user_id", 47)->first();
echo "merchant_id: " . (\\$m ? \\$m->id : "null") . "\\n";
echo "merchant_user_id: " . (\\$m ? \\$m->user_id : "null") . "\\n";
TINKER' 2>/dev/null''')

print('=== 3. Controller release method ===')
run('docker exec otc-php cat /var/www/html/app/Http/Controllers/Api/Escrow/OrderController.php | grep -n "release\\|function " | head -20')

print('=== 4. Full routes for this controller ===')
run('docker exec otc-php php /var/www/html/artisan route:list 2>/dev/null | grep "Escrow"')

print('=== 5. api.php escrow routes ===')
run('docker exec otc-php grep -n -A 3 "release\\|escrow\\|order" /var/www/html/routes/api.php | head -40')

ssh.close()
print('Done')
