# 部署指南

## 服务器信息

| 项目 | 值 |
|------|------|
| IP | `43.163.117.235` |
| SSH | `root` / `U9a2\as7T;1sD` |
| 域名 | `longlinks.io` (HTTPS) |
| 项目路径 | `/www/otc` |
| 本地路径 | 以实际工作目录为准 |

## 架构概览

```
宿主机 nginx (端口 10004) → /opt/admin/          ← admin-frontend 静态文件
Docker otc-nginx (端口 8000) → otc-php (9000)     ← Laravel 后端 API
Docker otc-web (端口 3002)                         ← web-frontend (Next.js 承兑商/会员)
Docker otc-admin (端口 3001)                       ← 备用，实际由宿主机 nginx 提供
```

## Docker 容器列表

| 容器 | 端口 | 说明 |
|------|------|------|
| otc-php | 9000 | PHP-FPM（Laravel 后端） |
| otc-nginx | 8000 | Nginx 反代 → PHP |
| otc-web | 3002 | Next.js（承兑商/会员前端） |
| otc-admin | 3001 | Admin 前端（Docker 内部） |
| otc-mysql | 3307 | MySQL |
| otc-redis | 6380 | Redis |
| otc-echo | 6001 | WebSocket |
| otc-mongo | 27017 | MongoDB |

---

## 一、后端 PHP 代码部署

后端代码通过 Docker Volume 直接挂载，**上传即生效，不需要重建容器**。

### 步骤

```python
import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('43.163.117.235', port=22, username='root', password='U9a2\\as7T;1sD')
sftp = ssh.open_sftp()

# 1. 上传修改的文件
local_path = 'blockchain-project/app/Services/xxx.php'
remote_path = '/www/otc/blockchain-project/app/Services/xxx.php'
sftp.put(local_path, remote_path)

# 2. 清除缓存（重要！）
cmd = 'cd /www/otc && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=30)
print(stdout.read().decode())

sftp.close()
ssh.close()
```

### 如果需要执行数据库迁移

```bash
cd /www/otc && docker compose exec -T php php artisan migrate
```

### 文件路径映射

| 本地 | 服务器 | 容器内 |
|------|--------|--------|
| `blockchain-project/` | `/www/otc/blockchain-project/` | `/var/www/html/` |

---

## 二、Admin 后台前端部署

> **⚠️ 重要：用户实际访问的是 `http://43.163.117.235:3001`（Docker 容器 `otc-admin`），不是 10004 端口！**
> 必须通过 `docker compose build admin-frontend` 重建容器才能生效。
> `/opt/admin/`（10004 端口）是备用，不要只部署到那里。

### 步骤（正确方式 — Docker 重建）

```python
import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('43.163.117.235', port=22, username='root', password='U9a2\\as7T;1sD')
sftp = ssh.open_sftp()

# 1. 上传修改的源码文件到 admin-frontend 目录
files = [
    'admin-frontend/src/pages/xxx/xxx.tsx',
]
for rel in files:
    sftp.put(
        os.path.join(LOCAL_BASE, rel),
        f'/www/otc/{rel}'
    )

# 2. Docker compose 重建 admin-frontend 容器（端口 3001）
cmd = 'cd /www/otc && docker compose build admin-frontend && docker compose up -d admin-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
stdout.read()  # 等待完成

sftp.close()
ssh.close()
```

### 关键路径

| 用途 | 路径 |
|------|------|
| 源码 | `/www/otc/admin-frontend/` |
| Dockerfile | `/www/otc/docker/admin-frontend/Dockerfile` |
| 容器内静态文件 | `otc-admin:/usr/share/nginx/html/` |
| 环境变量（.env） | `VITE_API_BASE_URL=http://43.163.117.235:8000/admin-api` |
| **用户访问地址** | **`http://43.163.117.235:3001`** |
| 备用（宿主机 nginx） | `/opt/admin/`（端口 10004，非主用） |

### 宿主机 nginx 配置

文件：`/etc/nginx/conf.d/admin1004.conf`

```nginx
server {
    listen 10004;
    location /api/ { proxy_pass http://127.0.0.1:9000; }
    location /admin/ { proxy_pass http://127.0.0.1:9000; }
    location / {
        root /opt/admin;
        index index.html;
        try_files $uri $uri/ /index.html;
    }
}
```

---

## 三、Web 承兑商/会员前端部署

Web 前端是 Next.js 应用，运行在 Docker 容器 `otc-web` 内（端口 3002）。

### 步骤

```python
import paramiko, os

ssh = paramiko.SSHClient()
ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
ssh.connect('43.163.117.235', port=22, username='root', password='U9a2\\as7T;1sD')
sftp = ssh.open_sftp()

# 1. 上传修改的源码文件
files = [
    'web-frontend/src/components/ui/dialog.tsx',
    'web-frontend/src/app/globals.css',
]
for rel in files:
    sftp.put(
        os.path.join(LOCAL_BASE, rel),
        f'/www/otc/{rel}'
    )

# 2. 重建容器（Next.js 需要 Docker rebuild）
cmd = 'cd /www/otc && docker compose build web-frontend && docker compose up -d web-frontend'
stdin, stdout, stderr = ssh.exec_command(cmd, timeout=600)
stdout.read()  # 等待完成

sftp.close()
ssh.close()
```

> **注意**：web-frontend 需要 `docker compose build` 重建，因为 Next.js 的 `.next` 目录在容器构建时生成。

---

## 四、通用部署脚本模板

```python
#!/usr/bin/env python3
"""Deploy template"""
import paramiko, os, sys

SERVER = '43.163.117.235'
USER = 'root'
PASSWORD = 'U9a2\\as7T;1sD'
LOCAL_BASE = os.path.dirname(os.path.abspath(__file__))
REMOTE_BASE = '/www/otc'

def run():
    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    ssh.connect(SERVER, port=22, username=USER, password=PASSWORD)
    sftp = ssh.open_sftp()

    # ===== 按需修改以下内容 =====

    # 后端文件
    backend_files = [
        'blockchain-project/app/Services/Escrow/XxxService.php',
    ]

    # Admin 前端文件
    admin_files = [
        'admin-frontend/src/pages/Xxx/Xxx.tsx',
    ]

    # Web 前端文件（需要 Docker rebuild）
    web_files = [
        # 'web-frontend/src/xxx.tsx',
    ]

    # ===== 上传文件 =====
    for rel in backend_files + admin_files + web_files:
        local = os.path.join(LOCAL_BASE, rel)
        remote = f'{REMOTE_BASE}/{rel}'
        print(f'Upload: {rel}')
        sftp.put(local, remote)

    # ===== 后端：清缓存 =====
    if backend_files:
        print('Clearing Laravel cache...')
        cmd = f'cd {REMOTE_BASE} && docker compose exec -T php php artisan config:clear && docker compose exec -T php php artisan cache:clear 2>&1'
        ssh.exec_command(cmd, timeout=30)[1].read()
        print('  Done')

    # ===== Admin 前端：Docker rebuild（用户访问 3001 端口） =====
    if admin_files:
        print('Building admin-frontend (docker compose build)...')
        cmd = f'cd {REMOTE_BASE} && docker compose build admin-frontend && docker compose up -d admin-frontend 2>&1'
        ssh.exec_command(cmd, timeout=600)[1].read()
        print('  Done')

    # ===== Web 前端：Docker rebuild =====
    if web_files:
        print('Rebuilding web-frontend...')
        cmd = f'cd {REMOTE_BASE} && docker compose build web-frontend && docker compose up -d web-frontend 2>&1'
        ssh.exec_command(cmd, timeout=600)[1].read()
        print('  Done')

    sftp.close()
    ssh.close()
    print('All done!')

if __name__ == '__main__':
    run()
```

---

## 五、常用运维命令

```bash
# SSH 登录
ssh root@43.163.117.235

# 进入项目目录
cd /www/otc

# 查看所有容器状态
docker compose ps

# 查看 PHP 日志
docker compose exec -T php tail -100 storage/logs/laravel.log

# 执行 artisan 命令
docker compose exec -T php php artisan migrate
docker compose exec -T php php artisan config:clear
docker compose exec -T php php artisan cache:clear

# 进入 PHP 容器
docker compose exec php bash

# 进入 MySQL
docker compose exec mysql mysql -u root -p

# 重启单个容器
docker compose restart php
docker compose restart nginx

# 重建并重启容器
docker compose build web-frontend && docker compose up -d web-frontend
```

---

## 六、注意事项

1. **后端 PHP 修改**只需上传 + 清缓存，**不需要**重建容器
2. **Admin 前端**构建后复制到 `/opt/admin/`，由宿主机 nginx (10004) 提供
3. **Web 前端 (Next.js)** 修改需要 `docker compose build` 重建容器
4. **Admin 前端**也需要 `docker compose build admin-frontend` 重建容器（用户访问 3001 端口的 `otc-admin` 容器，不是 10004）
5. 涉及链上操作的接口（充值、释放等）耗时较长，前端 timeout 需设置足够大
6. 数据库迁移需要在部署后手动执行 `php artisan migrate`
7. 所有部署脚本统一使用 `paramiko` 库通过 SSH 操作远程服务器
