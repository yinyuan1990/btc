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

test_php = r'''<?php
require_once '/var/www/html/vendor/autoload.php';
$app = require_once '/var/www/html/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Models\UserAuth;
use App\Services\UserService;

$user = User::find(53);
if (!$user) { echo "User 53 not found\n"; exit; }
echo "User: " . $user->phone . ", auth_level=" . $user->user_auth_level . "\n";

$existing = UserAuth::where('user_id', 53)->first();
echo "Existing auth: " . ($existing ? "auth_id=" . $existing->auth_id . " status=" . $existing->status : "NONE") . "\n";

$userService = new UserService();
try {
    $params = ['real_name' => 'TestUser', 'id_card' => '110101199001011234'];
    echo "\nCalling primaryAuth...\n";
    $auth = $userService->primaryAuth($user, $params);
    echo "primaryAuth OK: auth_id=" . $auth->auth_id . " status=" . $auth->status . "\n";
    
    $topParams = ['id_card_front' => 'http://111.170.34.80:8000/storage/kyc/test.jpg', 'id_card_back' => 'http://111.170.34.80:8000/storage/kyc/test.jpg', 'id_card_hand' => ''];
    echo "\nCalling topAuth...\n";
    $result = $userService->topAuth($user, $topParams);
    echo "topAuth OK: " . json_encode($result) . "\n";
    
    $finalAuth = UserAuth::where('user_id', 53)->first();
    echo "\nFinal: auth_id=" . $finalAuth->auth_id . " status=" . $finalAuth->status . " front=" . $finalAuth->id_card_front . "\n";
    
    // Cleanup
    UserAuth::where('user_id', 53)->delete();
    $user->update(['user_auth_level' => 0, 'kyc_name_locked' => 0]);
    echo "Cleanup done\n";
} catch (Exception $e) {
    echo "ERROR: " . get_class($e) . " - " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    UserAuth::where('user_id', 53)->where('id_card', '110101199001011234')->delete();
    $user->update(['user_auth_level' => 0, 'kyc_name_locked' => 0]);
}
'''

# Write the script to host first, then copy to container
sftp = ssh.open_sftp()
with sftp.file('/tmp/test_kyc.php', 'w') as f:
    f.write(test_php)
sftp.close()

# Copy to container
run("docker cp /tmp/test_kyc.php otc-php:/var/www/html/test_kyc.php")

# Run inside container
run("docker exec otc-php php /var/www/html/test_kyc.php 2>&1")

# Cleanup
run("docker exec otc-php rm /var/www/html/test_kyc.php")

ssh.close()
print('Done!')
