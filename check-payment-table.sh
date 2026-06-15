#!/bin/bash
cd /www/otc/ZNHyue
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
\$cols = \DB::select('DESCRIBE user_payments');
foreach (\$cols as \$c) echo \$c->Field . ' (' . \$c->Type . ')' . PHP_EOL;
"
