#!/usr/bin/env python3
"""Fix MinIO deployment: port conflict + install flysystem-aws-s3-v3"""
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
        for line in out.split('\n')[-8:]:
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

    print('\n=== 1. Upload fixed configs ===')
    for rel in ['docker-compose.yml', '.env.docker']:
        local = os.path.join(LOCAL_BASE, rel)
        remote = f'{REMOTE_BASE}/{rel}'
        print(f'  {rel}')
        sftp.put(local, remote)

    print('\n=== 2. Stop old minio, restart with new port ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose stop minio 2>/dev/null; docker compose rm -f minio 2>/dev/null', timeout=30)
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose up -d minio', timeout=120)

    print('\n  Waiting for MinIO...')
    time.sleep(8)

    print('\n=== 3. Check MinIO is running ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose ps minio', timeout=10)

    print('\n=== 4. Create bucket with mc (from host) ===')
    exec_cmd(ssh, f'''
        docker run --rm --network znhyue_otc-network minio/mc:latest sh -c "
            mc alias set myminio http://minio:9000 otcadmin otcadmin123456 &&
            mc mb myminio/otc --ignore-existing &&
            mc anonymous set download myminio/otc
        "
    ''', timeout=60)

    print('\n=== 5. Install flysystem-aws-s3-v3 inside PHP container ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php composer require league/flysystem-aws-s3-v3 "^1.0" --no-interaction', timeout=300)

    print('\n=== 6. Clear config + test ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear', timeout=15)
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear', timeout=15)

    test_cmd = '''docker compose exec -T php php -r "
        require '/var/www/html/vendor/autoload.php';
        echo 'flysystem-aws-s3-v3: ';
        echo class_exists('League\\\\Flysystem\\\\AwsS3v3\\\\AwsS3Adapter') ? 'OK' : 'MISSING';
        echo PHP_EOL;
    "'''
    exec_cmd(ssh, f'cd {REMOTE_BASE} && {test_cmd}', timeout=15)

    print('\n=== 7. Test upload to MinIO from PHP ===')
    upload_test = r'''docker compose exec -T php php artisan tinker --execute="
        try {
            \Storage::disk('minio')->put('test/hello.txt', 'MinIO works!', 'public');
            \$url = \Storage::disk('minio')->url('test/hello.txt');
            echo 'Upload OK: ' . \$url . PHP_EOL;
        } catch (\Exception \$e) {
            echo 'Upload FAILED: ' . \$e->getMessage() . PHP_EOL;
        }
    "'''
    exec_cmd(ssh, f'cd {REMOTE_BASE} && {upload_test}', timeout=30)

    print('\n=== 8. Restart queue workers ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan queue:restart', timeout=15)

    sftp.close()
    ssh.close()
    print(f'\n=== All done! ===')
    print(f'MinIO Console: http://{SERVER}:9101  (otcadmin / otcadmin123456)')
    print(f'MinIO API:     http://{SERVER}:9100')
    print(f'Image URL:     http://{SERVER}:9100/otc/<path>')


if __name__ == '__main__':
    run()
