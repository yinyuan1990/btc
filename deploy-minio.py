#!/usr/bin/env python3
"""Deploy: Add MinIO object storage, migrate all uploads to MinIO"""
import paramiko
import os
import time

SERVER = '111.170.34.80'
USER = 'root'
PASSWORD = 'ojt574zk'
LOCAL_BASE = os.path.dirname(os.path.abspath(__file__))
REMOTE_BASE = '/www/otc/ZNHyue'


def exec_cmd(ssh, cmd, timeout=120):
    print(f'  $ {cmd[:120]}...' if len(cmd) > 120 else f'  $ {cmd}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode().strip()
    err = stderr.read().decode().strip()
    if out:
        for line in out.split('\n')[-5:]:
            print(f'    {line}')
    if err:
        for line in err.split('\n')[-5:]:
            print(f'    [err] {line}')
    return out, err


def run():
    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    print(f'Connecting to {SERVER}...')
    ssh.connect(SERVER, port=22, username=USER, password=PASSWORD)
    sftp = ssh.open_sftp()

    files = [
        'docker-compose.yml',
        '.env.docker',
        'blockchain-project/composer.json',
        'blockchain-project/config/filesystems.php',
        'blockchain-project/app/Http/Controllers/Api/Escrow/UploadController.php',
        'blockchain-project/app/Http/Controllers/Api/Admin/UploadController.php',
        'blockchain-project/app/Http/Controllers/Api/Escrow/ProofController.php',
    ]

    print('\n=== 1. Upload files ===')
    for rel in files:
        local = os.path.join(LOCAL_BASE, rel)
        remote = f'{REMOTE_BASE}/{rel}'
        print(f'  {rel}')
        sftp.put(local, remote)

    print('\n=== 2. Start MinIO container ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose up -d minio', timeout=120)

    print('\n  Waiting for MinIO to start...')
    time.sleep(5)

    print('\n=== 3. Create MinIO bucket "otc" ===')
    exec_cmd(ssh, f'''cd {REMOTE_BASE} && docker compose exec -T minio sh -c '
        # Install mc if not exists
        if [ ! -f /usr/bin/mc ]; then
            curl -sL https://dl.min.io/client/mc/release/linux-amd64/mc -o /usr/bin/mc && chmod +x /usr/bin/mc
        fi
        mc alias set local http://localhost:9000 otcadmin otcadmin123456
        mc mb local/otc --ignore-existing
        mc anonymous set download local/otc
    ' ''', timeout=60)

    print('\n=== 4. Rebuild PHP container (install flysystem-aws-s3-v3) ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose build php', timeout=600)

    print('\n=== 5. Restart PHP + clear cache ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose up -d php', timeout=60)
    time.sleep(3)
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear', timeout=30)
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear', timeout=30)

    print('\n=== 6. Test MinIO connectivity from PHP ===')
    test_cmd = '''docker compose exec -T php php -r "
        require '/var/www/html/vendor/autoload.php';
        echo 'flysystem-aws-s3-v3: ';
        echo class_exists('League\\\\Flysystem\\\\AwsS3v3\\\\AwsS3Adapter') ? 'OK' : 'MISSING';
        echo PHP_EOL;
    "'''
    exec_cmd(ssh, f'cd {REMOTE_BASE} && {test_cmd}', timeout=15)

    print('\n=== 7. Restart queue workers ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan queue:restart', timeout=15)

    sftp.close()
    ssh.close()
    print('\n=== All done! ===')
    print(f'MinIO Console: http://{SERVER}:9001  (otcadmin / otcadmin123456)')
    print(f'MinIO API:     http://{SERVER}:9000')
    print(f'Image URL:     http://{SERVER}:9000/otc/<path>')


if __name__ == '__main__':
    run()
