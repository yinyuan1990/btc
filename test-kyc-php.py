import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    print(f'>>> {cmd[:150]}')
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

# Create a test PHP script inside the container
test_script = """<?php
require_once '/var/www/html/vendor/autoload.php';
$app = require_once '/var/www/html/bootstrap/app.php';
$kernel = $app->make(Illuminate\\Contracts\\Console\\Kernel::class);
$kernel->bootstrap();

use App\\Models\\User;
use App\\Models\\UserAuth;
use App\\Services\\UserService;

// Find a user without KYC (user_id=53 has user_auth_level=0)
$user = User::find(53);
if (!$user) {
    echo "User 53 not found\\n";
    exit;
}
echo "User: " . $user->phone . ", auth_level=" . $user->user_auth_level . "\\n";

// Check existing auth
$existing = UserAuth::where('user_id', 53)->first();
echo "Existing auth: " . ($existing ? "auth_id=" . $existing->auth_id . " status=" . $existing->status : "NONE") . "\\n";

// Test primaryAuth
$userService = new UserService();
try {
    $params = [
        'real_name' => 'Test User',
        'id_card' => '110101199001011234',
    ];
    echo "\\nCalling primaryAuth...\\n";
    $auth = $userService->primaryAuth($user, $params);
    echo "primaryAuth OK: auth_id=" . $auth->auth_id . " status=" . $auth->status . "\\n";
    
    // Test topAuth
    $topParams = [
        'id_card_front' => 'http://111.170.34.80:8000/storage/kyc/test.jpg',
        'id_card_back' => 'http://111.170.34.80:8000/storage/kyc/test.jpg',
        'id_card_hand' => '',
    ];
    echo "\\nCalling topAuth...\\n";
    $result = $userService->topAuth($user, $topParams);
    echo "topAuth OK: " . json_encode($result) . "\\n";
    
    // Verify final state
    $finalAuth = UserAuth::where('user_id', 53)->first();
    echo "\\nFinal auth: auth_id=" . $finalAuth->auth_id . " status=" . $finalAuth->status . " real_name=" . $finalAuth->real_name . "\\n";
    echo "id_card_front=" . $finalAuth->id_card_front . "\\n";
    echo "id_card_back=" . $finalAuth->id_card_back . "\\n";
    
    // CLEANUP: delete the test record so we can test again
    UserAuth::where('user_id', 53)->delete();
    $user->update(['user_auth_level' => 0, 'kyc_name_locked' => 0]);
    echo "\\nCleanup done (deleted test auth record)\\n";
    
} catch (Exception $e) {
    echo "ERROR: " . get_class($e) . " - " . $e->getMessage() . "\\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\\n";
    // Also cleanup
    UserAuth::where('user_id', 53)->where('id_card', '110101199001011234')->delete();
    $user->update(['user_auth_level' => 0, 'kyc_name_locked' => 0]);
}
"""

# Write the test script
sftp = ssh.open_sftp()
with sftp.file('/tmp/test_kyc.php', 'w') as f:
    f.write(test_script)
sftp.close()

# Run it
run("docker exec otc-php php /tmp/test_kyc.php 2>&1")

# Also check: what does the UploadController return and can frontend parse it?
print("=== Check UploadController response format ===")
run("""docker exec otc-php php -r "
require_once '/var/www/html/vendor/autoload.php';
\\$app = require_once '/var/www/html/bootstrap/app.php';
\\$kernel = \\$app->make(Illuminate\\\\Contracts\\\\Console\\\\Kernel::class);
\\$kernel->bootstrap();

// Simulate the response format from UploadController
\\$data = ['url' => 'http://111.170.34.80:8000/storage/kyc/test.jpg', 'path' => 'kyc/test.jpg'];
\\$resp = response()->json(['code' => 0, 'message' => 'success', 'data' => \\$data]);
echo \\$resp->getContent();
" 2>&1""")

ssh.close()
print('Done!')
