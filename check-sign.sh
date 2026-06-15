#!/bin/bash
docker exec otc-php grep -n "function signTransaction" /var/www/html/vendor/iexbase/tron-api/src/Tron.php
echo "---"
docker exec otc-php sed -n '/function signTransaction/,/^    }/p' /var/www/html/vendor/iexbase/tron-api/src/Tron.php
