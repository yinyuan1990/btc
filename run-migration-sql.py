import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

sqls = [
    "ALTER TABLE users ADD COLUMN freeze_until TIMESTAMP NULL DEFAULT NULL AFTER status;",
    "ALTER TABLE users ADD COLUMN freeze_reason VARCHAR(500) NULL DEFAULT NULL AFTER freeze_until;",
    "ALTER TABLE otc_merchants ADD COLUMN freeze_until TIMESTAMP NULL DEFAULT NULL AFTER status;",
]

for sql in sqls:
    cmd = f'cd /www/otc/ZNHyue && docker compose exec -T mysql mysql -u root -proot blockchain -e "{sql}"'
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    out = stdout.read().decode('utf-8', 'replace')
    err = stderr.read().decode('utf-8', 'replace')
    print(f'SQL: {sql.strip()}')
    if out.strip():
        print(f'  OUT: {out.strip()}')
    if err.strip():
        err_clean = err.replace('mysql: [Warning] Using a password on the command line interface can be insecure.', '').strip()
        if err_clean:
            print(f'  Result: {err_clean}')
        else:
            print('  OK')
    else:
        print('  OK')

ssh.close()
print('\nDone!')
