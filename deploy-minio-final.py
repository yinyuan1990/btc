#!/usr/bin/env python3
"""Final: fix MINIO_URL for external access, reload env, verify"""
import paramiko
import os

SERVER = '111.170.34.80'
USER = 'root'
PASSWORD = 'ojt574zk'
LOCAL_BASE = os.path.dirname(os.path.abspath(__file__))
REMOTE_BASE = '/www/otc/ZNHyue'


def exec_cmd(ssh, cmd, timeout=120):
    print(f'  $ {cmd[:150]}...' if len(cmd) > 150 else f'  $ {cmd}')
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

    print('\n=== 1. Upload .env.docker ===')
    sftp.put(os.path.join(LOCAL_BASE, '.env.docker'), f'{REMOTE_BASE}/.env.docker')
    print('  Done')

    print('\n=== 2. Restart PHP to pick up new env ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose restart php', timeout=60)

    print('\n=== 3. Clear config cache ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear', timeout=15)
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan cache:clear', timeout=15)

    print('\n=== 4. Test upload with correct URL ===')
    exec_cmd(ssh,
        f'cd {REMOTE_BASE} && docker compose exec -T php php -r "'
        "require '/var/www/html/vendor/autoload.php';"
        r"\$app = require_once '/var/www/html/bootstrap/app.php';"
        r"\$app->make('Illuminate\\Contracts\\Console\\Kernel')->bootstrap();"
        "try {"
        r"    \\Illuminate\\Support\\Facades\\Storage::disk('minio')->put('test/verify.txt', 'URL test', 'public');"
        r"    \$url = \\Illuminate\\Support\\Facades\\Storage::disk('minio')->url('test/verify.txt');"
        r"    echo 'URL: ' . \$url . PHP_EOL;"
        "} catch (Exception " + r"\$e" + ") {"
        r"    echo 'FAILED: ' . \$e->getMessage() . PHP_EOL;"
        '}"',
        timeout=30
    )

    print('\n=== 5. Verify external access ===')
    exec_cmd(ssh, f'curl -sI http://127.0.0.1:9100/otc/test/verify.txt | head -3', timeout=10)

    print('\n=== 6. Restart queue ===')
    exec_cmd(ssh, f'cd {REMOTE_BASE} && docker compose exec -T php php artisan queue:restart', timeout=15)

    sftp.close()
    ssh.close()
    print(f'\n=== All done! ===')
    print(f'MinIO Console: http://{SERVER}:9101  (otcadmin / otcadmin123456)')
    print(f'Test file:     http://{SERVER}:9100/otc/test/verify.txt')


if __name__ == '__main__':
    run()
