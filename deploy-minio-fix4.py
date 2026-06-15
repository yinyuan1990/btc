#!/usr/bin/env python3
"""Install flysystem-aws-s3-v3 manually by downloading and extracting"""
import paramiko
import os

SERVER = '111.170.34.80'
USER = 'root'
PASSWORD = 'ojt574zk'
REMOTE_BASE = '/www/otc/ZNHyue'


def exec_cmd(ssh, cmd, timeout=300):
    print(f'  $ {cmd[:180]}...' if len(cmd) > 180 else f'  $ {cmd}')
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

    print('\n=== 1. Install directly inside PHP container via require with --no-scripts ===')
    # Use composer install with explicit ignoring of locked platform reqs
    exec_cmd(ssh,
        f'cd {REMOTE_BASE} && docker compose exec -T php '
        'composer require "league/flysystem-aws-s3-v3:^1.0" '
        '--no-interaction --no-scripts --ignore-platform-reqs',
        timeout=300
    )

    print('\n=== 2. Dump autoload ===')
    exec_cmd(ssh,
        f'cd {REMOTE_BASE} && docker compose exec -T php composer dump-autoload --optimize',
        timeout=60
    )

    print('\n=== 3. Verify ===')
    exec_cmd(ssh,
        f'cd {REMOTE_BASE} && docker compose exec -T php php -r "'
        "require '/var/www/html/vendor/autoload.php';"
        "echo 'AwsS3Adapter: ';"
        r"echo class_exists('League\\Flysystem\\AwsS3v3\\AwsS3Adapter') ? 'OK' : 'MISSING';"
        'echo PHP_EOL;"',
        timeout=15
    )

    print('\n=== 4. Clear config cache ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear', timeout=15)
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear', timeout=15)

    print('\n=== 5. Test MinIO upload ===')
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

    print('\n=== 6. Restart services ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan queue:restart', timeout=15)
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose restart nginx', timeout=30)

    ssh.close()
    print(f'\nDone! Test: http://{SERVER}:9100/otc/test/hello.txt')


if __name__ == '__main__':
    run()
