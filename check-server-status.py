import paramiko

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd, timeout=30):
    print(f'>>> {cmd[:120]}')
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=timeout)
    out = stdout.read().decode('utf-8', errors='replace').strip()
    err = stderr.read().decode('utf-8', errors='replace').strip()
    try:
        if out: print(out[:3000])
    except:
        print(out[:3000].encode('ascii', errors='replace').decode())
    if err and 'Warning' not in err and 'obsolete' not in err:
        try: print(f'ERR: {err[:500]}')
        except: pass
    print()

# 1. System load & memory
run("uptime && echo && free -h && echo && df -h / /www")

# 2. Docker container status
run("docker ps --format 'table {{.Names}}\t{{.Status}}\t{{.Ports}}' | head -15")

# 3. PHP container resource usage
run("docker stats --no-stream --format 'table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}\t{{.MemPerc}}' | head -15")

# 4. Check PHP error log for upload failures
run("docker exec otc-php tail -50 /var/www/html/storage/logs/laravel.log 2>/dev/null | grep -i 'upload\\|image\\|kyc\\|file\\|error\\|fail' | tail -20")

# 5. Check PHP upload config
run("docker exec otc-php php -i 2>/dev/null | grep -i 'upload_max_filesize\\|post_max_size\\|max_execution_time\\|memory_limit'")

# 6. Check nginx client_max_body_size
run("docker exec otc-nginx cat /etc/nginx/nginx.conf 2>/dev/null | grep -i 'client_max_body'")
run("docker exec otc-nginx cat /etc/nginx/conf.d/default.conf 2>/dev/null | grep -i 'client_max_body'")

# 7. Check disk space for upload directory
run("docker exec otc-php ls -la /var/www/html/storage/app/public/ 2>/dev/null | head -10")
run("docker exec otc-php df -h /var/www/html/storage/ 2>/dev/null")

# 8. Check the KYC upload endpoint
run("docker exec otc-php grep -r 'kyc\\|upload\\|image' /var/www/html/routes/yx_api.php 2>/dev/null | head -10")

# 9. Recent full error log
run("docker exec otc-php tail -100 /var/www/html/storage/logs/laravel.log 2>/dev/null | tail -60")

ssh.close()
