import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:5000])
    except:
        print(out[:5000].encode('ascii', errors='replace').decode())
    print()

# 1. Check if kyc_name_locked column exists in users table
run("docker exec otc-mysql mysql -u root -proot blockchain -N -e \"SHOW COLUMNS FROM users LIKE 'kyc_name_locked';\"")

# 2. Check users table structure for auth-related columns
run("docker exec otc-mysql mysql -u root -proot blockchain -N -e \"SHOW COLUMNS FROM users WHERE Field LIKE '%kyc%' OR Field LIKE '%auth%';\"")

# 3. Check user_auth table structure
run("docker exec otc-mysql mysql -u root -proot blockchain -N -e \"DESCRIBE user_auth;\"")

# 4. Get user_auth_level_primary constant
run("docker exec otc-php grep 'user_auth_level_primary\\|user_auth_level' /var/www/html/app/Models/User.php | head -5")

# 5. Test KYC submit directly with PHP - simulate for user 53 (no KYC yet)
run("""docker exec otc-php php -r "
\\\$app = require_once '/var/www/html/bootstrap/app.php';
\\\$kernel = \\\$app->make('Illuminate\\\\Contracts\\\\Console\\\\Kernel');
\\\$kernel->bootstrap();
try {
    \\\$user = App\\\\Models\\\\User::find(53);
    echo 'User: ' . \\\$user->phone . '\\n';
    echo 'user_auth_level: ' . \\\$user->user_auth_level . '\\n';
    
    \\\$params = ['real_name' => 'test', 'id_card' => '110101199001011234'];
    \\\$params['user_id'] = \\\$user->user_id;
    \\\$params['auth_level'] = 1;
    
    // Check if id_card already used
    \\\$find = App\\\\Models\\\\UserAuth::where('id_card', '110101199001011234')->first();
    if (\\\$find) {
        echo 'id_card already used by user_id=' . \\\$find->user_id . '\\n';
    } else {
        echo 'id_card available\\n';
    }
    
    // Try to create
    \\\$auth = App\\\\Models\\\\UserAuth::create(\\\$params);
    echo 'Created auth_id=' . \\\$auth->auth_id . '\\n';
    
    // Now try update kyc_name_locked
    \\\$user->update(['kyc_name_locked' => 1]);
    echo 'kyc_name_locked update OK\\n';
} catch (Exception \\\$e) {
    echo 'ERROR: ' . \\\$e->getMessage() . '\\n';
}
" 2>&1""")

ssh.close()
print('Done!')
