#!/bin/bash
set -e

# ==================== OTC 平台 Docker 部署脚本 ====================
# 用法:
#   ./deploy.sh init      — 首次部署（构建 + 启动全部容器）
#   ./deploy.sh up        — 启动所有服务
#   ./deploy.sh down      — 停止所有服务
#   ./deploy.sh rebuild   — 重新构建并启动（代码有改动时用）
#   ./deploy.sh logs      — 查看所有日志
#   ./deploy.sh logs php  — 查看 PHP 容器日志
#   ./deploy.sh status    — 查看容器状态
#   ./deploy.sh shell     — 进入 PHP 容器 shell
#   ./deploy.sh mysql     — 进入 MySQL 命令行
#   ./deploy.sh backup    — 备份数据库

COMPOSE="docker-compose"

# 检查 docker-compose 版本
if docker compose version &>/dev/null; then
    COMPOSE="docker compose"
fi

case "$1" in
    init)
        echo "===== 首次部署 ====="

        # 检查 .env.docker
        if [ ! -f .env.docker ]; then
            echo "错误：请先创建 .env.docker 文件（参考模板修改 YOUR_SERVER_IP）"
            exit 1
        fi

        if grep -q "YOUR_SERVER_IP" .env.docker; then
            echo "错误：请先把 .env.docker 中的 YOUR_SERVER_IP 替换为服务器实际 IP"
            exit 1
        fi

        echo "1/4 构建镜像..."
        $COMPOSE build --no-cache

        echo "2/4 启动服务..."
        $COMPOSE up -d

        echo "3/4 等待 MySQL 就绪..."
        sleep 15

        echo "4/4 初始化 Laravel..."
        $COMPOSE exec php php artisan key:generate --force 2>/dev/null || true
        $COMPOSE exec php php artisan migrate --force 2>/dev/null || true
        $COMPOSE exec php php artisan storage:link 2>/dev/null || true
        $COMPOSE exec php php artisan config:cache 2>/dev/null || true

        echo ""
        echo "===== 部署完成 ====="
        echo "后端 API:       http://<IP>:8000"
        echo "用户前端:       http://<IP>:3002"
        echo "管理后台:       http://<IP>:3001"
        echo ""
        $COMPOSE ps
        ;;

    up)
        $COMPOSE up -d
        $COMPOSE ps
        ;;

    down)
        $COMPOSE down
        ;;

    rebuild)
        echo "重新构建并启动..."
        $COMPOSE down
        $COMPOSE build --no-cache
        $COMPOSE up -d
        echo "等待服务就绪..."
        sleep 10
        $COMPOSE exec php php artisan config:cache 2>/dev/null || true
        $COMPOSE ps
        ;;

    logs)
        shift
        if [ -n "$1" ]; then
            $COMPOSE logs -f "$1"
        else
            $COMPOSE logs -f --tail=100
        fi
        ;;

    status)
        $COMPOSE ps
        ;;

    shell)
        $COMPOSE exec php bash
        ;;

    mysql)
        $COMPOSE exec mysql mysql -uroot -p${DB_PASSWORD:-root} ${DB_DATABASE:-blockchain}
        ;;

    backup)
        BACKUP_FILE="backup_$(date +%Y%m%d_%H%M%S).sql"
        echo "备份数据库到 $BACKUP_FILE ..."
        $COMPOSE exec mysql mysqldump -uroot -p${DB_PASSWORD:-root} ${DB_DATABASE:-blockchain} > "$BACKUP_FILE"
        echo "备份完成：$BACKUP_FILE"
        ;;

    *)
        echo "用法: $0 {init|up|down|rebuild|logs|status|shell|mysql|backup}"
        echo ""
        echo "  init      首次部署（构建+启动+初始化数据库）"
        echo "  up        启动所有服务"
        echo "  down      停止所有服务"
        echo "  rebuild   重新构建并启动（改代码后执行）"
        echo "  logs      查看日志（可跟容器名，如: logs php）"
        echo "  status    查看容器状态"
        echo "  shell     进入PHP容器"
        echo "  mysql     进入MySQL命令行"
        echo "  backup    备份数据库"
        exit 1
        ;;
esac
