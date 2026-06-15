#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project
docker compose exec -T php bash -c 'truncate -s 0 /var/www/html/storage/logs/laravel.log'
echo "Log cleared"
