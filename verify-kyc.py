import paramiko, json

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    print(f'CMD: {cmd[:80]}')
    if out:
        try: print(out[:2000])
        except: print(out[:2000].encode('ascii', errors='replace').decode())
    print()
    return out

# Login admin
result = run("docker exec otc-php php -r \"\$app=require '/var/www/html/bootstrap/app.php'; \$app->make('Illuminate\\\\Contracts\\\\Console\\\\Kernel')->bootstrap(); \$admin=\\\\App\\\\Models\\\\Admin::first(); echo json_encode(['id'=>\$admin->id,'name'=>\$admin->username]);\"")

# Test with a direct PHP call to bypass auth
run("""docker exec otc-php php -r "
\$app=require '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\\\\Contracts\\\\Console\\\\Kernel')->bootstrap();
\$data = DB::table('user_auth')
    ->join('users','user_auth.user_id','=','users.user_id')
    ->whereIn('user_auth.status',[1,2,3])
    ->select('user_auth.auth_id as id','user_auth.status','user_auth.real_name','users.phone','user_auth.reason as reject_reason','user_auth.updated_at')
    ->orderByDesc('user_auth.created_at')
    ->limit(10)
    ->get();
echo json_encode(\$data, JSON_UNESCAPED_UNICODE);
" """)

# Check admin login route
run("docker exec otc-php grep -r 'login' /var/www/html/routes/admin_api.php | head -5")

ssh.close()
