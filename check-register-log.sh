#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project
docker compose exec -T php bash -c 'cat /var/www/html/storage/logs/laravel.log | tail -200'
