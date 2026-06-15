#!/usr/bin/env python3
import paramiko, sys, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', 22, 'root', 'ojt574zk')

sftp = ssh.open_sftp()

# Backend: MerchantPaymentMethodController now reads from user_payments
sftp.put(
    r'd:\soft\end\ZNHyue\blockchain-project\app\Http\Controllers\Api\Escrow\MerchantPaymentMethodController.php',
    '/www/otc/ZNHyue/blockchain-project/app/Http/Controllers/Api/Escrow/MerchantPaymentMethodController.php'
)
print('Uploaded MerchantPaymentMethodController.php')

# Web-frontend: merchant center link back to /asset/payment-methods
sftp.put(
    r'd:\soft\end\ZNHyue\web-frontend\src\app\(main)\merchant\page.tsx',
    '/www/otc/ZNHyue/web-frontend/src/app/(main)/merchant/page.tsx'
)
print('Uploaded merchant/page.tsx')
sftp.close()

# Clear cache
cmd = 'cd /www/otc/ZNHyue && docker compose exec -T php php artisan config:clear 2>&1'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
print(stdout.read().decode('utf-8', errors='replace'))

# Rebuild web-frontend
print('Rebuilding web-frontend...')
cmd2 = 'cd /www/otc/ZNHyue && docker compose build web-frontend 2>&1 && docker compose up -d web-frontend 2>&1'
stdin2, stdout2, stderr2 = ssh.exec_command(cmd2, timeout=600)
raw = stdout2.read().decode('utf-8', errors='replace')
tail = raw[-600:] if len(raw) > 600 else raw
sys.stdout.buffer.write(tail.encode('utf-8', errors='replace'))

ssh.close()
print('\nDone!')
