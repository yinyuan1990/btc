import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=15):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:5000])
    except:
        print(out[:5000].encode('ascii', errors='replace').decode())
    print()

# 1. Full escrow routes to check upload route
run("docker exec otc-php cat /var/www/html/routes/escrow_api.php")

# 2. Test login to get a token for user 53 (15756695125)
run("""curl -s -X POST http://127.0.0.1:8000/api/user/login -H 'Content-Type: application/json' -d '{"phone":"15756695125","country_code":"86","password":"123456"}'""")

# 3. Tail the log file to see what happens after our test
run("docker exec otc-php wc -l /var/www/html/storage/logs/laravel.log")

ssh.close()
print('Done!')
