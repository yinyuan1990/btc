#!/usr/bin/env python3
"""Deploy: rename 单价->汇率, 外汇平台->商户, fix order number visibility"""
import paramiko
import os

SERVER = '111.170.34.80'
USER = 'root'
PASSWORD = 'ojt574zk'
LOCAL_BASE = os.path.dirname(os.path.abspath(__file__))
REMOTE_BASE = '/www/otc/ZNHyue'


def run():
    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    print(f'Connecting to {SERVER}...')
    ssh.connect(SERVER, port=22, username=USER, password=PASSWORD)
    sftp = ssh.open_sftp()

    files = [
        'web-frontend/src/app/(main)/merchant/orders/page.tsx',
        'web-frontend/src/app/(main)/order/[id]/page.tsx',
        'blockchain-project/app/Http/Controllers/Api/Escrow/OrderController.php',
    ]

    for rel in files:
        local = os.path.join(LOCAL_BASE, rel)
        remote = f'{REMOTE_BASE}/{rel}'
        print(f'Upload: {rel}')
        sftp.put(local, remote)

    print('\nRebuilding web-frontend...')
    cmd = f'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend'
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
    out = stdout.read().decode()
    err = stderr.read().decode()
    if out:
        print(f'  {out.strip()[-500:]}')
    if err:
        for line in err.strip().split('\n')[-5:]:
            print(f'  {line}')
    print('  Done.')

    print('\nClearing PHP cache...')
    cmd2 = f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear && docker compose exec -T php php artisan route:clear'
    stdin, stdout, stderr = ssh.exec_command(cmd2, timeout=60)
    out = stdout.read().decode()
    err = stderr.read().decode()
    if out:
        print(f'  {out.strip()}')
    if err:
        for line in err.strip().split('\n')[-3:]:
            print(f'  {line}')
    print('  Done.')

    sftp.close()
    ssh.close()
    print('\nAll done!')


if __name__ == '__main__':
    run()
