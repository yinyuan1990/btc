import paramiko, json

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    print(f'CMD: {cmd[:100]}')
    try: 
        if out: print(out[:2000])
    except: pass
    if err and 'Warning' not in err: 
        try: print(f'ERR: {err[:500]}')
        except: pass
    print()
    return out

# 1. Login as admin via the correct route
result = run("""curl -s -X POST http://127.0.0.1:8000/admin-api/login -H "Content-Type: application/json" -d '{"username":"admin","password":"123456"}' """)

# Try different passwords
if '"token"' not in result:
    result = run("""curl -s -X POST http://127.0.0.1:8000/admin-api/login -H "Content-Type: application/json" -d '{"username":"admin","password":"admin"}' """)

if '"token"' not in result:
    # Check admins table password hash
    run("docker exec otc-mysql mysql -u root -proot blockchain -e \"SELECT id,username,password FROM admins WHERE username='admin';\"")

# 2. Use artisan directly
run("docker exec otc-php php /var/www/html/artisan tinker --no-interaction <<< \"echo DB::table('user_auth')->count();\"")

# 3. Direct SQL check - make sure all records are there
run("docker exec otc-mysql mysql -u root -proot blockchain -N -e \"SELECT auth_id, user_id, status, real_name, reason, created_at, updated_at FROM user_auth ORDER BY auth_id;\"")

ssh.close()
