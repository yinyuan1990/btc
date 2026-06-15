#!/bin/bash
cd /www/otc/ZNHyue

echo "=== Phase 1 Verification ==="

docker compose exec -T php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    $pong = Illuminate\Support\Facades\Redis::ping();
    echo "Redis: OK\n";
} catch (Exception $e) {
    echo "Redis: FAIL - " . $e->getMessage() . "\n";
}

echo "AppEnv: " . config("app.env") . "\n";
echo "Chain: " . config("blockchain.chain") . "\n";
echo "Escrow: " . config("blockchain.tron.escrow_address") . "\n";
echo "Platform: " . config("blockchain.tron.platform_address") . "\n";
echo "HasPK: " . (config("blockchain.tron.platform_private_key") ? "YES" : "NO") . "\n";

try {
    $svc = App\Services\Blockchain\BlockchainServiceFactory::create();
    echo "BlockchainSvc: " . get_class($svc) . "\n";
} catch (Exception $e) {
    echo "BlockchainSvc: ERROR - " . $e->getMessage() . "\n";
}

echo "iexbase: " . (class_exists("IEXBase\TronAPI\Tron") ? "V2" : "V1") . "\n";

try {
    $key = "escrow:test_lock:verify";
    $token = uniqid("test_", true);
    $acquired = Illuminate\Support\Facades\Redis::set($key, $token, "EX", 5, "NX");
    if ($acquired) {
        Illuminate\Support\Facades\Redis::del($key);
        echo "RedisLock: OK\n";
    } else {
        echo "RedisLock: FAIL\n";
    }
} catch (Exception $e) {
    echo "RedisLock: ERROR - " . $e->getMessage() . "\n";
}

try {
    $key = "escrow:test_eval";
    Illuminate\Support\Facades\Redis::set($key, "test123");
    $script = "if redis.call('"'"'get'"'"', KEYS[1]) == ARGV[1] then return redis.call('"'"'del'"'"', KEYS[1]) else return 0 end";
    $result = Illuminate\Support\Facades\Redis::eval($script, 1, $key, "test123");
    echo "RedisEval(Lua): OK\n";
} catch (Exception $e) {
    echo "RedisEval(Lua): ERROR - " . $e->getMessage() . "\n";
}
'

echo ""
echo "=== Done ==="
