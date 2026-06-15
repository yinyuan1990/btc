#!/bin/bash
cd /www/otc/ZNHyue
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

\$service = app(App\Services\TronService::class);

// 通过反射调用 private 方法测试
\$ref = new ReflectionClass(\$service);

// 测试 hexToBase58
\$method = \$ref->getMethod('hexToBase58');
\$method->setAccessible(true);

// 已知: TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3 的hex = 41...
// 先测试 base58→hex
\$hexMethod = \$ref->getMethod('hexAddress');
\$hexMethod->setAccessible(true);

\$platformAddr = 'TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3';
\$usdtAddr = 'TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs';

\$hexPlatform = \$hexMethod->invoke(\$service, \$platformAddr);
\$hexUsdt = \$hexMethod->invoke(\$service, \$usdtAddr);

echo '=== base58 -> hex ===' . PHP_EOL;
echo \$platformAddr . ' -> ' . \$hexPlatform . PHP_EOL;
echo \$usdtAddr . ' -> ' . \$hexUsdt . PHP_EOL;

echo PHP_EOL . '=== hex -> base58 (验证往返) ===' . PHP_EOL;
\$backPlatform = \$method->invoke(\$service, \$hexPlatform);
\$backUsdt = \$method->invoke(\$service, \$hexUsdt);
echo \$hexPlatform . ' -> ' . \$backPlatform . ' (expect: ' . \$platformAddr . ') ' . (\$backPlatform === \$platformAddr ? 'OK' : 'FAIL') . PHP_EOL;
echo \$hexUsdt . ' -> ' . \$backUsdt . ' (expect: ' . \$usdtAddr . ') ' . (\$backUsdt === \$usdtAddr ? 'OK' : 'FAIL') . PHP_EOL;
"
