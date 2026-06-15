import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    print(f'>>> {cmd[:180]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:6000])
    except:
        print(out[:6000].encode('ascii', errors='replace').decode())
    if err: print(f'STDERR: {err[:2000]}')
    print()
    return out

# Check ALL existing id_card values
run("docker exec otc-mysql mysql -u root -proot blockchain -N -e \"SELECT auth_id, user_id, status, id_card, real_name FROM user_auth;\"")

# Create test with unique ID card
test_php = r'''<?php
require_once '/var/www/html/vendor/autoload.php';
$app = require_once '/var/www/html/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Models\UserAuth;
use App\Services\UserService;

$user = User::find(53);
echo "User: " . $user->phone . ", auth_level=" . $user->user_auth_level . "\n";

$existing = UserAuth::where('user_id', 53)->first();
echo "Existing auth for user 53: " . ($existing ? "YES" : "NONE") . "\n";

$userService = new UserService();
try {
    $params = ['real_name' => 'TestKyc', 'id_card' => '320102199905055555'];
    echo "\nStep 1: primaryAuth...\n";
    $auth = $userService->primaryAuth($user, $params);
    echo "OK: auth_id=" . $auth->auth_id . " status=" . $auth->status . "\n";
    
    echo "\nStep 2: topAuth...\n";
    $topParams = ['id_card_front' => 'http://111.170.34.80:8000/storage/kyc/test.jpg', 'id_card_back' => 'http://111.170.34.80:8000/storage/kyc/test.jpg', 'id_card_hand' => ''];
    $result = $userService->topAuth($user, $topParams);
    echo "OK: result=" . json_encode($result) . "\n";
    
    $final = UserAuth::where('user_id', 53)->first();
    echo "\nFinal state: status=" . $final->status . " front=" . $final->id_card_front . "\n";
    echo "SUCCESS - KYC submit flow works!\n";
    
    // Cleanup
    UserAuth::where('user_id', 53)->delete();
    $user->update(['user_auth_level' => 0, 'kyc_name_locked' => 0]);
    echo "Cleaned up test data\n";
    
} catch (\Throwable $e) {
    echo "ERROR: " . get_class($e) . "\n";
    echo "Message: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo "Trace:\n" . substr($e->getTraceAsString(), 0, 2000) . "\n";
    UserAuth::where('user_id', 53)->where('id_card', '320102199905055555')->delete();
    $user->update(['user_auth_level' => 0, 'kyc_name_locked' => 0]);
}
'''

sftp = ssh.open_sftp()
with sftp.file('/tmp/test_kyc3.php', 'w') as f:
    f.write(test_php)
sftp.close()

run("docker cp /tmp/test_kyc3.php otc-php:/var/www/html/test_kyc3.php")
run("docker exec otc-php php /var/www/html/test_kyc3.php 2>&1")
run("docker exec otc-php rm /var/www/html/test_kyc3.php")

ssh.close()
print('Done!')
