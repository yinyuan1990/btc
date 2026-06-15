<?php
require '/var/www/html/vendor/autoload.php';

echo "=== Tron class methods ===" . PHP_EOL;
$rc = new ReflectionClass('IEXBase\TronAPI\Tron');
foreach ($rc->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
    echo $m->getName() . PHP_EOL;
}

echo PHP_EOL . "=== Check if contract method exists ===" . PHP_EOL;
echo "Has 'contract': " . ($rc->hasMethod('contract') ? 'YES' : 'NO') . PHP_EOL;
echo "Has 'getContract': " . ($rc->hasMethod('getContract') ? 'YES' : 'NO') . PHP_EOL;
echo "Has 'triggerSmartContract': " . ($rc->hasMethod('triggerSmartContract') ? 'YES' : 'NO') . PHP_EOL;
echo "Has 'triggerConstantContract': " . ($rc->hasMethod('triggerConstantContract') ? 'YES' : 'NO') . PHP_EOL;
echo "Has 'sendRawTransaction': " . ($rc->hasMethod('sendRawTransaction') ? 'YES' : 'NO') . PHP_EOL;

echo PHP_EOL . "=== iexbase/tron-api version ===" . PHP_EOL;
$composerLock = json_decode(file_get_contents('/var/www/html/composer.lock'), true);
foreach ($composerLock['packages'] as $pkg) {
    if (strpos($pkg['name'], 'tron') !== false) {
        echo $pkg['name'] . ' => ' . $pkg['version'] . PHP_EOL;
    }
}
