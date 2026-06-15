#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project
docker compose exec -T php bash -c "tail -100 /var/www/html/storage/logs/laravel.log | grep -A 20 -i 'register\|13838883888\|error\|exception'"
