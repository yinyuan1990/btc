#!/usr/bin/env python3
"""Fix: create bucket + install flysystem with dependency resolution"""
import paramiko
import os
import time

SERVER = '111.170.34.80'
USER = 'root'
PASSWORD = 'ojt574zk'
REMOTE_BASE = '/www/otc/ZNHyue'


def exec_cmd(ssh, cmd, timeout=120):
    print(f'  $ {cmd[:150]}...' if len(cmd) > 150 else f'  $ {cmd}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode().strip()
    err = stderr.read().decode().strip()
    if out:
        for line in out.split('\n')[-10:]:
            print(f'    {line}')
    if err:
        for line in err.split('\n')[-8:]:
            print(f'    [err] {line}')
    return out, err


def run():
    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    print(f'Connecting to {SERVER}...')
    ssh.connect(SERVER, port=22, username=USER, password=PASSWORD)

    print('\n=== 1. Create MinIO bucket ===')
    exec_cmd(ssh,
        'docker run --rm --network znhyue_otc-network --entrypoint "" minio/mc:latest '
        '/bin/sh -c "'
        'mc alias set myminio http://minio:9000 otcadmin otcadmin123456 && '
        'mc mb myminio/otc --ignore-existing && '
        'mc anonymous set download myminio/otc'
        '"',
        timeout=60
    )

    print('\n=== 2. Install flysystem-aws-s3-v3 ===')
    exec_cmd(ssh,
        f'cd {REMOTE_BASE} && docker compose exec -T php '
        'composer require league/flysystem-aws-s3-v3:"^1.0" --with-all-dependencies --no-interaction -W',
        timeout=300
    )

    print('\n=== 3. Clear cache ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear', timeout=15)
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear', timeout=15)

    print('\n=== 4. Verify flysystem installed ===')
    exec_cmd(ssh,
        f'cd {REMOTE_BASE} && docker compose exec -T php php -r "'
        "require '/var/www/html/vendor/autoload.php';"
        "echo 'AwsS3Adapter: ';"
        r"echo class_exists('League\\Flysystem\\AwsS3v3\\AwsS3Adapter') ? 'OK' : 'MISSING';"
        'echo PHP_EOL;"',
        timeout=15
    )

    print('\n=== 5. Test MinIO upload from PHP ===')
    exec_cmd(ssh,
        f'cd {REMOTE_BASE} && docker compose exec -T php php -r "'
        "require '/var/www/html/vendor/autoload.php';"
        r"\$app = require_once '/var/www/html/bootstrap/app.php';"
        r"\$app->make('Illuminate\\Contracts\\Console\\Kernel')->bootstrap();"
        "try {"
        r"    \\Illuminate\\Support\\Facades\\Storage::disk('minio')->put('test/hello.txt', 'MinIO works!', 'public');"
        r"    \$url = \\Illuminate\\Support\\Facades\\Storage::disk('minio')->url('test/hello.txt');"
        r"    echo 'Upload OK: ' . \$url . PHP_EOL;"
        "} catch (Exception " + r"\$e" + ") {"
        r"    echo 'FAILED: ' . \$e->getMessage() . PHP_EOL;"
        '}"',
        timeout=30
    )

    print('\n=== 6. Restart queue ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan queue:restart', timeout=15)

    ssh.close()
    print(f'\n=== Done! ===')
    print(f'MinIO Console: http://{SERVER}:9101')
    print(f'Test file:     http://{SERVER}:9100/otc/test/hello.txt')


if __name__ == '__main__':
    run()
