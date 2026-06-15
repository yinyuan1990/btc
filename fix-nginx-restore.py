import paramiko, sys

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('111.170.34.80', port=22, username='root', password='ojt574zk')

def run(cmd):
    stdin, stdout, stderr = ssh.exec_command(cmd, timeout=15)
    out = stdout.read().decode('utf-8', errors='replace')
    err = stderr.read().decode('utf-8', errors='replace')
    sys.stdout.buffer.write((out + err + "\n").encode('utf-8', errors='replace'))
    return out

# Restore original nginx config + add /admin-api proxy
nginx_conf = r"""server {
    listen       10004;
    server_name  _;

    location /admin-api/ {
        proxy_pass http://127.0.0.1:9000/;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    }

    location /api/ {
        proxy_pass http://127.0.0.1:9000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
    }

    location /admin/ {
        proxy_pass http://127.0.0.1:9000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
    }

    location / {
        root   /opt/admin;
        index  index.html;
        try_files $uri $uri/ /index.html;
    }

    error_log  /var/log/nginx/admin_error.log;
    access_log /var/log/nginx/admin_access.log;
}
"""

sftp = ssh.open_sftp()
with sftp.open('/etc/nginx/conf.d/admin1004.conf', 'w') as f:
    f.write(nginx_conf)
sftp.close()
print("Nginx config restored")

run("nginx -t 2>&1")
run("nginx -s reload 2>&1")

# Test
print("=== Test /admin-api ===")
run("curl -sI 'http://127.0.0.1:10004/admin-api/admin/forex-platform/list' | head -3")

print("=== Test /api ===")
run("curl -sI 'http://127.0.0.1:10004/api/forex/rate' | head -3")

ssh.close()
print("Done!")
