#!/usr/bin/env python3
"""Deploy: filter payment methods by pay_type - only show matching payment method"""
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

    backend_files = [
        'blockchain-project/app/Http/Controllers/Api/Escrow/OrderController.php',
    ]

    web_files = [
        'web-frontend/src/app/(main)/order/[id]/page.tsx',
    ]

    print('\n--- Upload backend files ---')
    for rel in backend_files:
        local = os.path.join(LOCAL_BASE, rel)
        remote = f'{REMOTE_BASE}/{rel}'
        print(f'  Upload: {rel}')
        sftp.put(local, remote)

    print('\n--- Upload web frontend files ---')
    for rel in web_files:
        local = os.path.join(LOCAL_BASE, rel)
        remote = f'{REMOTE_BASE}/{rel}'
        print(f'  Upload: {rel}')
        sftp.put(local, remote)

    print('\nClearing Laravel cache...')
    cmd = f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
    out = stdout.read().decode()
    err = stderr.read().decode()
    if out:
        print(f'  {out.strip()}')
    if err:
        for line in err.strip().split('\n')[-3:]:
            print(f'  {line}')
    print('  Done.')

    print('\nRebuilding web-frontend (docker compose build)...')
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

    sftp.close()
    ssh.close()
    print('\nAll done!')


if __name__ == '__main__':
    run()
