#!/bin/bash
cd /www/otc/ZNHyue

# 临时开debug看真实错误
cd /www/otc/ZNHyue/blockchain-project

# 查看当前env中APP_DEBUG
grep APP_DEBUG .env 2>/dev/null || echo "no .env APP_DEBUG"

# 直接用php artisan tinker测试Controller能不能实例化
echo "=== Test Controller instantiation ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
try {
    \$bc = \App\Services\Blockchain\BlockchainServiceFactory::create();
    echo 'BlockchainFactory OK' . PHP_EOL;
    \$result = \$bc->getContractBalance();
    echo 'getContractBalance: ' . \$result . PHP_EOL;
} catch (\Exception \$e) {
    echo 'ERROR: ' . \$e->getMessage() . PHP_EOL;
    echo 'FILE: ' . \$e->getFile() . ':' . \$e->getLine() . PHP_EOL;
    echo 'TRACE: ' . substr(\$e->getTraceAsString(), 0, 500) . PHP_EOL;
}
" 2>&1

echo ""
echo "=== hy.txt ==="
cat /www/otc/ZNHyue/hy.txt 2>/dev/null || echo "(empty)"
